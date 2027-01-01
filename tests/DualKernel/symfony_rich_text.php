<?php

/**
 * Dual kernel check of rich text, Symfony side. Reads the text and the link that Exponential 6 (Legacy) has stored
 * (legacy_rich_text.php, write), then publishes a new version with another text and link for it to read.
 *
 *   php tests/DualKernel/symfony_rich_text.php <remote_id> <expected text> <new text>
 *
 * Prints PASS or FAIL and exits 0 or 1.
 */

declare(strict_types=1);

use App\Kernel;
use Ibexa\Contracts\Core\Repository\Repository;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

[$self, $remoteId, $expected, $new] = $argv + [null, null, null, null];
if (!$remoteId || !$expected || !$new) {
    fwrite(STDERR, "usage: $self <remote_id> <expected text> <new text>\n");
    exit(2);
}

$kernel = new Kernel((string) $_SERVER['APP_ENV'], false);
$kernel->boot();
/** @var Repository $repository */
$repository = $kernel->getContainer()->get('ezpublish.api.repository');

try {
    $result = $repository->sudo(static function (Repository $repository) use ($remoteId, $expected, $new): string {
        $contentService = $repository->getContentService();
        $check = static function (string $text, string $url) use ($contentService, $remoteId): int {
            $content = $contentService->loadContentByRemoteId($remoteId);
            $stored = (string) $content->getFieldValue('description');
            if (!str_contains($stored, htmlspecialchars($text)) || !str_contains($stored, '"' . $url . '"')) {
                throw new RuntimeException("expected \"$text\" with a link to $url, got: $stored");
            }

            return $content->getVersionInfo()->versionNo;
        };
        $check($expected, 'https://example.com/second');

        $draft = $contentService->createContentDraft($contentService->loadContentByRemoteId($remoteId)->contentInfo);
        $struct = $contentService->newContentUpdateStruct();
        $struct->setField('description', '<?xml version="1.0" encoding="UTF-8"?>'
            . '<section xmlns="http://docbook.org/ns/docbook" xmlns:xlink="http://www.w3.org/1999/xlink" version="5.0-variant ezpublish-1.0">'
            . '<para>' . htmlspecialchars($new) . ' <link xlink:href="https://example.com/platform" xlink:show="none">link</link></para></section>');
        $contentService->publishVersion($contentService->updateContent($draft->getVersionInfo(), $struct)->getVersionInfo());

        return 'read, and published as version ' . $check($new, 'https://example.com/platform');
    });
} catch (Throwable $e) {
    echo 'FAIL symfony rich text: ', $e::class, ': ', $e->getMessage(), "\n";
    exit(1);
}

echo 'PASS symfony rich text: ', $result, "\n";
exit(0);
