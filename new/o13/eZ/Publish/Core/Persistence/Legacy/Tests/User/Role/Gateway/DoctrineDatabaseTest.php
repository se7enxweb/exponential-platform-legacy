<?php

/**
 * @copyright Copyright (C) Ibexa AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Publish\Core\Persistence\Legacy\Tests\User\Role\Gateway;

use Doctrine\DBAL\ParameterType;
use eZ\Publish\Core\Persistence\Legacy\Tests\TestCase;
use eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase;
use eZ\Publish\SPI\Persistence\User\Role;

/**
 * Test case for eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase.
 */
class DoctrineDatabaseTest extends TestCase
{
    /**
     * Database gateway to test.
     *
     * @var \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase
     */
    protected $databaseGateway;

    /**
     * Inserts DB fixture.
     *
     * @throws \Exception
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->insertDatabaseFixture(
            __DIR__ . '/../../_fixtures/roles.php'
        );
    }

    /**
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::createRole
     *
     * @throws \Doctrine\DBAL\DBALException
     */
    public function testCreateRole(): void
    {
        $gateway = $this->getDatabaseGateway();

        $spiRole = new Role([
            'identifier' => 'new_role',
            'status' => Role::STATUS_DRAFT,
        ]);
        $gateway->createRole($spiRole);
        $query = $this->getDatabaseConnection()->createQueryBuilder();

        $this->assertQueryResult(
            [
                [
                    'id' => '6',
                    'name' => 'new_role',
                    'version' => -1,
                ],
            ],
            $query
                ->select('id', 'name', 'version')
                ->from('ezrole')
                ->where(
                    $query->expr()->eq(
                        'name',
                        $query->createPositionalParameter('new_role', ParameterType::STRING)
                    )
                )
        );
    }

    /**
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleAssignment
     *
     * @throws \Doctrine\DBAL\DBALException
     */
    public function testLoadRoleAssignment(): void
    {
        $gateway = $this->getDatabaseGateway();

        $this->assertEquals(
            [
                [
                    'contentobject_id' => '12',
                    'id' => '25',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '2',
                ],
            ],
            $gateway->loadRoleAssignment(25)
        );
    }

    /**
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleAssignmentsByGroupId
     *
     * @throws \Doctrine\DBAL\DBALException
     */
    public function testLoadRoleAssignmentsByGroupId(): void
    {
        $gateway = $this->getDatabaseGateway();

        $this->assertEquals(
            [
                [
                    'contentobject_id' => '11',
                    'id' => '28',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '1',
                ],
                [
                    'contentobject_id' => '11',
                    'id' => '34',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '5',
                ],
                [
                    'contentobject_id' => '11',
                    'id' => '40',
                    'limit_identifier' => 'Section',
                    'limit_value' => '3',
                    'role_id' => '4',
                ],
            ],
            $gateway->loadRoleAssignmentsByGroupId(11)
        );
    }

    /**
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleAssignmentsByRoleId
     *
     * @throws \Doctrine\DBAL\DBALException
     */
    public function testLoadRoleAssignmentsByRoleId(): void
    {
        $gateway = $this->getDatabaseGateway();

        $this->assertEquals(
            [
                [
                    'contentobject_id' => '11',
                    'id' => '28',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '1',
                ],
                [
                    'contentobject_id' => '42',
                    'id' => '31',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '1',
                ],
                [
                    'contentobject_id' => '59',
                    'id' => '37',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '1',
                ],
            ],
            $gateway->loadRoleAssignmentsByRoleId(1)
        );
    }

    /**
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleAssignmentsByRoleIdWithOffsetAndLimit
     */
    public function testLoadRoleAssignmentsByRoleIdWithOffsetAndLimit(): void
    {
        $gateway = $this->getDatabaseGateway();

        self::assertEquals(
            [
                [
                    'contentobject_id' => '11',
                    'id' => '28',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '1',
                ],
                [
                    'contentobject_id' => '42',
                    'id' => '31',
                    'limit_identifier' => '',
                    'limit_value' => '',
                    'role_id' => '1',
                ],
            ],
            $gateway->loadRoleAssignmentsByRoleIdWithOffsetAndLimit(1, 0, 2)
        );
    }

    /**
     * The rows are stored in reverse, and SQLite is told to reverse every result that has no order of its own.
     * A query without a complete order therefore fails here every time, not only now and then.
     *
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRole
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleByIdentifier
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleDraftByRoleId
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoles
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRolesForContentObjects
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleAssignmentsByGroupId
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleAssignmentsByRoleId
     * @covers \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase::loadRoleAssignmentsByRoleIdWithOffsetAndLimit
     */
    public function testRolesPoliciesAndAssignmentsHaveFixedOrder(): void
    {
        $this->insertDatabaseFixture(__DIR__ . '/../../_fixtures/roles_in_reverse.php');

        $connection = $this->getDatabaseConnection();
        $isSqlite = $connection->getDatabasePlatform()->getName() === 'sqlite';
        if ($isSqlite) {
            $connection->exec('PRAGMA reverse_unordered_selects = ON');
        }

        try {
            $this->assertFixedOrder($this->getDatabaseGateway());
        } finally {
            if ($isSqlite) {
                $connection->exec('PRAGMA reverse_unordered_selects = OFF');
            }
        }
    }

    private function assertFixedOrder(DoctrineDatabase $gateway): void
    {
        $role101 = [
            [101, 201, 'Section', '2'],
            [101, 201, 'Section', '1'],
            [101, 201, 'Language', 'eng-US'],
            [101, 202, null, null],
        ];
        $role102 = [[102, 203, null, null]];
        $draft = [[103, 204, 'Section', '2'], [103, 204, 'Language', 'eng-US']];

        $this->assertSame($role101, $this->getPolicyRows($gateway->loadRole(101)));
        $this->assertSame($role101, $this->getPolicyRows($gateway->loadRoleByIdentifier('first')));
        $this->assertSame($draft, $this->getPolicyRows($gateway->loadRoleDraftByRoleId(101)));
        $this->assertSame(
            array_merge($role101, $role102),
            $this->getPolicyRows($gateway->loadRolesForContentObjects([301, 302]))
        );

        $roleIds = array_column($this->getPolicyRows($gateway->loadRoles()), 0);
        $sortedRoleIds = $roleIds;
        sort($sortedRoleIds);
        $this->assertSame($sortedRoleIds, $roleIds);
        $this->assertContains(105, $roleIds);

        $this->assertSame([412, 413], $this->getIds($gateway->loadRoleAssignmentsByGroupId(303)));
        $this->assertSame([411, 412], $this->getIds($gateway->loadRoleAssignmentsByRoleId(104)));
        $this->assertSame([411], $this->getIds($gateway->loadRoleAssignmentsByRoleIdWithOffsetAndLimit(104, 0, 1)));
        $this->assertSame([412], $this->getIds($gateway->loadRoleAssignmentsByRoleIdWithOffsetAndLimit(104, 1, 1)));
    }

    /**
     * Reduces rows to role ID, policy ID, limitation and value.
     */
    private function getPolicyRows(array $rows): array
    {
        return array_map(
            static function (array $row): array {
                return [
                    (int)$row['ezrole_id'],
                    $row['ezpolicy_id'] === null ? null : (int)$row['ezpolicy_id'],
                    $row['ezpolicy_limitation_identifier'],
                    $row['ezpolicy_limitation_value_value'],
                ];
            },
            $rows
        );
    }

    private function getIds(array $rows): array
    {
        return array_map('intval', array_column($rows, 'id'));
    }

    /**
     * Returns a ready to test DoctrineDatabase gateway.
     *
     * @return \eZ\Publish\Core\Persistence\Legacy\User\Role\Gateway\DoctrineDatabase
     *
     * @throws \Doctrine\DBAL\DBALException
     */
    protected function getDatabaseGateway(): DoctrineDatabase
    {
        if (!isset($this->databaseGateway)) {
            $this->databaseGateway = new DoctrineDatabase(
                $this->getDatabaseConnection()
            );
        }

        return $this->databaseGateway;
    }
}
