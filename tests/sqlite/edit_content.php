<?php

/**
 * Edits an article several times, a content type twice, and adds a translation, in the installed project of the
 * current directory. On SQLite, first compares the key of every table with the schema files of the packages.
 *
 *   cd <project>; php <path>/edit_content.php
 */

declare(strict_types=1);

$root = getcwd();
if (!isset($kernel)) {
    require $root . '/vendor/autoload.php';
    (new Symfony\Component\Dotenv\Dotenv())->bootEnv($root . '/.env');
    error_reporting(E_ALL & ~E_DEPRECATED & ~E_USER_DEPRECATED);
    $kernel = new App\Kernel((string)$_SERVER['APP_ENV'], false);
    $kernel->boot();
}
$container = $kernel->getContainer();
$connection = $container->get('doctrine.dbal.default_connection');
$repository = $container->get($container->has('ezpublish.api.repository') ? 'ezpublish.api.repository' : 'ibexa.api.repository');

$fetch = static function (string $sql) use ($connection): array {
    return method_exists($connection, 'fetchAllAssociative') ? $connection->fetchAllAssociative($sql) : $connection->fetchAll($sql);
};

$failed = 0;
$step = static function (string $name, callable $do) use (&$failed) {
    try {
        $result = $do();
        echo "ok      $name\n";

        return $result;
    } catch (Throwable $e) {
        ++$failed;
        echo "FAILED  $name\n";
        do {
            echo '        ', get_class($e), ': ', substr(str_replace("\n", ' ', $e->getMessage()), 0, 400), "\n";
        } while ($e = $e->getPrevious());

        return null;
    }
};
$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

if ($connection->getDatabasePlatform()->getName() === 'sqlite') {
    $step('every table has the key its schema file declares', static function () use ($root, $fetch): void {
        $wrong = [];
        $checked = 0;
        $files = new RegexIterator(
            new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root . '/vendor', FilesystemIterator::SKIP_DOTS)),
            '~^(?!.*/tests?/).*/schema\.ya?ml$~i'
        );
        foreach ($files as $file) {
            $schema = Symfony\Component\Yaml\Yaml::parseFile((string)$file);
            foreach ($schema['tables'] ?? [] as $table => $definition) {
                $declared = array_keys($definition['id'] ?? []);
                $key = [];
                foreach ($fetch('PRAGMA table_info("' . $table . '")') as $column) {
                    if ((int)$column['pk'] > 0) {
                        $key[(int)$column['pk']] = $column['name'];
                    }
                }
                ksort($key);
                if ($key === [] || $declared === []) {
                    continue;
                }
                ++$checked;
                if (array_values($key) !== $declared) {
                    $wrong[$table] = sprintf('%s (%s), declared (%s)', $table, implode(', ', $key), implode(', ', $declared));
                }
            }
        }
        echo "        $checked tables compared\n";
        if ($wrong !== [] || $checked === 0) {
            throw new RuntimeException(implode('; ', $wrong) ?: 'no table compared');
        }
    });
}

$repository->sudo(static function ($repository) use ($step, $expect): void {
    $contents = $repository->getContentService();
    $types = $repository->getContentTypeService();
    $run = uniqid();

    $value = static function (string $fieldType, string $text): ?string {
        switch ($fieldType) {
            case 'ezstring':
            case 'eztext':
                return $text;
            case 'ezrichtext':
                return '<?xml version="1.0" encoding="UTF-8"?><section xmlns="http://docbook.org/ns/docbook" version="5.0-variant ezpublish-1.0"><para>' . $text . '</para></section>';
            case 'ezxmltext':
                return '<?xml version="1.0" encoding="utf-8"?><section><paragraph>' . $text . '</paragraph></section>';
        }

        return null;
    };

    $type = null;
    foreach (['article', 'ng_article', 'folder', 'ng_folder'] as $identifier) {
        try {
            $type = $types->loadContentTypeByIdentifier($identifier);
            break;
        } catch (Throwable $e) {
        }
    }
    $language = $type->mainLanguageCode;
    $title = null;
    foreach ($type->getFieldDefinitions() as $field) {
        if ($title === null && $field->fieldTypeIdentifier === 'ezstring') {
            $title = $field->identifier;
        }
    }
    echo "        content type {$type->identifier}, field $title, $language\n";

    $texts = [];
    $id = $step('article created', static function () use ($repository, $contents, $type, $language, $title, $value, $run, &$texts): int {
        $struct = $contents->newContentCreateStruct($type, $language);
        foreach ($type->getFieldDefinitions() as $field) {
            if ($field->isRequired && $value($field->fieldTypeIdentifier, 'x') !== null) {
                $struct->setField($field->identifier, $value($field->fieldTypeIdentifier, 'required text'));
            }
        }
        $struct->setField($title, "First text $run");
        $draft = $contents->createContent($struct, [$repository->getLocationService()->newLocationCreateStruct(2)]);
        $id = $contents->publishVersion($draft->versionInfo)->id;
        $texts[1] = "First text $run";

        return $id;
    });
    if ($id === null) {
        return;
    }

    $edit = static function (string $languageCode, string $field, string $text) use ($contents, $expect, $id): int {
        $draft = $contents->createContentDraft($contents->loadContentInfo($id));
        $struct = $contents->newContentUpdateStruct();
        $struct->initialLanguageCode = $languageCode;
        $struct->setField($field, $text);
        $draft = $contents->updateContent($draft->versionInfo, $struct);
        $contents->publishVersion($draft->versionInfo);
        $content = $contents->loadContent($id, [$languageCode]);
        $expect((string)$content->getFieldValue($field, $languageCode) === $text, 'the published text is another one');

        return $content->versionInfo->versionNo;
    };

    foreach (['Second', 'Third', 'Fourth'] as $number) {
        $step("article edited: $number text", static function () use ($edit, $language, $title, $number, $run, &$texts): void {
            $texts[$edit($language, $title, "$number text $run")] = "$number text $run";
        });
    }

    foreach ([1, 2] as $round) {
        $new = "note_{$round}_$run";
        $step("content type edited, round $round", static function () use ($types, $type, $language, $new, $expect): void {
            $draft = $types->createContentTypeDraft($types->loadContentType($type->id));
            $field = $types->newFieldDefinitionCreateStruct($new, 'ezstring');
            $field->names = [$language => 'Note'];
            $field->position = 900;
            $types->addFieldDefinition($draft, $field);
            $types->publishContentTypeDraft($types->loadContentTypeDraft($type->id));
            $expect($types->loadContentType($type->id)->getFieldDefinition($new) !== null, 'the new field is missing');
        });
        $step("article edited in the new field, round $round", static function () use ($edit, $language, $new): void {
            $edit($language, $new, 'A note');
        });
    }

    $translation = $language === 'ger-DE' ? 'fre-FR' : 'ger-DE';
    $step("translation $translation added and edited", static function () use ($repository, $contents, $edit, $translation, $language, $title, $id, $expect, $run): void {
        $languages = $repository->getContentLanguageService();
        $codes = [];
        foreach ($languages->loadLanguages() as $known) {
            $codes[] = $known->languageCode;
        }
        if (!in_array($translation, $codes, true)) {
            $struct = $languages->newLanguageCreateStruct();
            $struct->languageCode = $translation;
            $struct->name = 'Translation';
            $languages->createLanguage($struct);
        }
        $edit($translation, $title, "Erster Text $run");
        $edit($translation, $title, "Zweiter Text $run");
        $content = $contents->loadContent($id);
        $expect((string)$content->getFieldValue($title, $language) === "Fourth text $run", 'the main language has changed');
        $expect((string)$content->getFieldValue($title, $translation) === "Zweiter Text $run", 'the translation is missing');
    });

    $step('every earlier version is still there', static function () use ($contents, $id, $title, $language, $expect, &$texts): void {
        $expect(count($texts) === 4, 'only ' . count($texts) . ' of 4 versions were saved');
        foreach ($texts as $version => $text) {
            $expect((string)$contents->loadContent($id, null, $version)->getFieldValue($title, $language) === $text, "version $version has another text");
        }
    });
});

if ($connection->getDatabasePlatform()->getName() === 'sqlite') {
    $step('integrity check', static function () use ($fetch, $expect): void {
        $result = $fetch('PRAGMA integrity_check')[0]['integrity_check'];
        $expect($result === 'ok', (string)$result);
    });
}

echo $failed === 0 ? "PASS\n" : "FAIL: $failed steps\n";
exit($failed === 0 ? 0 : 1);
