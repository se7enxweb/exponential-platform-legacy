<?php

/**
 * After an installation: reads every column of every table in the schema file of the installed
 * Exponential from the project's database, with the Platform's connection.
 *
 *   php tests/DualKernel/schema.php
 *
 * Prints PASS or FAIL and exits 0 or 1.
 */

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

$kernel = new Kernel((string) $_SERVER['APP_ENV'], false);
$kernel->boot();
/** @var Doctrine\DBAL\Connection $db */
$db = $kernel->getContainer()->get('doctrine')->getConnection();

$schema = null;
include $root . '/ezpublish_legacy/share/db_schema.dba';
$tables = array_filter((array) $schema, static fn ($name) => $name[0] !== '_', ARRAY_FILTER_USE_KEY);

$missing = [];
$columns = 0;
foreach ($tables as $table => $definition) {
    foreach (array_keys($definition['fields']) as $column) {
        ++$columns;
        try {
            $db->fetchAllAssociative("SELECT t.$column FROM $table t WHERE 1 = 0");
        } catch (Throwable $e) {
            $missing[] = "$table.$column";
        }
    }
}

if ($missing !== [] || $columns === 0) {
    echo 'FAIL schema: ', count($missing), " of $columns columns cannot be read: ", implode(', ', $missing), "\n";
    exit(1);
}
echo 'PASS schema: ', count($tables), " tables with $columns columns\n";
