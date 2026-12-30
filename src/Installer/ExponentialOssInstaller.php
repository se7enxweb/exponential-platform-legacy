<?php

/**
 * @copyright Copyright (C) 1998-2026 7x (se7enx.com). All rights reserved.
 * @license   GNU General Public License v2 or later
 *
 * Exponential Platform Legacy (Platform v3) — installer type "exponential-oss".
 *
 * Registers the "exponential-oss" install type so that:
 *
 *   php bin/console ezplatform:install exponential-oss
 *
 * resolves to this installer. Delegates all work to the upstream CoreInstaller
 * (schema via SchemaBuilder + cleandata.sql seed data), making it a drop-in
 * equivalent of "ibexa-oss" under the Exponential Platform name.
 *
 * Platform v3 uses the EzSystems\PlatformInstallerBundle namespace and the
 * "ezplatform.installer" service tag (not the Ibexa\ namespace / ibexa.installer
 * tag used by Platform v4).
 *
 * SQLite: a dedicated data/sqlite/cleandata.sql is shipped in this skeleton.
 * The installer points baseDataDir to the project root data/ directory on
 * SQLite so it finds data/sqlite/cleandata.sql instead of looking in vendor.
 * For MySQL/PostgreSQL the vendor cleandata.sql is used as normal via parent.
 */

declare(strict_types=1);

namespace App\Installer;

use Doctrine\DBAL\Connection;
use EzSystems\DoctrineSchema\API\Builder\SchemaBuilder;
use EzSystems\PlatformInstallerBundle\Installer\CoreInstaller;

/**
 * Installer for the "exponential-oss" install type (Platform v3 / 3.x).
 *
 * Extends CoreInstaller. On SQLite, overrides baseDataDir to the project's
 * own data/ directory which ships data/sqlite/cleandata.sql. On MySQL and
 * PostgreSQL the upstream vendor cleandata.sql is used via parent.
 */
final class ExponentialOssInstaller extends CoreInstaller
{
    private string $projectDir;

    public function __construct(Connection $db, SchemaBuilder $schemaBuilder, string $projectDir)
    {
        parent::__construct($db, $schemaBuilder);
        $this->projectDir = $projectDir;
    }

    public function importSchema(): void
    {
        // Exponential's full-text table on SQLite has columns without a type. Doctrine cannot read
        // the schema of an installed database with them otherwise, and a second installation stops.
        $platform = $this->db->getDatabasePlatform();
        if (!$platform->hasDoctrineTypeMappingFor('')) {
            $platform->registerDoctrineTypeMapping('', 'text');
        }

        parent::importSchema();
    }

    public function importData(): void
    {
        if ($this->db->getDatabasePlatform()->getName() === 'sqlite') {
            // Point to the project's own data/ directory which ships
            // data/sqlite/cleandata.sql (vendor kernel has no sqlite version).
            $this->baseDataDir = $this->projectDir . '/data';
        }

        parent::importData();

        if ($this->db->getDatabasePlatform()->getName() === 'postgresql') {
            $this->createLegacyPostgreSqlSchema();
        }

        $this->completeLegacySchema();
        $this->allowLoginToLegacySiteaccesses();
    }

    /**
     * The PostgreSQL seed data of the kernel creates none of the tables that only
     * the legacy kernel uses (ezbasket, ezoperation_memento, ezworkflow*, ...),
     * which the MySQL and SQLite seeds do create, and the legacy kernel's
     * PostgreSQL driver hashes URL aliases with digest() from pgcrypto. Without
     * both, the Exponential 6 (Legacy) kernel fails to publish content on
     * PostgreSQL. Creates pgcrypto and every table of the legacy kernel's
     * PostgreSQL schema that does not exist yet, with its sequences, indexes and
     * primary key; tables the Platform schema already created are left alone.
     */
    private function createLegacyPostgreSqlSchema(): void
    {
        $file = $this->projectDir . '/ezpublish_legacy/kernel/sql/postgresql/kernel_schema.sql';
        if (!is_readable($file)) {
            throw new \RuntimeException("The legacy kernel's PostgreSQL schema $file is missing; run composer install first.");
        }

        $this->db->exec('CREATE EXTENSION IF NOT EXISTS pgcrypto');

        $existing = array_map('strtolower', $this->db->getSchemaManager()->listTableNames());
        $statements = array_filter(array_map('trim', explode(';', (string)file_get_contents($file))));

        $sequences = $tables = $rest = [];
        foreach ($statements as $statement) {
            if (preg_match('/^CREATE SEQUENCE (\w+)/', $statement, $m)) {
                $sequences[$m[1]] = preg_replace('/^CREATE SEQUENCE /', 'CREATE SEQUENCE IF NOT EXISTS ', $statement);
            } elseif (preg_match('/^CREATE TABLE (\w+)/', $statement, $m)) {
                $tables[$m[1]] = $statement;
            } elseif (preg_match('/^(?:CREATE (?:UNIQUE )?INDEX \w+ ON|ALTER TABLE ONLY) (\w+)/', $statement, $m)) {
                $rest[] = [$m[1], $statement];
            }
        }

        $missing = array_diff_key($tables, array_flip($existing));
        $queries = [];
        foreach ($missing as $table => $create) {
            preg_match_all("/nextval\\('(\\w+)'/", $create, $m);
            foreach ($m[1] as $sequence) {
                if (isset($sequences[$sequence])) {
                    $queries[] = $sequences[$sequence];
                }
            }
            $queries[] = $create;
        }
        foreach ($rest as [$table, $statement]) {
            if (isset($missing[$table])) {
                $queries[] = $statement;
            }
        }

        $this->output->writeln(sprintf(
            '<info>Creating %d legacy kernel tables missing on PostgreSQL (%d queries)</info>',
            count($missing),
            count($queries)
        ));
        foreach ($queries as $query) {
            $this->db->exec($query);
        }
    }

    /**
     * Adds the tables and columns the installed Exponential has and the Platform's schema and the
     * seed data lack. The index of Exponential's audit gets its full-text part with the table, as
     * Exponential's own installers do it: they add it to a new table only. A database without
     * full-text search refuses it, and Exponential then searches without.
     */
    private function completeLegacySchema(): void
    {
        $legacyDir = $this->projectDir . '/ezpublish_legacy';
        $hadAuditIndex = $this->db->getSchemaManager()->tablesExist(['expaudit_event']);

        $queries = (new LegacySchemaCompleter($this->db, $legacyDir . '/share/db_schema.dba'))->complete();
        $this->output->writeln(sprintf('<info>Completed the schema for the installed Exponential (%d queries)</info>', \count($queries)));

        $file = $legacyDir . '/kernel/classes/audit/index/expauditindexschema.php';
        if ($hadAuditIndex || !is_readable($file) || !$this->db->getSchemaManager()->tablesExist(['expaudit_event'])) {
            return;
        }
        $class = 'expAuditIndexSchema';
        if (!class_exists($class, false)) {
            require_once $file;
        }
        foreach ($class::fullTextSQL($this->db->getDatabasePlatform()->getName()) as $statement) {
            try {
                $this->db->executeStatement($statement);
            } catch (\Doctrine\DBAL\Exception $e) {
                $this->output->writeln('<comment>No full-text index for the audit: ' . $e->getMessage() . '</comment>');

                return;
            }
        }
    }

    /**
     * The seed data lets the Anonymous role log in to the "site" siteaccess only
     * (user/login with a SiteAccess limitation holding crc32('site')). The legacy
     * kernel checks that policy for every request, so the Exponential 6 (Legacy)
     * front end at /legacy_site/ answered 401 to every visitor after a fresh
     * install. Wherever a user/login SiteAccess limitation allows "site", allow
     * "legacy_site" as well; nothing else is granted.
     */
    private function allowLoginToLegacySiteaccesses(): void
    {
        $companions = ['site' => 'legacy_site'];

        foreach ($companions as $siteaccess => $legacySiteaccess) {
            $limitationIds = $this->db->fetchFirstColumn(
                'SELECT l.id FROM ezpolicy_limitation l'
                . ' INNER JOIN ezpolicy p ON p.id = l.policy_id'
                . ' INNER JOIN ezpolicy_limitation_value v ON v.limitation_id = l.id'
                . ' WHERE p.module_name = ? AND p.function_name = ? AND l.identifier = ? AND v.value = ?',
                ['user', 'login', 'SiteAccess', sprintf('%u', crc32($siteaccess))]
            );
            $value = sprintf('%u', crc32($legacySiteaccess));

            foreach ($limitationIds as $limitationId) {
                $exists = $this->db->fetchOne(
                    'SELECT COUNT(*) FROM ezpolicy_limitation_value WHERE limitation_id = ? AND value = ?',
                    [(int)$limitationId, $value]
                );
                if ((int)$exists === 0) {
                    $this->db->insert('ezpolicy_limitation_value', [
                        'limitation_id' => (int)$limitationId,
                        'value' => $value,
                    ]);
                }
            }
        }
    }
}
