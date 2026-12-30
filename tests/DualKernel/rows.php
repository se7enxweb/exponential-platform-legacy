<?php

/** Prints every table of the project's database with its number of rows. */

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
$kernel = new Kernel((string) $_SERVER['APP_ENV'], false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
$sql = [
    'mysql' => 'SELECT table_name AS t FROM information_schema.tables WHERE table_schema = DATABASE()',
    'postgresql' => "SELECT table_name AS t FROM information_schema.tables WHERE table_schema = 'public'",
    'sqlite' => "SELECT name AS t FROM sqlite_master WHERE type = 'table'",
][$db->getDatabasePlatform()->getName()];
$tables = $db->executeQuery($sql)->fetchFirstColumn();
sort($tables);
foreach ($tables as $table) {
    echo $table, ' ', $db->executeQuery('SELECT count(*) FROM ' . $table)->fetchOne(), "\n";
}
