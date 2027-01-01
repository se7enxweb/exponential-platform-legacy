<?php

/**
 * The files of the default file storage (default_filesystem in config/packages/oneup_flysystem.yaml) survive a cache
 * clear.
 *
 * Usage, in the project, with the environment of the site:
 *   php tests/FileStorage/default_filesystem.php
 */

use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter;

$projectDir = dirname(__DIR__, 2);
require $projectDir . '/vendor/autoload.php';

function check(string $what, bool $passed): void
{
    echo $passed ? 'PASS ' : 'FAIL ', $what, PHP_EOL;
    if (!$passed) {
        exit(1);
    }
}

function console(string ...$arguments): string
{
    global $projectDir;

    $command = array_map('escapeshellarg', [PHP_BINARY, $projectDir . '/bin/console', ...$arguments]);
    exec(implode(' ', $command), $output, $status);
    check('bin/console ' . $arguments[0] . ' ends without an error', $status === 0);

    return implode("\n", $output);
}

$config = json_decode(console('debug:config', 'oneup_flysystem', '--format=json'), true, 512, JSON_THROW_ON_ERROR);
$location = ($config['oneup_flysystem'] ?? $config)['adapters']['default_adapter']['local']['location'];
check('the files lie in var/storage/flysystem', $location === $projectDir . '/var/storage/flysystem');

$parameter = json_decode(console('debug:container', '--parameter=kernel.cache_dir', '--format=json'), true, 512, JSON_THROW_ON_ERROR);
$cacheDir = $parameter['kernel.cache_dir'];

$name = 'check-' . bin2hex(random_bytes(6)) . '.txt';
$storage = new Filesystem(new LocalFilesystemAdapter($location));
$storage->write($name, 'kept');
file_put_contents($cacheDir . '/' . $name, 'removed');

// cache:clear keeps a container that was built in the same second
sleep(2);
console('cache:clear');
clearstatcache();

check('cache:clear renewed the cache', !file_exists($cacheDir . '/' . $name));
check('the stored file is there after cache:clear', $storage->fileExists($name) && $storage->read($name) === 'kept');
$storage->delete($name);
