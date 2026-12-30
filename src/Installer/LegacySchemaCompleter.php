<?php

/**
 * @copyright Copyright (C) 1998-2026 7x (se7enx.com). All rights reserved.
 * @license   GNU General Public License v2 or later
 */

declare(strict_types=1);

namespace App\Installer;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Platforms\MySqlPlatform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\Table;
use Doctrine\DBAL\Schema\TableDiff;

/**
 * Adds to a new database what the schema of the installed Exponential has and the database lacks.
 *
 * The Platform's schema and the seed data describe the Exponential of the day they were made. The
 * installed Exponential reads tables and columns they do not have, for example expbookmark_folder
 * and ezcontentbrowsebookmark.folder_id. Its share/db_schema.dba is the schema Exponential's own
 * installers use for every database, so it always fits the installed version.
 *
 * Nothing that exists is changed: missing tables are created with their keys and indexes, missing
 * columns are added, and an index is added when it covers an added column.
 */
final class LegacySchemaCompleter
{
    private Connection $db;

    private string $schemaFile;

    public function __construct(Connection $db, string $schemaFile)
    {
        $this->db = $db;
        $this->schemaFile = $schemaFile;
    }

    /**
     * @return string[] the statements that were executed
     */
    public function complete(): array
    {
        $platform = $this->db->getDatabasePlatform();
        // SQLite allows a column without a type; Doctrine cannot read such a table otherwise
        if (!$platform->hasDoctrineTypeMappingFor('')) {
            $platform->registerDoctrineTypeMapping('', 'text');
        }
        $schemaManager = $this->db->getSchemaManager();
        $existing = array_map('strtolower', $schemaManager->listTableNames());
        $new = new Schema([], [], $schemaManager->createSchemaConfig());

        $queries = [];
        foreach ($this->loadDefinition() as $name => $definition) {
            if (!\is_string($name) || $name[0] === '_' || !isset($definition['fields'])) {
                continue;
            }
            if (\in_array(strtolower($name), $existing, true)) {
                $queries = array_merge($queries, $this->completeTable($name, $definition));
            } else {
                $this->createTable($new, $name, $definition);
            }
        }
        $queries = array_merge($queries, $new->toSql($platform));

        foreach ($queries as $query) {
            try {
                $this->db->executeStatement($query);
            } catch (\Throwable $e) {
                throw new \RuntimeException("The schema of Exponential could not be completed. The database refused: $query (" . $e->getMessage() . ')', 0, $e);
            }
        }

        return $queries;
    }

    /**
     * @return array<int|string, array<string, mixed>>
     */
    private function loadDefinition(): array
    {
        if (!is_readable($this->schemaFile)) {
            throw new \RuntimeException("The schema of Exponential $this->schemaFile is missing; run composer install first.");
        }
        // the file sets the variable $schema
        include $this->schemaFile;
        $schema = get_defined_vars()['schema'] ?? null;
        if (!\is_array($schema) || $schema === []) {
            throw new \RuntimeException("$this->schemaFile contains no schema.");
        }

        return $schema;
    }

    /**
     * @param array<string, mixed> $definition
     */
    private function createTable(Schema $schema, string $name, array $definition): void
    {
        $table = $schema->createTable($name);
        foreach ($definition['fields'] as $column => $field) {
            $this->addColumn($table, (string)$column, $field);
        }
        foreach ($definition['indexes'] ?? [] as $index => $indexDefinition) {
            $this->addIndex($table, (string)$index, $indexDefinition);
        }

        // SQLite numbers only a key of one column; Doctrine would drop the rest of the key
        $primaryKey = $table->getPrimaryKey();
        if ($primaryKey !== null && \count($primaryKey->getColumns()) > 1 && $this->db->getDatabasePlatform() instanceof SqlitePlatform) {
            foreach ($primaryKey->getColumns() as $column) {
                $table->getColumn($column)->setAutoincrement(false);
            }
        }
    }

    /**
     * @param array<string, mixed> $definition
     *
     * @return string[]
     */
    private function completeTable(string $name, array $definition): array
    {
        $existing = [];
        foreach ($this->db->getSchemaManager()->listTableColumns($name) as $column) {
            $existing[] = strtolower($column->getName());
        }

        $table = new Table($name);
        $added = [];
        foreach ($definition['fields'] as $column => $field) {
            if (!\in_array(strtolower((string)$column), $existing, true)) {
                $this->addColumn($table, (string)$column, $field, true);
                $added[] = (string)$column;
            }
        }
        if ($added === []) {
            return [];
        }

        $platform = $this->db->getDatabasePlatform();
        $diff = new TableDiff($name);
        $diff->addedColumns = $table->getColumns();
        // the statements are built without the table as it is, so that SQLite adds the columns in
        // place instead of copying the table
        $queries = $platform->getAlterTableSQL($diff);

        foreach ($definition['indexes'] ?? [] as $index => $indexDefinition) {
            $columns = $this->indexColumns($indexDefinition);
            if ($indexDefinition['type'] === 'primary' || array_intersect($columns, $added) === []) {
                continue;
            }
            foreach (array_diff($columns, $added) as $column) {
                if (!$table->hasColumn($column)) {
                    $this->addColumn($table, $column, $definition['fields'][$column]);
                }
            }
            $this->addIndex($table, (string)$index, $indexDefinition);
            $queries[] = $platform->getCreateIndexSQL($table->getIndex((string)$index), $name);
        }

        return $queries;
    }

    /**
     * @param array<string, mixed> $field
     */
    private function addColumn(Table $table, string $name, array $field, bool $toExistingTable = false): void
    {
        $length = $field['length'] ?? null;
        $default = $field['default'] ?? null;
        $options = ['notnull' => (bool)($field['not_null'] ?? false)];
        switch ($field['type']) {
            case 'auto_increment':
                $type = 'integer';
                $options = ['notnull' => true, 'autoincrement' => true];
                $default = null;
                break;
            case 'int':
                $type = 'integer';
                break;
            case 'bigint':
                $type = 'bigint';
                break;
            case 'varchar':
            case 'char':
                $type = 'string';
                $options['length'] = (int)$length > 0 ? (int)$length : 255;
                $options['fixed'] = $field['type'] === 'char';
                break;
            case 'float':
            case 'double':
                $type = 'float';
                break;
            case 'decimal':
                $type = 'decimal';
                [$precision, $scale] = array_pad(explode(',', (string)$length), 2, '0');
                $options['precision'] = (int)$precision > 0 ? (int)$precision : 10;
                $options['scale'] = (int)$scale;
                break;
            case 'longtext':
            case 'mediumtext':
            case 'shorttext':
            case 'text':
                $type = 'text';
                // MySQL gives a text column no default; the others need one to add a column that
                // must not be empty to a table with rows
                $default = $toExistingTable && $options['notnull'] && !$this->db->getDatabasePlatform() instanceof MySqlPlatform ? '' : null;
                break;
            default:
                throw new \RuntimeException("$this->schemaFile: unknown type {$field['type']} of {$table->getName()}.$name");
        }
        if ($default !== null && $default !== false) {
            $options['default'] = $default;
        }
        $table->addColumn($name, $type, $options);
    }

    /**
     * @param array<string, mixed> $index
     */
    private function addIndex(Table $table, string $name, array $index): void
    {
        $columns = $this->indexColumns($index);
        if ($index['type'] === 'primary') {
            $table->setPrimaryKey($columns);
        } elseif ($index['type'] === 'unique') {
            $table->addUniqueIndex($columns, $name, $this->indexOptions($index));
        } else {
            $table->addIndex($columns, $name, [], $this->indexOptions($index));
        }
    }

    /**
     * @param array<string, mixed> $index
     *
     * @return string[]
     */
    private function indexColumns(array $index): array
    {
        $columns = [];
        foreach ($index['fields'] as $field) {
            $columns[] = (string)(\is_array($field) ? $field['name'] : $field);
        }

        return $columns;
    }

    /**
     * MySQL and MariaDB index only the beginning of a text column; Exponential's schema says how
     * much of it. Doctrine ignores the lengths on the other databases.
     *
     * @param array<string, mixed> $index
     *
     * @return array<string, array<int, int|null>>
     */
    private function indexOptions(array $index): array
    {
        $lengths = [];
        foreach ($index['fields'] as $field) {
            $lengths[] = \is_array($field) && isset($field['mysql:length']) ? (int)$field['mysql:length'] : null;
        }

        return array_filter($lengths) === [] ? [] : ['lengths' => $lengths];
    }
}
