<?php

/**
 * Creates a content type with an enhanced selection and a content item, and looks whether the choice is stored.
 *
 * Usage, in the project: php store_selection.php
 */

declare(strict_types=1);

use Ibexa\Contracts\Core\Repository\Repository;
use Netgen\Bundle\EnhancedSelectionBundle\Core\FieldType\EnhancedSelection\Value;
use Symfony\Component\Dotenv\Dotenv;

$project = \getcwd();

require $project . '/vendor/autoload.php';
(new Dotenv())->bootEnv($project . '/.env');

$kernel = new App\Kernel($_SERVER['APP_ENV'], false);
$kernel->boot();
// The kernel of Exponential replaces it and hides what went wrong
\set_exception_handler(static function (Throwable $exception): never {
    echo 'FAIL ', $exception::class, ': ', $exception->getMessage(), \PHP_EOL;

    exit(1);
});
$container = $kernel->getContainer();
$connection = $container->get('doctrine')->getConnection();

$choice = $container->get('ibexa.api.repository')->sudo(static function (Repository $repository): array {
    $types = $repository->getContentTypeService();
    $typeStruct = $types->newContentTypeCreateStruct('choice_' . \bin2hex(\random_bytes(4)));
    $typeStruct->mainLanguageCode = 'eng-GB';
    $typeStruct->names = ['eng-GB' => 'Choice'];
    $typeStruct->nameSchema = '<title>';
    $title = $types->newFieldDefinitionCreateStruct('title', 'ezstring');
    $title->names = ['eng-GB' => 'Title'];
    $title->position = 1;
    $typeStruct->addFieldDefinition($title);
    $selection = $types->newFieldDefinitionCreateStruct('color', 'sckenhancedselection');
    $selection->names = ['eng-GB' => 'Color'];
    $selection->position = 2;
    $selection->fieldSettings = [
        'options' => [
            ['name' => ['eng-GB' => 'Red'], 'identifier' => 'red', 'priority' => 1, 'language_code' => 'eng-GB'],
            ['name' => ['eng-GB' => 'Blue'], 'identifier' => 'blue', 'priority' => 2, 'language_code' => 'eng-GB'],
        ],
        'isMultiple' => true,
    ];
    $typeStruct->addFieldDefinition($selection);
    $draft = $types->createContentType($typeStruct, [$types->loadContentTypeGroupByIdentifier('Content')]);
    $types->publishContentTypeDraft($draft);

    $contents = $repository->getContentService();
    $struct = $contents->newContentCreateStruct($types->loadContentTypeByIdentifier($draft->identifier), 'eng-GB');
    $struct->setField('title', 'A choice');
    $struct->setField('color', new Value(['red', 'blue']));
    $content = $contents->createContent($struct, [$repository->getLocationService()->newLocationCreateStruct(2)]);
    $content = $contents->publishVersion($content->getVersionInfo());
    $value = $contents->loadContent($content->id)->getFieldValue('color');

    return [$content->getField('color')->id, $value->identifiers];
});

[$fieldId, $identifiers] = $choice;
\sort($identifiers);
$stored = $connection->fetchFirstColumn(
    'SELECT identifier FROM sckenhancedselection WHERE contentobject_attribute_id = ? ORDER BY identifier',
    [$fieldId],
);
$isRight = $identifiers === ['blue', 'red'] && $stored === ['blue', 'red'];
echo $isRight ? 'PASS' : 'FAIL', ' the choice is stored and read: ', \json_encode([$identifiers, $stored]), \PHP_EOL;

exit($isRight ? 0 : 1);
