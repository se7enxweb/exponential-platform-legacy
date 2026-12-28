<?php

// Is the connection of the project a lazy proxy, and does it save, also in a nested transaction?

declare(strict_types=1);

use App\Kernel;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$kernel = new Kernel((string)$_SERVER['APP_ENV'], false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine.dbal.default_connection');

$failed = 0;
$say = static function (string $what, bool $ok) use (&$failed): void {
    echo $ok ? 'ok     ' : 'WRONG  ', $what, "\n";
    $failed += $ok ? 0 : 1;
};
$name = static fn (): string => (string)$db->fetchOne('SELECT name FROM ezsection WHERE id = 1');
$set = static fn (string $value) => $db->executeStatement('UPDATE ezsection SET name = ? WHERE id = 1', [$value]);

$say('a lazy proxy: ' . get_class($db), $db instanceof ProxyManager\Proxy\ValueHolderInterface);
$before = $name();
$say('the driver behind it: ' . get_class($db->getDriver()), $db->getDriver() instanceof Ibexa\DoctrineSchema\Driver\Sqlite\Driver);
echo '       the connection behind it: ', get_class($db->getWrappedValueHolderValue()), "\n";

$db->beginTransaction();
$db->beginTransaction();
$set('nested');
$db->commit();
$db->commit();
$say('a nested transaction is saved', $name() === 'nested');

$db->beginTransaction();
$db->beginTransaction();
$set('undone');
$db->rollBack();
$db->rollBack();
$say('a nested transaction is undone', $name() === 'nested');

$db->beginTransaction();
$db->beginTransaction();
$db->commit();
$db->commit();
$say('one without a statement ends', $db->getTransactionNestingLevel() === 0);

$set($before);
exit($failed === 0 ? 0 : 1);
