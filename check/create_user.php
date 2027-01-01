<?php

/**
 * Creates an enabled user in a project and looks whether the bundle has remembered it.
 *
 * Usage, in the project:
 *   php create_user.php
 *   php create_user.php --without-table   the table is missing: the user is created all the same, in a transaction too
 */

declare(strict_types=1);

use Ibexa\Contracts\Core\Repository\Repository;
use Symfony\Component\Dotenv\Dotenv;

$project = getcwd();
require $project . '/vendor/autoload.php';
(new Dotenv())->bootEnv($project . '/.env');

$kernel = new App\Kernel($_SERVER['APP_ENV'], false);
$kernel->boot();
// The kernel of Exponential replaces it and hides what went wrong
set_exception_handler(static function (Throwable $exception): never {
    echo 'FAIL ', $exception::class, ': ', $exception->getMessage(), PHP_EOL;
    exit(1);
});
$container = $kernel->getContainer();
$connection = $container->get('doctrine')->getConnection();
$withoutTable = in_array('--without-table', $argv, true);

if ($withoutTable) {
    $connection->beginTransaction();
}

$login = 'new-user-' . bin2hex(random_bytes(4));
$id = $container->get('ezpublish.api.repository')->sudo(static function (Repository $repository) use ($login): int {
    $users = $repository->getUserService();
    $struct = $users->newUserCreateStruct($login, $login . '@example.com', 'Aa1!' . bin2hex(random_bytes(8)), 'eng-GB');
    $struct->setField('first_name', 'New');
    $struct->setField('last_name', 'User');
    $groups = [];
    foreach ($users->loadUserGroupsOfUser($users->loadUserByLogin('admin')) as $group) {
        $groups[] = $group;
    }

    return $users->createUser($struct, $groups)->id;
});
echo 'PASS the user is created: ', $id, PHP_EOL;

if ($withoutTable) {
    // On PostgreSQL this fails if a statement failed before
    $connection->commit();
    $stored = (int) $connection->fetchOne('SELECT COUNT(*) FROM ibexa_user WHERE contentobject_id = ?', [$id]);
    $isOpen = $container->get('doctrine')->getManager()->isOpen();
    echo $stored === 1 ? 'PASS' : 'FAIL', ' the user is stored after the transaction', PHP_EOL;
    echo $isOpen ? 'PASS' : 'FAIL', ' the entity manager can be used', PHP_EOL;
    exit($stored === 1 && $isOpen ? 0 : 1);
}

$activated = $connection->fetchOne('SELECT is_activated FROM nguser_setting WHERE user_id = ?', [$id]);
if ((int) $activated !== 1) {
    echo 'FAIL the site does not remember that the user is activated', PHP_EOL;
    exit(1);
}
echo 'PASS the site remembers that the user is activated', PHP_EOL;
