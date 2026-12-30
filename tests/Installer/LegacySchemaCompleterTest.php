<?php

declare(strict_types=1);

namespace App\Tests\Installer;

use App\Installer\LegacySchemaCompleter;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Platforms\AbstractPlatform;
use Doctrine\DBAL\Platforms\MariaDb1027Platform;
use Doctrine\DBAL\Platforms\MySQL80Platform;
use Doctrine\DBAL\Platforms\PostgreSQL100Platform;
use Doctrine\DBAL\Platforms\SqlitePlatform;
use Doctrine\DBAL\Schema\AbstractSchemaManager;
use Doctrine\DBAL\Schema\Column;
use Doctrine\DBAL\Schema\SchemaConfig;
use Doctrine\DBAL\Types\Type;
use PHPUnit\Framework\TestCase;

final class LegacySchemaCompleterTest extends TestCase
{
    private const INT = ['type' => 'int', 'length' => 11, 'not_null' => '1', 'default' => 0];

    private Connection $db;

    private string $file;

    protected function setUp(): void
    {
        $this->db = DriverManager::getConnection(['url' => 'sqlite:///:memory:']);
        $this->db->executeStatement('CREATE TABLE ezbookmark (id INTEGER PRIMARY KEY AUTOINCREMENT, user_id INTEGER NOT NULL, note)');
        $this->db->executeStatement("INSERT INTO ezbookmark (user_id, note) VALUES (14, 'kept')");

        $schema = [
            '_info' => ['version' => '1'],
            'ezbookmark' => [
                'name' => 'ezbookmark',
                'fields' => [
                    'id' => ['type' => 'auto_increment', 'default' => false],
                    'user_id' => self::INT,
                    'note' => ['type' => 'longtext', 'default' => null],
                    'folder_id' => self::INT,
                    'head' => ['type' => 'longtext', 'not_null' => '1', 'default' => null],
                ],
                'indexes' => [
                    'PRIMARY' => ['type' => 'primary', 'fields' => ['id']],
                    'ezbookmark_folder' => ['type' => 'non-unique', 'fields' => ['user_id', 'folder_id']],
                    'ezbookmark_user' => ['type' => 'non-unique', 'fields' => ['user_id']],
                ],
            ],
            'expfolder' => [
                'name' => 'expfolder',
                'fields' => [
                    'id' => ['type' => 'auto_increment', 'default' => false],
                    'name' => ['type' => 'varchar', 'length' => 255, 'not_null' => '1', 'default' => ''],
                ],
                'indexes' => [
                    'PRIMARY' => ['type' => 'primary', 'fields' => ['id']],
                    'expfolder_name' => ['type' => 'unique', 'fields' => ['name']],
                ],
            ],
            'expversion' => [
                'name' => 'expversion',
                'fields' => ['id' => ['type' => 'auto_increment', 'default' => false], 'version' => self::INT],
                'indexes' => ['PRIMARY' => ['type' => 'primary', 'fields' => ['id', 'version']]],
            ],
        ];
        $this->file = (string)tempnam(sys_get_temp_dir(), 'dba');
        file_put_contents($this->file, '<?php $schema = ' . var_export($schema, true) . ';');
    }

    protected function tearDown(): void
    {
        unlink($this->file);
    }

    public function testAddsMissingColumnsAndKeepsTheRows(): void
    {
        $this->complete();

        self::assertSame(
            ['id' => '1', 'user_id' => '14', 'note' => 'kept', 'folder_id' => '0', 'head' => ''],
            array_map('strval', (array)$this->db->fetchAssociative('SELECT * FROM ezbookmark'))
        );
        $indexes = $this->db->fetchFirstColumn("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = 'ezbookmark'");
        self::assertSame(['ezbookmark_folder'], $indexes);
        self::assertStringContainsString(
            'PRIMARY KEY AUTOINCREMENT',
            (string)$this->db->fetchOne("SELECT sql FROM sqlite_master WHERE name = 'ezbookmark'")
        );
    }

    public function testCreatesMissingTablesWithTheirKeys(): void
    {
        $this->complete();

        $this->db->insert('expfolder', ['name' => 'a']);
        self::assertSame(1, (int)$this->db->fetchOne('SELECT id FROM expfolder'));
        foreach ([1, 2] as $version) {
            $this->db->insert('expversion', ['id' => 7, 'version' => $version]);
        }
        self::assertSame(2, (int)$this->db->fetchOne('SELECT COUNT(*) FROM expversion WHERE id = 7'));

        $this->expectException(\Doctrine\DBAL\Exception\UniqueConstraintViolationException::class);
        $this->db->insert('expfolder', ['name' => 'a']);
    }

    public function testChangesNothingInACompleteDatabase(): void
    {
        self::assertNotSame([], $this->complete());
        self::assertSame([], $this->complete());
    }

    public function testStopsWithoutTheSchemaOfExponential(): void
    {
        $this->expectException(\RuntimeException::class);
        (new LegacySchemaCompleter($this->db, $this->file . '.missing'))->complete();
    }

    public function testStopsAtTheStatementTheDatabaseRefuses(): void
    {
        $this->db->executeStatement('CREATE INDEX expfolder_name ON ezbookmark (user_id)');

        try {
            $this->complete();
            self::fail('The refused statement was passed over.');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString('CREATE UNIQUE INDEX expfolder_name ON expfolder (name)', $e->getMessage());
        }
        self::assertFalse($this->db->getSchemaManager()->tablesExist(['expversion']));
    }

    /**
     * @dataProvider provideIndexesOverText
     *
     * @param string[] $expected
     */
    public function testIndexesTheBeginningOfATextOnMySqlOnly(AbstractPlatform $platform, array $expected): void
    {
        $text = ['type' => 'longtext', 'default' => null];
        $indexes = [
            'by_text' => ['type' => 'non-unique', 'fields' => ['user_id', ['name' => 'body', 'mysql:length' => 50]]],
        ];
        file_put_contents($this->file, '<?php $schema = ' . var_export([
            'exptext' => ['name' => 'exptext', 'fields' => ['user_id' => self::INT, 'body' => $text], 'indexes' => $indexes],
            'ezold' => ['name' => 'ezold', 'fields' => ['user_id' => self::INT, 'body' => $text], 'indexes' => ['old_' . key($indexes) => current($indexes)]],
        ], true) . ';');

        $schemaManager = $this->createMock(AbstractSchemaManager::class);
        $schemaManager->method('listTableNames')->willReturn(['ezold']);
        $schemaManager->method('listTableColumns')->willReturn([new Column('user_id', Type::getType('integer'))]);
        $schemaManager->method('createSchemaConfig')->willReturn(new SchemaConfig());
        $db = $this->createMock(Connection::class);
        $db->method('getDatabasePlatform')->willReturn($platform);
        $db->method('getSchemaManager')->willReturn($schemaManager);

        $statements = implode("\n", (new LegacySchemaCompleter($db, $this->file))->complete());
        foreach ($expected as $part) {
            self::assertStringContainsString($part, $statements);
        }
    }

    /**
     * @return iterable<string, array{AbstractPlatform, string[]}>
     */
    public function provideIndexesOverText(): iterable
    {
        yield 'MySQL' => [new MySQL80Platform(), ['INDEX by_text (user_id, body(50))', 'CREATE INDEX old_by_text ON ezold (user_id, body(50))']];
        yield 'MariaDB' => [new MariaDb1027Platform(), ['INDEX by_text (user_id, body(50))', 'CREATE INDEX old_by_text ON ezold (user_id, body(50))']];
        yield 'PostgreSQL' => [new PostgreSQL100Platform(), ['CREATE INDEX by_text ON exptext (user_id, body)', 'CREATE INDEX old_by_text ON ezold (user_id, body)']];
        yield 'SQLite' => [new SqlitePlatform(), ['CREATE INDEX by_text ON exptext (user_id, body)', 'CREATE INDEX old_by_text ON ezold (user_id, body)']];
    }

    /**
     * @return string[]
     */
    private function complete(): array
    {
        return (new LegacySchemaCompleter($this->db, $this->file))->complete();
    }
}
