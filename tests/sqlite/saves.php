<?php

/**
 * Runs saves-command.php as a console command, as an import or a cron job would: the legacy bridge changes to its handler
 * for the command line when a command starts.
 */

declare(strict_types=1);

use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
require_once $root . '/app/AppKernel.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

$kernel = new AppKernel((string)getenv('SYMFONY_ENV'), false);
$application = new Application($kernel);
$application->add((new Command('test:saves'))->setCode(static function () use ($kernel, $argv): int {
    require __DIR__ . '/saves-command.php';

    return 0;
}));
$application->run(new ArrayInput(['command' => 'test:saves']));
