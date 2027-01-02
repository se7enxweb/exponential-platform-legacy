<?php

/**
 * Content embedded in rich text appears on the page of a visitor.
 *
 *   php tests/DualKernel/embedded_content.php write <id>
 *   php tests/DualKernel/embedded_content.php check <id> <base URL>
 *
 * "write" publishes two folders; the description of the second embeds the first one. "check" opens the page of the
 * second one and expects the name of the first one, which only stands there if the embedded content was rendered.
 * Uses the environment of the project, or APP_ENV. Prints PASS or FAIL and exits 0 or 1.
 */

declare(strict_types=1);

use App\Kernel;
use Ibexa\Contracts\Core\Repository\Repository;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

[$self, $mode, $id, $base] = $argv + [null, null, null, null];
if (!$id || !($mode === 'write' || ($mode === 'check' && $base))) {
    fwrite(STDERR, "usage: $self write <id> | check <id> <base URL>\n");
    exit(2);
}
$environment = (string) $_SERVER['APP_ENV'];
$embedded = "Embedded folder $id";

$kernel = new Kernel($environment, (bool) $_SERVER['APP_DEBUG']);
$kernel->boot();
/** @var Repository $repository */
$repository = $kernel->getContainer()->get('ezpublish.api.repository');

try {
    if ($mode === 'write') {
        $ids = $repository->sudo(static function (Repository $repository) use ($id, $embedded): array {
            $contentService = $repository->getContentService();
            $publish = static function (string $remoteId, string $name, string $description) use ($repository, $contentService): int {
                $struct = $contentService->newContentCreateStruct(
                    $repository->getContentTypeService()->loadContentTypeByIdentifier('folder'),
                    'eng-GB',
                );
                $struct->remoteId = $remoteId;
                $struct->setField('name', $name);
                $struct->setField('description', '<?xml version="1.0" encoding="UTF-8"?>'
                    . '<section xmlns="http://docbook.org/ns/docbook" xmlns:xlink="http://www.w3.org/1999/xlink" version="5.0-variant ezpublish-1.0">'
                    . $description . '</section>');
                $draft = $contentService->createContent($struct, [$repository->getLocationService()->newLocationCreateStruct(2)]);

                return $contentService->publishVersion($draft->getVersionInfo())->id;
            };
            $first = $publish("embedded-$id", $embedded, '<para>The embedded one.</para>');
            $second = $publish("embedding-$id", "Page $id", '<para>Before.</para><ezembed xlink:href="ezcontent://' . $first . '" view="embed"/><para>After.</para>');

            return [$first, $second];
        });
        echo "PASS embedded content: content {$ids[1]} embeds content {$ids[0]}\n";
        exit(0);
    }

    $contentId = $repository->sudo(static fn (Repository $repository): int => $repository->getContentService()->loadContentInfoByRemoteId("embedding-$id")->id);
    $isSiteApi = $kernel->getContainer()->get('ibexa.config.resolver')->getParameter('ng_site_api.site_api_is_primary_content_view');
    $curl = curl_init(rtrim($base, '/') . "/view/content/$contentId/full/1");
    curl_setopt_array($curl, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 180]);
    $html = (string) curl_exec($curl);
    $status = curl_getinfo($curl, CURLINFO_RESPONSE_CODE);
    $what = "in $environment, " . ($isSiteApi ? 'with' : 'without') . ' site_api_is_primary_content_view';
    foreach (['Before.', $embedded, 'After.'] as $text) {
        if ($status !== 200 || !str_contains($html, $text)) {
            preg_match('~<!--(.{0,400})~s', $html, $error);
            throw new RuntimeException("$what: HTTP $status, \"$text\" " . (str_contains($html, $text) ? 'is there' : 'is missing') . '. ' . trim($error[1] ?? ''));
        }
    }
} catch (Throwable $e) {
    echo 'FAIL embedded content: ', $e::class, ': ', $e->getMessage(), "\n";
    exit(1);
}

echo "PASS embedded content: on the page $what\n";
exit(0);
