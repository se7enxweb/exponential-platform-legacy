<?php

/**
 * @copyright Copyright (C) 1998-2026 7x (se7enx.com). All rights reserved.
 * @license   GNU General Public License v2 or later
 */

declare(strict_types=1);

namespace App\Installer;

use Doctrine\DBAL\Connection;
use EzSystems\DoctrineSchema\API\Event\SchemaBuilderEvent;
use EzSystems\DoctrineSchema\API\Event\SchemaBuilderEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Gives ezcontentobject_attribute.id its sequence back on MySQL, MariaDB and
 * PostgreSQL.
 *
 * se7enxweb/ezplatform-kernel 1.3.43 and later declare that column without
 * autoincrement, a change made for SQLite. On PostgreSQL the install then
 * stops, because the kernel's seed data sets ezcontentobject_attribute_id_seq,
 * which no longer exists; on MySQL and MariaDB the column loses AUTO_INCREMENT,
 * which every new field of a content item relies on. SQLite is left as the
 * kernel builds it (its ids come from the gateway, and a composite primary key
 * cannot autoincrement there).
 *
 * Runs after the kernel's BuildSchemaSubscriber (priority 200), which loads the
 * schema file.
 */
final class ContentObjectAttributeIdSubscriber implements EventSubscriberInterface
{
    private Connection $db;

    public function __construct(Connection $db)
    {
        $this->db = $db;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            SchemaBuilderEvents::BUILD_SCHEMA => ['onBuildSchema', 100],
        ];
    }

    public function onBuildSchema(SchemaBuilderEvent $event): void
    {
        if ($this->db->getDatabasePlatform()->getName() === 'sqlite') {
            return;
        }

        $schema = $event->getSchema();
        if (!$schema->hasTable('ezcontentobject_attribute')) {
            return;
        }

        $column = $schema->getTable('ezcontentobject_attribute')->getColumn('id');
        if (!$column->getAutoincrement()) {
            $column->setAutoincrement(true);
            $column->setDefault(null);
        }
    }
}
