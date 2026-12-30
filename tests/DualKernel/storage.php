<?php

/**
 * Dual kernel check of the stored files: images and other binary files of both kernels.
 *
 *   php tests/DualKernel/storage.php demo           the files of the demo content are where the web server reads them
 *   php tests/DualKernel/storage.php upload [url]   an image is stored, and the site at this address delivers it
 *
 * Prints PASS or FAIL and exits 0 or 1.
 */

declare(strict_types=1);

use App\Kernel;
use Ibexa\Contracts\Core\Repository\Repository;
use Ibexa\Core\FieldType\Image\Value as ImageValue;
use Symfony\Component\Dotenv\Dotenv;

$root = dirname(__DIR__, 2);
$public = $root . '/public/var/site/storage';
$legacy = $root . '/ezpublish_legacy/var/site/storage';

$fail = static function (string $message) use ($argv): never {
    echo 'FAIL storage ', $argv[1] ?? '', ': ', $message, "\n";
    exit(1);
};

foreach ([$public, $legacy] as $directory) {
    if (!is_dir($directory)) {
        $fail(is_link($directory) ? "$directory is a link that leads nowhere: " . readlink($directory) : "$directory does not exist");
    }
}
if (realpath($public) !== realpath($legacy)) {
    $fail("the kernels store files in two places: $public and $legacy");
}

if (($argv[1] ?? '') === 'demo') {
    $sources = glob($root . '/vendor/{netgen,se7enxweb}/media-site-data/netgen-media/storage', GLOB_BRACE | GLOB_ONLYDIR) ?: [];
    if ($sources === []) {
        $fail('the package with the demo files is not installed');
    }
    $files = $missing = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($sources[0], FilesystemIterator::SKIP_DOTS)) as $file) {
        ++$files;
        $path = substr($file->getPathname(), strlen($sources[0]));
        if (!is_file($public . $path) || filesize($public . $path) !== $file->getSize()) {
            if (++$missing <= 5) {
                echo 'missing: ', $path, "\n";
            }
        }
    }
    if ($files === 0 || $missing > 0) {
        $fail("$missing of $files demo files are missing in $public");
    }
    echo "PASS storage demo: $files files\n";
    exit(0);
}

if (($argv[1] ?? '') !== 'upload') {
    fwrite(STDERR, "usage: {$argv[0]} demo|upload [url]\n");
    exit(2);
}

require $root . '/vendor/autoload.php';
(new Dotenv())->bootEnv($root . '/.env');

$image = sys_get_temp_dir() . '/dual-kernel-' . bin2hex(random_bytes(4)) . '.png';
$picture = imagecreatetruecolor(64, 48);
imagefill($picture, 0, 0, (int) imagecolorallocate($picture, random_int(0, 255), random_int(0, 255), random_int(0, 255)));
imagepng($picture, $image);

$kernel = new Kernel((string) $_SERVER['APP_ENV'], false);
$kernel->boot();
/** @var Repository $repository */
$repository = $kernel->getContainer()->get('ezpublish.api.repository');

try {
    $uri = $repository->sudo(static function (Repository $repository) use ($image): string {
        $types = $repository->getContentTypeService();
        $fieldTypes = $repository->getFieldTypeService();
        $identifier = 'dual_kernel_image_' . bin2hex(random_bytes(4));

        $struct = $types->newContentTypeCreateStruct($identifier);
        $struct->mainLanguageCode = 'eng-GB';
        $struct->names = ['eng-GB' => 'Dual kernel image'];
        $struct->nameSchema = '<name>';
        $name = $types->newFieldDefinitionCreateStruct('name', $fieldTypes->hasFieldType('ibexa_string') ? 'ibexa_string' : 'ezstring');
        $name->position = 1;
        $struct->addFieldDefinition($name);
        $picture = $types->newFieldDefinitionCreateStruct('image', $fieldTypes->hasFieldType('ibexa_image') ? 'ibexa_image' : 'ezimage');
        $picture->position = 2;
        $struct->addFieldDefinition($picture);
        $types->publishContentTypeDraft($types->createContentType($struct, [$types->loadContentTypeGroup(1)]));

        $contents = $repository->getContentService();
        $content = $contents->newContentCreateStruct($types->loadContentTypeByIdentifier($identifier), 'eng-GB');
        $content->setField('name', 'Stored image');
        $content->setField('image', new ImageValue([
            'inputUri' => $image,
            'fileName' => 'stored-image.png',
            'fileSize' => filesize($image),
            'alternativeText' => 'Stored image',
        ]));
        $draft = $contents->createContent($content, [$repository->getLocationService()->newLocationCreateStruct(2)]);
        $published = $contents->publishVersion($draft->getVersionInfo());

        return (string) $contents->loadContent($published->id)->getFieldValue('image')->uri;
    });
} catch (Throwable $e) {
    $fail($e::class . ': ' . $e->getMessage());
}

$path = (string) parse_url($uri, PHP_URL_PATH);
$stored = $root . '/public' . rawurldecode($path);
if (!is_file($stored) || hash_file('sha256', $stored) !== hash_file('sha256', $image)) {
    $fail("the image is not stored at $stored");
}
if (!str_starts_with((string) realpath($stored), realpath($legacy) . '/')) {
    $fail("the Exponential 6 kernel does not see $stored");
}
if (isset($argv[2])) {
    $delivered = @file_get_contents(rtrim($argv[2], '/') . $path);
    if ($delivered === false || hash('sha256', $delivered) !== hash_file('sha256', $image)) {
        $fail("the site does not deliver $path");
    }
}
echo 'PASS storage upload: ', $path, "\n";
