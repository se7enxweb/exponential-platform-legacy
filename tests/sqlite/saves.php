<?php

/**
 * Several people save content at the same time: one process of the test.
 *
 *   php tests/sqlite/saves.php type                      which content type the test uses
 *   php tests/sqlite/saves.php save <process> <items>    creates, publishes, edits and publishes again
 *   php tests/sqlite/saves.php hold                      writes once and stays open
 *   php tests/sqlite/saves.php check <directory>         compares the database with what the processes reported
 */

declare(strict_types=1);

use App\Kernel;
use eZ\Publish\API\Repository\Repository;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');
error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);

[, $mode, $argument, $items] = $argv + [null, null, null, null];
$directory = $root . '/var/saves';

$kernel = new Kernel((string)$_SERVER['APP_ENV'], false);
$kernel->boot();
$container = $kernel->getContainer();
/** @var Repository $repository */
$repository = $container->get('ezpublish.api.repository');
$connection = $container->get('doctrine.dbal.default_connection');

[$type, $field] = $repository->sudo(static function (Repository $repository): array {
    foreach ([['folder', 'name'], ['ng_folder', 'title'], ['ng_article', 'title'], ['article', 'title']] as [$type, $field]) {
        try {
            if ($repository->getContentTypeService()->loadContentTypeByIdentifier($type)->getFieldDefinition($field) !== null) {
                return [$type, $field];
            }
        } catch (Throwable $e) {
        }
    }

    throw new RuntimeException('no content type for the test');
});

if ($mode === 'type') {
    echo $type, '.', $field, ' on ', get_class($connection->getWrappedConnection()), "\n";
    exit(0);
}

if ($mode === 'hold') {
    // a command of root that has written and is still running
    $connection->executeStatement('UPDATE ezcontentobject SET modified = modified WHERE id = 1');
    touch("$directory/holding");
    sleep(300);
    exit(0);
}

if ($mode === 'save') {
    touch("$directory/ready-$argument");
    while (!file_exists("$directory/go")) {
        usleep(1000);
    }

    $report = fopen("$directory/report-$argument.txt", 'w');
    $say = static function (string ...$words) use ($report): void {
        fwrite($report, implode("\t", $words) . "\n");
    };
    // the reason is often in the exception before: with SQLSTATE and SQLite's own code
    $describe = static function (Throwable $e): string {
        $words = [];
        do {
            $info = $e instanceof PDOException ? ' [' . implode(' ', array_slice((array)$e->errorInfo, 0, 2)) . ']' : '';
            $words[] = get_class($e) . $info . ': ' . str_replace(["\n", "\t"], ' ', substr($e->getMessage(), 0, 300));
        } while ($e = $e->getPrevious());

        return implode(' <- ', $words);
    };
    for ($i = 0; $i < (int)$items; ++$i) {
        $remoteId = (getenv('SAVES_PREFIX') ?: 'saves') . "-$argument-$i";
        $contentId = null;
        foreach (['first', 'second'] as $step) {
            $name = "$step text of $argument-$i";
            $began = microtime(true);
            try {
                $contentId = $repository->sudo(static function (Repository $repository) use ($step, $remoteId, $contentId, $name, $type, $field): int {
                    $service = $repository->getContentService();
                    if ($step === 'first') {
                        $struct = $service->newContentCreateStruct(
                            $repository->getContentTypeService()->loadContentTypeByIdentifier($type),
                            'eng-GB'
                        );
                        $struct->remoteId = $remoteId;
                        $struct->setField($field, $name);
                        $draft = $service->createContent($struct, [$repository->getLocationService()->newLocationCreateStruct(2)]);
                    } else {
                        $draft = $service->createContentDraft($service->loadContentInfo($contentId));
                        $struct = $service->newContentUpdateStruct();
                        $struct->initialLanguageCode = 'eng-GB';
                        $struct->setField($field, $name);
                        $draft = $service->updateContent($draft->getVersionInfo(), $struct);
                    }

                    return $service->publishVersion($draft->getVersionInfo())->id;
                });
                $say('saved', $remoteId, $name, $step === 'first' ? '1' : '2');
            } catch (Throwable $e) {
                $say('failed', $remoteId, $name, sprintf('%s after %.2f s: %s', $step, microtime(true) - $began, $describe($e)));
                if ($step === 'first') {
                    $say('failed', $remoteId, "second text of $argument-$i", 'nothing to edit, the first save had failed');
                    break;
                }
            }
        }
    }
    exit(0);
}

// check
$saved = $failed = 0;
$expected = $reasons = $times = [];
foreach (glob("$argument/report-*.txt") as $file) {
    foreach (file($file, FILE_IGNORE_NEW_LINES) as $line) {
        [$result, $remoteId, $name, $detail] = explode("\t", $line);
        if ($result === 'saved') {
            ++$saved;
            $expected[$remoteId] = [$name, (int)$detail];
        } else {
            ++$failed;
            $reason = preg_replace('/ after ([0-9.]+) s/', '', $detail);
            // the ids and names differ from save to save
            $reason = substr(preg_replace('/\d{3,}|(?:first|second) text of [\d-]+/', '#', $reason), 0, 900);
            if (preg_match('/ after ([0-9.]+) s/', $detail, $match)) {
                $times[$reason][] = (float)$match[1];
            }
            $reasons[$reason] = ($reasons[$reason] ?? 0) + 1;
        }
    }
}

$missing = 0;
$repository->sudo(static function (Repository $repository) use ($expected, $field, &$missing): void {
    foreach ($expected as $remoteId => [$name, $version]) {
        try {
            $content = $repository->getContentService()->loadContentByRemoteId($remoteId);
            $found = [(string)$content->getFieldValue($field), $content->getVersionInfo()->versionNo, $content->contentInfo->isPublished()];
            $location = $repository->getLocationService()->loadLocation($content->contentInfo->mainLocationId);
            if ($found !== [$name, $version, true] || $location->parentLocationId !== 2) {
                throw new RuntimeException('found ' . json_encode($found));
            }
        } catch (Throwable $e) {
            ++$missing;
            echo "MISSING $remoteId \"$name\" version $version: ", $e->getMessage(), "\n";
        }
    }
});

// what a save that failed must not leave behind: contents without a place, places without a content, a second row with one path
$leftovers = [];
foreach ([
    'contents of the test that no save reported' => "SELECT COUNT(*) FROM ezcontentobject WHERE remote_id LIKE 'saves-%'",
    'published contents without a place' => "SELECT COUNT(*) FROM ezcontentobject c WHERE c.status = 1 AND c.remote_id LIKE 'saves-%' AND NOT EXISTS (SELECT 1 FROM ezcontentobject_tree t WHERE t.contentobject_id = c.id)",
    'places without a content' => 'SELECT COUNT(*) FROM ezcontentobject_tree t WHERE t.contentobject_id > 0 AND NOT EXISTS (SELECT 1 FROM ezcontentobject c WHERE c.id = t.contentobject_id)',
    'published contents with several published versions' => "SELECT COUNT(*) FROM (SELECT v.contentobject_id FROM ezcontentobject_version v JOIN ezcontentobject c ON c.id = v.contentobject_id WHERE c.remote_id LIKE 'saves-%' AND v.status = 1 GROUP BY v.contentobject_id HAVING COUNT(*) > 1) x",
] as $label => $sql) {
    $leftovers[$label] = (int)$connection->fetchOne($sql);
}
$leftovers['contents of the test that no save reported'] -= count($expected);

$integrity = (string)$connection->fetchOne('PRAGMA integrity_check');
printf("RESULT saved=%d failed=%d missing=%d integrity=%s journal=%s\n", $saved, $failed, $missing, $integrity, $connection->fetchOne('PRAGMA journal_mode'));
foreach ($leftovers as $label => $number) {
    echo "$label: $number\n";
}
arsort($reasons);
foreach (array_slice($reasons, 0, 6, true) as $reason => $number) {
    $range = isset($times[$reason]) ? sprintf(' (after %.2f to %.2f s)', min($times[$reason]), max($times[$reason])) : '';
    echo "$number x $reason$range\n";
}

file_put_contents("$argument/result.json", json_encode([
    'saved' => $saved, 'failed' => $failed, 'missing' => $missing, 'integrity' => $integrity, 'leftovers' => array_sum($leftovers),
]));
