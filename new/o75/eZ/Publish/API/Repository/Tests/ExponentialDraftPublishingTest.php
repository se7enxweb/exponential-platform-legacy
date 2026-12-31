<?php

/**
 * @copyright Copyright (C) eZ Systems AS. All rights reserved.
 * @license For full copyright and license information view LICENSE file distributed with this source code.
 */
declare(strict_types=1);

namespace eZ\Publish\API\Repository\Tests;

use eZ\Publish\API\Repository\Values\Content\Content;
use eZ\Publish\API\Repository\Values\Content\VersionInfo;
use eZ\Publish\API\Repository\Values\ContentType\ContentType;
use eZ\Publish\API\Repository\Values\ContentType\FieldDefinition;
use eZ\Publish\Core\Persistence\Legacy\Content\Location\Gateway as LocationGateway;

/**
 * Publishes drafts as Exponential leaves them: with one language and with an assignment of its own.
 *
 * @covers \eZ\Publish\Core\Repository\ContentService
 *
 * @group integration
 */
final class ExponentialDraftPublishingTest extends BaseContentServiceTest
{
    private const LANGUAGE = 'eng-GB';

    /**
     * What Exponential writes into the column from_node_id of the assignments of its drafts.
     */
    private const MADE_IN_EXPONENTIAL = -1;

    public function testLanguagesOfThePublishedVersionAreKept(): void
    {
        $published = $this->createMultipleLanguageContentVersion2();
        $draft = $this->createDraftWithoutLanguage($published);
        $this->addAssignment($draft->getVersionInfo(), self::MADE_IN_EXPONENTIAL);

        $content = $this->publish($draft);

        self::assertEqualsCanonicalizing(['eng-US', self::LANGUAGE], $content->getVersionInfo()->languageCodes);
        self::assertEquals(
            $published->getFieldValue('name', self::LANGUAGE),
            $content->getFieldValue('name', self::LANGUAGE)
        );
        self::assertSame(
            $published->getVersionInfo()->getName(self::LANGUAGE),
            $content->getVersionInfo()->getName(self::LANGUAGE)
        );
        self::assertSame('Changed in the draft', (string)$content->getFieldValue('name', 'eng-US'));
    }

    public function testLanguageRemovedFromAnotherDraftStaysRemoved(): void
    {
        $published = $this->createMultipleLanguageContentVersion2();
        $this->addAssignment(
            $published->getVersionInfo(),
            self::MADE_IN_EXPONENTIAL
        );
        $draft = $this->createDraftWithoutLanguage($published);
        $this->addAssignment($draft->getVersionInfo(), 0);

        $content = $this->publish($draft);

        self::assertSame(['eng-US'], $content->getVersionInfo()->languageCodes);
    }

    /**
     * The folder has a field that is not translatable: "show_children".
     *
     * @dataProvider providePublishedLanguages
     *
     * @param string[] $languages
     */
    public function testDraftForATranslationOfAFolder(array $languages): void
    {
        $contentTypeService = $this->getRepository()->getContentTypeService();
        $folder = $contentTypeService->loadContentTypeByIdentifier('folder');
        self::assertFalse($this->getFieldDefinition($folder, 'show_children')->isTranslatable);
        $published = $this->createTranslatedContent($folder, 'name', ['show_children' => true]);
        $draft = $this->createDraftOfOneTranslation($published, 'show_children', ['data_int' => 0]);

        $content = $this->publish($draft, $languages);

        self::assertEqualsCanonicalizing(['eng-US', 'eng-GB'], $content->getVersionInfo()->languageCodes);
        self::assertSame('Main', (string)$content->getFieldValue('name', 'eng-US'));
        self::assertSame('Changed in the draft', (string)$content->getFieldValue('name', 'eng-GB'));
        self::assertSame('1', (string)$content->getFieldValue('show_children', 'eng-US'));
        self::assertSame('1', (string)$content->getFieldValue('show_children', 'eng-GB'));
    }

    /**
     * @return array<string, array{string[]}>
     */
    public function providePublishedLanguages(): array
    {
        return [
            'all' => [[]],
            'the one of the draft' => [['eng-GB']],
            'both by name' => [['eng-US', 'eng-GB']],
        ];
    }

    /**
     * The field became required after the content was published.
     *
     * @dataProvider provideRequiredValues
     */
    public function testRequiredFieldThatIsEmptyInThePublishedVersion(string $default, string $expected): void
    {
        $contentTypeService = $this->getRepository()->getContentTypeService();
        $published = $this->createTranslatedContent($this->createContentTypeWithCode(), 'title', []);
        $draft = $this->createDraftOfOneTranslation($published, 'code', ['data_text' => 'Of the draft']);

        $contentType = $contentTypeService->loadContentTypeByIdentifier('with_code');
        $contentTypeDraft = $contentTypeService->createContentTypeDraft($contentType);
        $update = $contentTypeService->newFieldDefinitionUpdateStruct();
        $update->isRequired = true;
        $update->defaultValue = $default;
        $contentTypeService->updateFieldDefinition(
            $contentTypeDraft,
            $this->getFieldDefinition($contentType, 'code'),
            $update
        );
        $contentTypeService->publishContentTypeDraft($contentTypeDraft);

        $content = $this->publish($draft);

        self::assertSame($expected, (string)$content->getFieldValue('code', 'eng-US'));
        self::assertSame($expected, (string)$content->getFieldValue('code', 'eng-GB'));
        self::assertSame('Changed in the draft', (string)$content->getFieldValue('title', 'eng-GB'));
    }

    /**
     * @return array<string, array{string, string}>
     */
    public function provideRequiredValues(): array
    {
        return [
            'default value of the content type' => ['Default', 'Default'],
            'no default value' => ['', 'Of the draft'],
        ];
    }

    private function createContentTypeWithCode(): ContentType
    {
        $contentTypeService = $this->getRepository()->getContentTypeService();
        $create = $contentTypeService->newContentTypeCreateStruct('with_code');
        $create->mainLanguageCode = 'eng-US';
        $create->names = ['eng-US' => 'With a code'];
        $create->nameSchema = '<title>';
        foreach (['title' => true, 'code' => false] as $identifier => $isTranslatable) {
            $field = $contentTypeService->newFieldDefinitionCreateStruct($identifier, 'ezstring');
            $field->names = ['eng-US' => $identifier];
            $field->fieldGroup = 'content';
            $field->position = $isTranslatable ? 1 : 2;
            $field->isTranslatable = $isTranslatable;
            $create->addFieldDefinition($field);
        }
        $contentTypeService->publishContentTypeDraft($contentTypeService->createContentType(
            $create,
            [$contentTypeService->loadContentTypeGroupByIdentifier('Content')]
        ));

        return $contentTypeService->loadContentTypeByIdentifier('with_code');
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function createTranslatedContent(ContentType $contentType, string $nameField, array $fields): Content
    {
        $repository = $this->getRepository();
        $contentService = $repository->getContentService();
        $create = $contentService->newContentCreateStruct($contentType, 'eng-US');
        $create->setField($nameField, 'Main', 'eng-US');
        $create->setField($nameField, 'Translation', 'eng-GB');
        foreach ($fields as $identifier => $value) {
            $create->setField($identifier, $value);
        }
        $draft = $contentService->createContent($create, [$repository->getLocationService()->newLocationCreateStruct(2)]);

        return $contentService->publishVersion($draft->getVersionInfo());
    }

    /**
     * Leaves only the fields of the translation in the draft, as Exponential does.
     *
     * @param array<string, int|string> $values the columns of the field that is not translatable
     */
    private function createDraftOfOneTranslation(Content $published, string $identifier, array $values): Content
    {
        $repository = $this->getRepository();
        $contentService = $repository->getContentService();
        $draft = $contentService->createContentDraft($published->getVersionInfo()->getContentInfo());
        $update = $contentService->newContentUpdateStruct();
        $update->initialLanguageCode = 'eng-GB';
        $nameField = $identifier === 'code' ? 'title' : 'name';
        $update->setField($nameField, 'Changed in the draft', 'eng-GB');
        $draft = $contentService->updateContent($draft->getVersionInfo(), $update);

        $versionInfo = $draft->getVersionInfo();
        $id = $versionInfo->getContentInfo()->id;
        $language = $repository->getContentLanguageService()->loadLanguage('eng-GB');
        $connection = $this->getRawDatabaseConnection();
        $connection->delete(
            'ezcontentobject_attribute',
            ['contentobject_id' => $id, 'version' => $versionInfo->versionNo, 'language_code' => 'eng-US']
        );
        $connection->update(
            'ezcontentobject_attribute',
            $values,
            [
                'contentobject_id' => $id,
                'version' => $versionInfo->versionNo,
                'contentclassattribute_id' => $this->getFieldDefinition($draft->getContentType(), $identifier)->id,
            ]
        );
        $connection->delete(
            'ezcontentobject_name',
            ['contentobject_id' => $id, 'content_version' => $versionInfo->versionNo, 'content_translation' => 'eng-US']
        );
        $connection->update(
            'ezcontentobject_version',
            ['language_mask' => $language->id, 'initial_language_id' => $language->id],
            ['contentobject_id' => $id, 'version' => $versionInfo->versionNo]
        );
        $this->addAssignment($versionInfo, self::MADE_IN_EXPONENTIAL);

        // The rows were changed past the cache: changing the content item empties it
        $metadata = $contentService->newContentMetadataUpdateStruct();
        $metadata->remoteId = md5('draft of one translation');
        $contentService->updateContentMetadata($versionInfo->getContentInfo(), $metadata);

        return $contentService->loadContent($id, null, $versionInfo->versionNo);
    }

    private function getFieldDefinition(ContentType $contentType, string $identifier): FieldDefinition
    {
        $fieldDefinition = $contentType->getFieldDefinition($identifier);
        self::assertNotNull($fieldDefinition);

        return $fieldDefinition;
    }

    private function createDraftWithoutLanguage(Content $published): Content
    {
        $contentService = $this->getRepository()->getContentService();
        $draft = $contentService->createContentDraft($published->getVersionInfo()->getContentInfo());
        $draft = $contentService->deleteTranslationFromDraft($draft->getVersionInfo(), self::LANGUAGE);

        $contentUpdate = $contentService->newContentUpdateStruct();
        $contentUpdate->setField('name', 'Changed in the draft', 'eng-US');

        return $contentService->updateContent($draft->getVersionInfo(), $contentUpdate);
    }

    private function addAssignment(
        VersionInfo $versionInfo,
        int $fromNodeId
    ): void {
        $this->getRawDatabaseConnection()->insert(
            'eznode_assignment',
            [
                'contentobject_id' => $versionInfo->contentInfo->id,
                'contentobject_version' => $versionInfo->versionNo,
                'from_node_id' => $fromNodeId,
                'op_code' => LocationGateway::NODE_ASSIGNMENT_OP_CODE_NOP,
                'parent_node' => 2,
            ]
        );
    }

    /**
     * @param string[] $languages
     */
    private function publish(Content $draft, array $languages = []): Content
    {
        $contentService = $this->getRepository()->getContentService();
        $contentService->publishVersion($draft->getVersionInfo(), $languages);

        return $contentService->loadContent($draft->getVersionInfo()->getContentInfo()->id);
    }
}
