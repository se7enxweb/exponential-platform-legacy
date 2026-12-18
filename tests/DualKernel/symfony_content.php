<?php

/**
 * Dual kernel check, Symfony side. Boots the Platform kernel and either creates
 * and publishes a content item or reads one back, both by remote id.
 *
 *   php tests/DualKernel/symfony_content.php write <remote_id> <name>
 *   php tests/DualKernel/symfony_content.php read  <remote_id> <expected name>
 *
 * Content type and field: DUAL_KERNEL_TYPE and DUAL_KERNEL_FIELD, else the first
 * of folder.name, ng_folder.title, ng_folder.name, ng_article.title,
 * article.title that exists; parent location: DUAL_KERNEL_PARENT (default 2).
 * Prints PASS or FAIL and exits 0 or 1.
 */

declare(strict_types=1);

use App\Kernel;
use Ibexa\Contracts\Core\Repository\Repository;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

[$self, $mode, $remoteId, $name] = $argv + [null, null, null, null];
if (!in_array($mode, ['write', 'read'], true) || !$remoteId || !$name) {
    fwrite(STDERR, "usage: $self write|read <remote_id> <name>\n");
    exit(2);
}

$candidates = getenv('DUAL_KERNEL_TYPE')
    ? [[getenv('DUAL_KERNEL_TYPE'), getenv('DUAL_KERNEL_FIELD') ?: 'name']]
    : [['folder', 'name'], ['ng_folder', 'title'], ['ng_folder', 'name'], ['ng_article', 'title'], ['article', 'title']];
$parent = (int) (getenv('DUAL_KERNEL_PARENT') ?: 2);

$kernel = new Kernel((string) $_SERVER['APP_ENV'], false);
$kernel->boot();
/** @var Repository $repository */
$repository = $kernel->getContainer()->get('ezpublish.api.repository');

try {
    [$type, $field] = $repository->sudo(static function (Repository $repository) use ($candidates): array {
        foreach ($candidates as [$type, $field]) {
            try {
                if ($repository->getContentTypeService()->loadContentTypeByIdentifier($type)->getFieldDefinition($field) !== null) {
                    return [$type, $field];
                }
            } catch (Throwable) {
            }
        }

        throw new RuntimeException('none of the content types ' . json_encode($candidates) . ' exists');
    });
    $result = $repository->sudo(static function (Repository $repository) use ($mode, $remoteId, $name, $type, $field, $parent): string {
        $contentService = $repository->getContentService();
        if ($mode === 'write') {
            $struct = $contentService->newContentCreateStruct(
                $repository->getContentTypeService()->loadContentTypeByIdentifier($type),
                'eng-GB',
            );
            $struct->remoteId = $remoteId;
            $struct->setField($field, $name);
            $draft = $contentService->createContent(
                $struct,
                [$repository->getLocationService()->newLocationCreateStruct($parent)],
            );
            $content = $contentService->publishVersion($draft->getVersionInfo());

            return 'written content ' . $content->id;
        }

        $content = $contentService->loadContentByRemoteId($remoteId);
        $value = (string) $content->getFieldValue($field);
        if ($value !== $name) {
            $fields = [];
            foreach ($content->getFields() as $f) {
                $fields[] = $f->fieldDefIdentifier . '/' . $f->fieldTypeIdentifier . '/' . $f->languageCode . '=' . substr((string) $f->value, 0, 40);
            }
            throw new RuntimeException("content $remoteId has \"$value\", expected \"$name\"; version " . $content->getVersionInfo()->versionNo
                . ', languages ' . implode(',', $content->getVersionInfo()->languageCodes) . '; fields: ' . implode('; ', $fields));
        }

        return 'read content ' . $content->id . ' "' . $value . '"';
    });
} catch (Throwable $e) {
    echo 'FAIL symfony ', $mode, ': ', $e->getMessage(), "\n";
    exit(1);
}

echo 'PASS symfony ', $mode, ': ', $result, " ($type.$field)\n";
exit(0);
