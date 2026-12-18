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

    public function importData(): void
    {
        if ($this->db->getDatabasePlatform()->getName() === 'sqlite') {
            // Point to the project's own data/ directory which ships
            // data/sqlite/cleandata.sql (vendor kernel has no sqlite version).
            $this->baseDataDir = $this->projectDir . '/data';
        }

        parent::importData();
        $this->allowLoginToLegacySiteaccesses();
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
