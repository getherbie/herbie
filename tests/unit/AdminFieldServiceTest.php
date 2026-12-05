<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\FieldService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\FieldService
 */
final class AdminFieldServiceTest extends Unit
{
    private FieldService $service;

    protected function _before(): void
    {
        $this->service = new FieldService(
            [
                'title' => ['label' => 'Title', 'type' => 'text', 'group' => 'General'],
                'hidden' => ['type' => 'checkbox', 'group' => 'General'],
                'layout' => ['type' => 'pagelayout', 'group' => 'Layout'],
                'type' => ['type' => 'pagetype', 'group' => 'Layout'],
                'content_type' => ['type' => 'contenttype', 'group' => 'Layout'],
                'format' => ['type' => 'pageformat', 'group' => 'Layout'],
                'image' => ['type' => 'mediaimage', 'group' => 'Media'],
                'tags' => ['type' => 'multitext', 'group' => 'Tags'],
            ],
            [
                'default.twig' => ['segments' => ['' => 'Content']],
                'home.twig' => ['segments' => ['' => 'Content', 'boxes' => 'Boxes']],
            ],
            [
                'menu' => ['config' => [
                    'route' => ['type' => 'text'],
                    'label' => ['type' => 'text'],
                    'published' => ['type' => 'date'],
                    'choice' => ['type' => 'dropdownlist', 'items' => ['a' => 'A', 'b' => 'B']],
                    'flags' => ['type' => 'checkboxlist', 'items' => ['x' => 'X', 'y' => 'Y']],
                    'single' => ['type' => 'radiolist', 'items' => ['a' => 'A', 'b' => 'B']],
                    'params' => [
                        'type' => 'matrix',
                        'config' => ['name' => ['type' => 'text'], 'value' => ['type' => 'text']],
                    ],
                    'extra' => ['type' => 'yaml'],
                    'id' => ['type' => 'label'],
                ]],
            ],
            true,
            [
                'page' => ['label' => 'Page'],
                'recipe' => ['label' => 'Recipe'],
            ],
            [
                'text/html' => ['label' => 'HTML'],
                'application/json' => ['label' => 'JSON'],
            ],
        );
    }

    /**
     * @covers ::dataFields
     */
    public function testDataFieldsUsesFileNameWithoutExtension(): void
    {
        $fields = $this->service->dataFields('menu.yml');

        $this->assertSame('text', $fields['route']['type']);
        $this->assertSame([], $this->service->dataFields('unknown.yml'));
    }

    /**
     * @covers ::segmentLabels
     */
    public function testSegmentLabels(): void
    {
        $this->assertSame(['default' => 'Content'], $this->service->segmentLabels('default.twig'));
        $this->assertSame(['default' => 'Content'], $this->service->segmentLabels('default'));
        $this->assertSame(
            ['default' => 'Content', 'boxes' => 'Boxes'],
            $this->service->segmentLabels('home.twig'),
        );
        $this->assertSame(
            ['default' => 'Content', 'boxes' => 'Boxes'],
            $this->service->segmentLabels('home'),
        );
        $this->assertSame(['default' => 'Content'], $this->service->segmentLabels('unknown.twig'));
        $this->assertSame(['default' => 'Content'], $this->service->segmentLabels('unknown'));
        $this->assertSame(['default' => 'Content'], $this->service->segmentLabels(''));
    }

    /**
     * @covers ::withItems
     */
    public function testWithItemsResolvesSpecialTypes(): void
    {
        $fields = $this->service->withItems($this->service->fields(), ['hero.png']);

        $this->assertSame(
            ['' => '[Default]', 'default' => 'default', 'home' => 'home'],
            $fields['layout']['resolvedItems'],
        );
        $this->assertArrayHasKey('markdown', $fields['format']['resolvedItems']);
        $this->assertArrayHasKey('rst', $fields['format']['resolvedItems']);
        $this->assertSame(['', 'hero.png'], array_values($fields['image']['resolvedItems']));
    }

    /**
     * @covers ::withItems
     * @covers ::values
     */
    public function testPageTypeUsesConfiguredOptions(): void
    {
        $fields = $this->service->withItems($this->service->fields());

        $this->assertSame(
            ['' => '[Default]', 'page' => 'Page', 'recipe' => 'Recipe'],
            $fields['type']['resolvedItems'],
        );
        $this->assertSame('recipe', $this->service->values($fields, ['type' => 'recipe'])['type']);
    }

    /**
     * @covers ::withItems
     * @covers ::values
     */
    public function testContentTypeUsesConfiguredOptions(): void
    {
        $fields = $this->service->withItems($this->service->fields());

        $this->assertSame(
            ['' => '[Default]', 'text/html' => 'HTML', 'application/json' => 'JSON'],
            $fields['content_type']['resolvedItems'],
        );
        $this->assertSame(
            'application/json',
            $this->service->values($fields, ['content_type' => 'application/json'])['content_type'],
        );
    }

    /**
     * @covers ::values
     */
    public function testValuesRejectUnknownContentType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value for field "content_type".');
        $this->service->values($this->service->withItems($this->service->fields()), [
            'content_type' => 'application/xml',
        ]);
    }

    /**
     * @covers ::values
     */
    public function testValuesRejectUnknownPageType(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value for field "type".');
        $this->service->values($this->service->withItems($this->service->fields()), ['type' => 'unknown']);
    }

    /**
     * @covers ::emptyValues
     */
    public function testEmptyValues(): void
    {
        $values = $this->service->emptyValues($this->service->fields());

        $this->assertSame('', $values['title']);
        $this->assertFalse($values['hidden']);
        $this->assertSame([], $values['tags']);
    }

    /**
     * @covers ::values
     */
    public function testValuesAreConvertedByType(): void
    {
        $fields = $this->service->dataFields('menu.yml');
        $values = $this->service->values($fields, [
            'route' => 'doc',
            'label' => 'Documentation',
            'choice' => 'b',
            'flags' => ['x', 'invalid', 'x'],
            'single' => 'a',
            'params' => [
                ['name' => 'one', 'value' => '1'],
                ['name' => '', 'value' => ''],
            ],
            'extra' => '{count: 3}',
            'id' => '{"id":7}',
        ]);

        $this->assertSame('doc', $values['route']);
        $this->assertSame('b', $values['choice']);
        $this->assertSame(['x'], $values['flags']);
        $this->assertSame('a', $values['single']);
        $this->assertSame([['name' => 'one', 'value' => '1']], $values['params']);
        $this->assertSame(['count' => 3], $values['extra']);
        $this->assertSame(['id' => 7], $values['id']);
        $this->assertFalse($this->service->values($fields, [])['flags'] === false);
    }

    /**
     * @covers ::displayValues
     */
    public function testDisplayValuesConvertsYamlTimestampsToDates(): void
    {
        $values = $this->service->displayValues($this->service->dataFields('menu.yml'), [
            'published' => 1705276800,
            'route' => 'doc',
        ]);

        $this->assertSame('2024-01-15', $values['published']);
        $this->assertSame('doc', $values['route']);
    }

    /**
     * @covers ::values
     */
    public function testDateValuesAreNormalized(): void
    {
        $fields = $this->service->dataFields('menu.yml');

        $this->assertSame('2026-11-30', $this->service->values($fields, ['published' => '2026-11-30'])['published']);
        $this->assertSame('', $this->service->values($fields, ['published' => ''])['published']);
    }

    /**
     * @covers ::values
     */
    public function testInvalidDateIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value for field "published".');
        $this->service->values($this->service->dataFields('menu.yml'), ['published' => '30.11.2026']);
    }

    /**
     * @covers ::values
     */
    public function testCheckboxAndMultitextDefaults(): void
    {
        $values = $this->service->values($this->service->fields(), [
            'hidden' => '1',
            'tags' => ['one', '', 'two'],
        ]);

        $this->assertTrue($values['hidden']);
        $this->assertSame(['one', 'two'], $values['tags']);
        $this->assertFalse($this->service->values($this->service->fields(), [])['hidden']);
        $this->assertSame([], $this->service->values($this->service->fields(), [])['tags']);
    }

    /**
     * @covers ::values
     */
    public function testInvalidSelectionIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->values($this->service->dataFields('menu.yml'), ['choice' => 'invalid']);
    }

    /**
     * @covers ::values
     */
    public function testInvalidYamlIsRejected(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->values($this->service->dataFields('menu.yml'), ['extra' => "[unclosed\n"]);
    }

    /**
     * @covers ::values
     * @covers ::displayValues
     */
    public function testPublishingFieldsAcceptTimestampsAndStatus(): void
    {
        $service = new FieldService([
            'status' => ['type' => 'dropdownlist', 'items' => ['published' => 'Published', 'draft' => 'Draft']],
            'publish_at' => ['type' => 'datetime'],
            'unpublish_at' => ['type' => 'datetime'],
        ], [], [], false);

        $values = $service->values($service->fields(), [
            'status' => 'draft',
            'publish_at' => '2026-12-05T09:30',
            'unpublish_at' => '2026-12-31T18:00:00',
        ]);

        $this->assertSame('draft', $values['status']);
        $this->assertSame('2026-12-05T09:30', $values['publish_at']);
        $this->assertSame('2026-12-31T18:00', $values['unpublish_at']);
        $this->assertSame(
            '2026-12-05T09:30',
            $service->displayValues($service->fields(), [
                'publish_at' => '2026-12-05T09:30:00+01:00',
            ])['publish_at'],
        );
    }

    /**
     * @covers ::values
     */
    public function testInvalidPublishingStatusIsRejected(): void
    {
        $service = new FieldService([
            'status' => ['type' => 'dropdownlist', 'items' => ['published' => 'Published', 'draft' => 'Draft']],
        ], [], [], false);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value for field "status".');
        $service->values($service->fields(), ['status' => 'archived']);
    }

    /**
     * @covers ::values
     */
    public function testInvalidPublishingTimestampIsRejected(): void
    {
        $service = new FieldService([
            'publish_at' => ['type' => 'datetime'],
        ], [], [], false);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid value for field "publish_at".');
        $service->values($service->fields(), ['publish_at' => '2026-12-05T25:00']);
    }

    /**
     * @covers ::pageField
     */
    public function testPageFieldBuildsGenericPageField(): void
    {
        [$key, $field] = $this->service->pageField([
            'key' => 'image',
            'label' => 'Image',
            'type' => 'mediaimage',
            'group' => 'Media',
            'hint' => 'Choose an image',
        ]);

        $this->assertSame('image', $key);
        $this->assertSame([
            'label' => 'Image',
            'type' => 'mediaimage',
            'group' => 'Media',
            'hint' => 'Choose an image',
        ], $field);
    }

    /**
     * @covers ::pageField
     */
    public function testPageFieldDefaultsLabelToKey(): void
    {
        [, $field] = $this->service->pageField(['key' => 'teaser_image', 'type' => 'text']);
        $this->assertSame(['label' => 'teaser_image', 'type' => 'text'], $field);
    }

    /**
     * @covers ::pageField
     */
    public function testPageFieldRejectsDataOnlyTypes(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->pageField(['key' => 'params', 'type' => 'matrix']);
    }

    /**
     * @covers ::pageField
     */
    public function testPageFieldRejectsUnknownGroup(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->pageField(['key' => 'image', 'type' => 'mediaimage', 'group' => 'Unknown']);
    }
}
