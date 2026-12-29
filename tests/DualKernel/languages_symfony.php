<?php

/**
 * Languages of a shared database, Platform side, in a console command as an import
 * or a cron job would run.
 *
 *   php tests/DualKernel/languages_symfony.php list          the language codes the Platform knows
 *   php tests/DualKernel/languages_symfony.php add <code>    adds a language, then as list
 */

declare(strict_types=1);

use eZ\Publish\API\Repository\Repository;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\ArrayInput;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
require_once $root . '/app/AppKernel.php';
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
$kernel = new AppKernel((string) getenv('SYMFONY_ENV'), false);

[, $mode, $code] = $argv + [null, 'list', null];
$application = new Application($kernel);
$application->setCatchExceptions(false);
$application->setAutoExit(false);
// not a static function: the console binds it to the command
$application->add((new Command('test:languages'))->setCode(function () use ($kernel, $mode, $code): int {
    /** @var Repository $repository */
    $repository = $kernel->getContainer()->get('ezpublish.api.repository');
    echo $repository->sudo(static function (Repository $repository) use ($mode, $code): string {
        $languageService = $repository->getContentLanguageService();
        if ($mode === 'add') {
            $struct = $languageService->newLanguageCreateStruct();
            $struct->languageCode = $code;
            $struct->name = $code;
            $languageService->createLanguage($struct);
        }
        $codes = [];
        foreach ($languageService->loadLanguages() as $language) {
            $codes[] = $language->languageCode;
        }
        sort($codes);

        return 'languages: ' . implode(' ', $codes);
    }), "\n";

    return 0;
}));

try {
    exit($application->run(new ArrayInput(['command' => 'test:languages'])));
} catch (Throwable $e) {
    echo get_class($e), ': ', $e->getMessage(), "\n";
    exit(1);
}
