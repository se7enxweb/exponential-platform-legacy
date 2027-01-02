<?php

/**
 * Edits an article several times, a content type twice, and adds a translation, in the installed project of the
 * current directory. On SQLite, first compares the key of every table with the schema files of the packages.
 *
 * Also checks that new rows never get the id of another object, after deleting the newest and with several processes.
 *
 *   cd <project>; php <path>/edit_content.php
 *   cd <project>; php <path>/edit_content.php create <process> <number> <start time>
 *   cd <project>; php <path>/edit_content.php existing <run>
 *
 * "existing" edits what Exponential has created in the same database with legacy_editing.php --run=<run>.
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
// ids that belong to more than one object: an id that was given twice
$sharedIds = static function () use ($fetch): array {
    return array_merge(
        $fetch('SELECT id FROM ibexa_content_field GROUP BY id HAVING COUNT(DISTINCT contentobject_id) > 1'),
        $fetch('SELECT id FROM ibexa_content_type_field_definition GROUP BY id HAVING COUNT(DISTINCT content_type_id) > 1'),
        $fetch('SELECT id FROM ibexa_content_field WHERE id IS NULL')
    );
};
$ids = static function (string $table) use ($fetch): array {
    return array_map('intval', array_column($fetch("SELECT DISTINCT id FROM $table"), 'id'));
};

if (($argv[1] ?? '') === 'create') {
    // one of several processes: new articles and content types at the same time as the others
    [, , $process, $number, $start] = $argv;
    if ((float)$start > microtime(true)) {
        time_sleep_until((float)$start);
    }
    for ($i = 1; $i <= (int)$number; ++$i) {
        for ($try = 1; ; ++$try) {
            try {
                $repository->sudo(static function ($repository) use ($process, $i): void {
                    $types = $repository->getContentTypeService();
                    $repository->beginTransaction();
                    try {
                        $struct = $types->newContentTypeCreateStruct("parallel_{$process}_$i");
                        $struct->mainLanguageCode = 'eng-GB';
                        $struct->names = ['eng-GB' => 'Parallel'];
                        $field = $types->newFieldDefinitionCreateStruct('title', 'ibexa_string');
                        $field->names = ['eng-GB' => 'Title'];
                        $struct->addFieldDefinition($field);
                        $types->publishContentTypeDraft($types->createContentType($struct, [$types->loadContentTypeGroup(1)]));

                        $contents = $repository->getContentService();
                        $struct = $contents->newContentCreateStruct($types->loadContentTypeByIdentifier("parallel_{$process}_$i"), 'eng-GB');
                        $struct->remoteId = "parallel_{$process}_$i";
                        $struct->setField('title', "Text of {$process}_$i");
                        $contents->publishVersion($contents->createContent($struct, [$repository->getLocationService()->newLocationCreateStruct(2)])->versionInfo);
                        $repository->commit();
                    } catch (Throwable $e) {
                        $repository->rollback();
                        throw $e;
                    }
                });
                break;
            } catch (Throwable $e) {
                // drivers without a queue for writers give up at once; that is not what is tested here
                $messages = '';
                for ($reason = $e; $reason !== null; $reason = $reason->getPrevious()) {
                    $messages .= $reason->getMessage() . "\n";
                }
                if ($try === 500 || stripos($messages, 'locked') === false) {
                    throw $e;
                }
                usleep(random_int(1000, 50000));
            }
        }
    }
    echo "process $process created $number\n";
    exit(0);
}

$expect = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};

if (($argv[1] ?? '') === 'existing') {
    $run = $argv[2];
    $repository->sudo(static function ($repository) use ($step, $expect, $fetch, $run): void {
        $contents = $repository->getContentService();
        $types = $repository->getContentTypeService();
        $found = 0;
        foreach (["legacy_$run" => 'title', 'folder' => 'name', 'ng_folder' => 'title', 'ng_article' => 'title'] as $identifier => $field) {
            try {
                $id = $contents->loadContentInfoByRemoteId("legacy-$run-$identifier")->id;
            } catch (Throwable $e) {
                continue;
            }
            ++$found;
            $step("$identifier of Exponential: read", static function () use ($contents, $expect, $id, $field, $run): void {
                $content = $contents->loadContent($id);
                $main = $content->contentInfo->mainLanguageCode;
                $expect((string)$content->getFieldValue($field, $main) === "Second text $run", 'another text: ' . $content->getFieldValue($field, $main));
                $expect((string)$content->getFieldValue($field, 'ger-DE') === "Deutscher Text $run", 'another translation: ' . $content->getFieldValue($field, 'ger-DE'));
            });
            foreach (['Third', 'Fourth'] as $number) {
                $step("$identifier of Exponential: $number text in both languages", static function () use ($contents, $expect, $id, $field, $number): void {
                    $languages = [$contents->loadContentInfo($id)->mainLanguageCode, 'ger-DE'];
                    foreach ($languages as $language) {
                        $draft = $contents->createContentDraft($contents->loadContentInfo($id));
                        $struct = $contents->newContentUpdateStruct();
                        $struct->initialLanguageCode = $language;
                        $struct->setField($field, "$number $language");
                        $contents->publishVersion($contents->updateContent($draft->versionInfo, $struct)->versionInfo);
                    }
                    $content = $contents->loadContent($id);
                    foreach ($languages as $language) {
                        $expect((string)$content->getFieldValue($field, $language) === "$number $language", "$language: another text");
                    }
                });
            }
        }
        $step('content of Exponential found', static function () use ($expect, $found): void {
            $expect($found >= 2, "$found objects");
        });
        $step('content types of Exponential: stored again, copied and removed', static function () use ($types, $expect, $fetch, $run): void {
            $type = $types->loadContentTypeByIdentifier("legacy_$run");
            $copy = $types->loadContentTypeByIdentifier("legacy_copy_$run");
            $ids = [];
            foreach ([$type, $copy] as $one) {
                $expect($one->status === 0, "{$one->identifier}: status {$one->status}");
                $fields = [];
                foreach ($one->getFieldDefinitions() as $field) {
                    $fields[] = $field->identifier . ($field->isThumbnail ? '*' : '');
                    $ids[] = $field->id;
                }
                $expect($fields === ['title*', 'note'], "{$one->identifier}: " . implode(', ', $fields));
            }
            $expect(count(array_unique($ids)) === 4, 'fields of both: ' . implode(', ', $ids));
            $left = $fetch("SELECT id, identifier FROM ibexa_content_type WHERE identifier = 'legacy_removed_$run'");
            $expect($left === [], 'removed, but there: ' . json_encode($left));
            $lost = $fetch('SELECT DISTINCT content_type_id FROM ibexa_content_type_field_definition WHERE content_type_id NOT IN (SELECT id FROM ibexa_content_type)');
            $expect($lost === [], 'fields without a type: ' . json_encode($lost));
        });
        $step('content type of Exponential: a new field, and its content edited', static function () use ($types, $contents, $expect, $run): void {
            $type = $types->loadContentTypeByIdentifier("legacy_$run");
            $draft = $types->createContentTypeDraft($type);
            $field = $types->newFieldDefinitionCreateStruct('platform', 'ibexa_string');
            $field->names = [$type->mainLanguageCode => 'Platform'];
            $field->position = 900;
            $types->addFieldDefinition($draft, $field);
            $types->publishContentTypeDraft($types->loadContentTypeDraft($type->id));
            $type = $types->loadContentType($type->id);
            $expect(count($type->getFieldDefinitions()) === 3, count($type->getFieldDefinitions()) . ' fields, 3 expected');

            $id = $contents->loadContentInfoByRemoteId("legacy-$run-legacy_$run")->id;
            $draft = $contents->createContentDraft($contents->loadContentInfo($id));
            $struct = $contents->newContentUpdateStruct();
            $struct->initialLanguageCode = $type->mainLanguageCode;
            $struct->setField('platform', 'A note');
            $contents->publishVersion($contents->updateContent($draft->versionInfo, $struct)->versionInfo);
            $expect((string)$contents->loadContent($id)->getFieldValue('platform', $type->mainLanguageCode) === 'A note', 'the new field is empty');
        });
    });
    echo $failed === 0 ? "PASS\n" : "FAIL: $failed steps\n";
    exit($failed === 0 ? 0 : 1);
}

if (stripos(get_class($connection->getDatabasePlatform()), 'sqlite') !== false) {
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

$repository->sudo(static function ($repository) use ($step, $expect, $ids): void {
    $contents = $repository->getContentService();
    $types = $repository->getContentTypeService();
    $run = uniqid();

    $value = static function (string $fieldType, string $text): ?string {
        switch ($fieldType) {
            case 'ibexa_string':
            case 'ibexa_text':
                return $text;
            case 'ibexa_richtext':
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
        if ($title === null && $field->fieldTypeIdentifier === 'ibexa_string') {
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

    $edit = static function (string $languageCode, string $field, string $text, array $others = []) use ($contents, $expect, $id): int {
        $draft = $contents->createContentDraft($contents->loadContentInfo($id));
        $struct = $contents->newContentUpdateStruct();
        $struct->initialLanguageCode = $languageCode;
        foreach ($others as $other => $otherText) {
            $struct->setField($other, $otherText);
        }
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
            $field = $types->newFieldDefinitionCreateStruct($new, 'ibexa_string');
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

    // before the translation: the platform keeps the five newest archived versions only
    $step('every earlier version is still there', static function () use ($contents, $id, $title, $language, $expect, &$texts): void {
        $expect(count($texts) === 4, 'only ' . count($texts) . ' of 4 versions were saved');
        foreach ($texts as $version => $text) {
            $expect((string)$contents->loadContent($id, null, $version)->getFieldValue($title, $language) === $text, "version $version has another text");
        }
    });

    $translation = $language === 'ger-DE' ? 'fre-FR' : 'ger-DE';
    $step("translation $translation added and edited", static function () use ($repository, $contents, $edit, $translation, $language, $title, $id, $expect, $run, $type, $value): void {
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
        // a new translation needs its own text in every required field
        $required = [];
        foreach ($type->getFieldDefinitions() as $field) {
            if ($field->isRequired && $field->isTranslatable && $value($field->fieldTypeIdentifier, 'x') !== null) {
                $required[$field->identifier] = $value($field->fieldTypeIdentifier, 'Pflichttext');
            }
        }
        $edit($translation, $title, "Erster Text $run", $required);
        $edit($translation, $title, "Zweiter Text $run");
        $content = $contents->loadContent($id);
        $expect((string)$content->getFieldValue($title, $language) === "Fourth text $run", 'the main language has changed');
        $expect((string)$content->getFieldValue($title, $translation) === "Zweiter Text $run", 'the translation is missing');
    });

    $step('new content type, new fields and new content get ids of their own', static function () use ($repository, $types, $contents, $language, $run, $ids, $expect): void {
        $tables = ['ibexa_content_type' => 1, 'ibexa_content_type_field_definition' => 2, 'ibexa_content_field' => 2];
        $create = static function (string $name) use ($repository, $types, $contents, $language): int {
            $struct = $types->newContentTypeCreateStruct($name);
            $struct->mainLanguageCode = $language;
            $struct->names = [$language => $name];
            foreach (['title', 'note'] as $position => $identifier) {
                $field = $types->newFieldDefinitionCreateStruct($identifier, 'ibexa_string');
                $field->names = [$language => $identifier];
                $field->position = $position + 1;
                $struct->addFieldDefinition($field);
            }
            $types->publishContentTypeDraft($types->createContentType($struct, [$types->loadContentTypeGroup(1)]));
            $struct = $contents->newContentCreateStruct($types->loadContentTypeByIdentifier($name), $language);
            $struct->setField('title', "Title of $name");
            $struct->setField('note', "Note of $name");
            $draft = $contents->createContent($struct, [$repository->getLocationService()->newLocationCreateStruct(2)]);

            return $contents->publishVersion($draft->versionInfo)->id;
        };
        $check = static function (string $name) use ($create, $tables, $ids, $expect, $contents): int {
            $before = [];
            foreach ($tables as $table => $number) {
                $before[$table] = $ids($table);
            }
            $id = $create($name);
            foreach ($tables as $table => $number) {
                $new = count(array_diff($ids($table), $before[$table]));
                $expect($new === $number, "$new new ids in $table, $number expected");
            }
            $content = $contents->loadContent($id);
            $expect((string)$content->getFieldValue('title') === "Title of $name", "$name has another title");
            $expect((string)$content->getFieldValue('note') === "Note of $name", "$name has another note");

            return $id;
        };

        $first = $check("own_ids_{$run}_1");
        // the newest rows have the highest ids: delete them, then create again
        $contents->deleteContent($contents->loadContentInfo($first));
        $types->deleteContentType($types->loadContentTypeByIdentifier("own_ids_{$run}_1"));
        $check("own_ids_{$run}_2");
    });
});

if (stripos(get_class($connection->getDatabasePlatform()), 'sqlite') !== false) {
    $step('no id belongs to two objects', static function () use ($sharedIds, $expect): void {
        $shared = $sharedIds();
        $expect($shared === [], count($shared) . ' ids given twice');
    });
    $step('integrity check', static function () use ($fetch, $expect): void {
        $result = $fetch('PRAGMA integrity_check')[0]['integrity_check'];
        $expect($result === 'ok', (string)$result);
    });
}

echo $failed === 0 ? "PASS\n" : "FAIL: $failed steps\n";
exit($failed === 0 ? 0 : 1);
