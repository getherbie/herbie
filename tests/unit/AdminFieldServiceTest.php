<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\fields\FieldService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\fields\FieldService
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

    /**
     * @covers ::__construct
     * @covers ::showRawData
     */
    public function testShowRawDataDefaultsToFalse(): void
    {
        $this->assertFalse((new FieldService([], [], []))->showRawData());
        $this->assertTrue($this->service->showRawData());
    }

    /**
     * @covers ::pageField
     */
    public function testPageFieldTrimsValuesAndRejectsAnchoredInvalidKeys(): void
    {
        [$key, $field] = $this->service->pageField([
            'key' => ' teaser_image ',
            'label' => '  ',
            'group' => ' Media ',
            'placeholder' => '   ',
            'hint' => ' Choose ',
        ]);

        $this->assertSame('teaser_image', $key);
        $this->assertSame([
            'label' => 'teaser_image',
            'type' => 'text',
            'group' => 'Media',
            'hint' => 'Choose',
        ], $field);

        foreach (['1title', 'title!', 'Bad-Key', 'title-x'] as $invalidKey) {
            try {
                $this->service->pageField(['key' => $invalidKey, 'type' => 'text']);
                $this->fail('Invalid field key was accepted: ' . $invalidKey);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid field key.', $e->getMessage());
            }
        }
    }

    /**
     * @covers ::segmentLabels
     */
    public function testSegmentLabelsExactKeyWinsAndFallbackSkipsInvalidDefinitions(): void
    {
        $service = new FieldService([], [
            'default' => ['segments' => ['wrong' => 'Wrong']],
            'default.twig' => ['segments' => ['right' => 'Right']],
            'home.twig' => ['other' => 1, 'segments' => ['boxes' => 'Boxes']],
            'broken.twig' => 'oops',
        ], []);

        $this->assertSame(['right' => 'Right'], $service->segmentLabels('default.twig'));
        $this->assertSame(['boxes' => 'Boxes'], $service->segmentLabels('home'));
        $this->assertSame(['default' => 'Content'], $service->segmentLabels('broken.twig'));
    }

    /**
     * @covers ::segmentLabels
     */
    public function testSegmentLabelsCastScalarLabelsAndFallBackForNonScalarOnes(): void
    {
        $service = new FieldService([], [
            'x.twig' => ['segments' => [0 => 'Zero', '' => 42, 'boxes' => 123, 'nested' => ['a']]],
        ], []);

        $this->assertSame(
            [0 => 'Zero', 'default' => '42', 'boxes' => '123', 'nested' => 'nested'],
            $service->segmentLabels('x.twig'),
        );
    }

    /**
     * @covers ::emptyValues
     */
    public function testEmptyValuesCoverCheckboxListAndMatrix(): void
    {
        $values = $this->service->emptyValues($this->service->dataFields('menu.yml'));

        $this->assertSame([], $values['flags']);
        $this->assertSame([], $values['params']);
        $this->assertSame('', $values['route']);
    }

    /**
     * @covers ::withItems
     */
    public function testWithItemsCastsConfiguredLabelsAndIncludesFormatDefaults(): void
    {
        $service = new FieldService([], [], [], false, [
            'page' => ['label' => 42],
            'recipe' => ['label' => ['x']],
            'plain' => 'Plain label',
        ]);
        $fields = $service->withItems([
            't' => ['type' => 'pagetype'],
            'f' => ['type' => 'pageformat'],
        ]);

        $this->assertSame(
            ['' => '[Default]', 'page' => '42', 'recipe' => 'recipe', 'plain' => 'Plain label'],
            $fields['t']['resolvedItems'],
        );
        $this->assertSame([
            '' => '[Default]',
            'markdown' => 'Markdown',
            'rst' => 'reStructuredText',
            'textile' => 'Textile',
            'raw' => 'Raw',
        ], $fields['f']['resolvedItems']);
    }

    /**
     * @covers ::values
     */
    public function testValuesRejectInvalidSelectionsForEverySelectionType(): void
    {
        $fields = $this->service->withItems([
            'l' => ['type' => 'pagelayout'],
            'f' => ['type' => 'pageformat'],
            'i' => ['type' => 'mediaimage'],
            'r' => ['type' => 'radiolist', 'items' => ['a' => 'A']],
        ], ['hero.png']);

        foreach (array_keys($fields) as $key) {
            try {
                $this->service->values([$key => $fields[$key]], [$key => 'bogus']);
                $this->fail('Invalid selection was accepted for field ' . $key);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid value for field "' . $key . '".', $e->getMessage());
            }
        }

        $values = $this->service->values($fields, [
            'l' => 'home',
            'f' => 'raw',
            'i' => 'hero.png',
            'r' => 'a',
        ]);
        $this->assertSame(['l' => 'home', 'f' => 'raw', 'i' => 'hero.png', 'r' => 'a'], $values);
    }

    /**
     * @covers ::values
     */
    public function testValuesCastScalarsAndKeepMultipleListEntries(): void
    {
        $this->assertSame('42', $this->service->values(
            ['t' => ['type' => 'text']],
            ['t' => 42],
        )['t']);

        $this->assertSame('42', $this->service->values(
            ['c' => ['type' => 'dropdownlist', 'items' => [42 => 'Answer']]],
            ['c' => 42],
        )['c']);

        $this->assertSame(['42', '43'], $this->service->values(
            ['flags' => ['type' => 'checkboxlist', 'items' => ['42' => 'A', '43' => 'B']]],
            ['flags' => [42, 43]],
        )['flags']);

        $this->assertSame(['  spaced  ', '42'], $this->service->values(
            ['tags' => ['type' => 'multitext']],
            ['tags' => ['  spaced  ', '   ', 42, '']],
        )['tags']);

        $this->assertSame(['one', 'two'], $this->service->values(
            ['tags' => ['type' => 'multitext']],
            ['tags' => ['x' => 'one', 'y' => 'two']],
        )['tags']);
    }

    /**
     * @covers ::values
     */
    public function testCheckboxListFallsBackToResolvedItemsWhenItemsEmpty(): void
    {
        $values = $this->service->values(
            ['flags' => ['type' => 'checkboxlist', 'items' => [], 'resolvedItems' => ['x' => 'X']]],
            ['flags' => ['x', 'y']],
        );

        $this->assertSame(['x'], $values['flags']);
    }

    /**
     * @covers ::values
     */
    public function testMatrixKeepsMultipleRows(): void
    {
        $values = $this->service->values($this->service->dataFields('menu.yml'), [
            'params' => [
                ['name' => 'one', 'value' => '1'],
                ['name' => 'two', 'value' => '2'],
            ],
        ]);

        $this->assertSame([
            ['name' => 'one', 'value' => '1'],
            ['name' => 'two', 'value' => '2'],
        ], $values['params']);
    }

    /**
     * @covers ::values
     * @covers ::displayValues
     */
    public function testDateAndDatetimeValuesAreTrimmedAndAnchored(): void
    {
        $fields = [
            'd' => ['type' => 'date'],
            'dt' => ['type' => 'datetime'],
        ];

        $values = $this->service->values($fields, [
            'd' => ' 2026-11-30 ',
            'dt' => ' 2026-12-05T09:30 ',
        ]);
        $this->assertSame('2026-11-30', $values['d']);
        $this->assertSame('2026-12-05T09:30', $values['dt']);

        $displayed = $this->service->displayValues($fields, [
            'd' => ' 2026-11-30 ',
            'dt' => 'x2026-12-05',
        ]);
        $this->assertSame('2026-11-30', $displayed['d']);
        $this->assertSame('', $displayed['dt']);

        $this->assertSame('', $this->service->displayValues($fields, [
            'dt' => '2026-12-05T09:30junk',
        ])['dt']);
        $this->assertSame('', $this->service->displayValues($fields, [
            'd' => 'bogus',
        ])['d']);
        $this->assertSame('2026-12-05T09:30', $this->service->displayValues($fields, [
            'dt' => ' 2026-12-05T09:30 ',
        ])['dt']);
    }

    /**
     * @covers ::values
     */
    public function testYamlAndLabelValuesHandleEmptyAndScalarInput(): void
    {
        $fields = [
            'extra' => ['type' => 'yaml'],
            'id' => ['type' => 'label'],
        ];

        $this->assertSame(['extra' => null, 'id' => null], $this->service->values($fields, [
            'extra' => '   ',
            'id' => '',
        ]));
        $this->assertSame(42, $this->service->values($fields, ['extra' => 42])['extra']);
        $this->assertSame(42, $this->service->values($fields, ['id' => '42'])['id']);
        $this->assertSame('not json', $this->service->values($fields, ['id' => 'not json'])['id']);
    }

    /**
     * @covers ::values
     * @covers ::emptyValues
     */
    public function testNewInputTypesAreConverted(): void
    {
        $fields = [
            'price' => ['type' => 'number'],
            'rating' => ['type' => 'range'],
            'contact' => ['type' => 'email'],
            'website' => ['type' => 'url'],
            'phone' => ['type' => 'tel'],
            'secret' => ['type' => 'password'],
            'brand' => ['type' => 'color'],
            'mode' => ['type' => 'togglegroup', 'items' => ['on' => 'On', 'off' => 'Off']],
        ];

        $values = $this->service->values($fields, [
            'price' => '42',
            'rating' => '7',
            'contact' => '  editor@example.com ',
            'website' => '/kontakt',
            'phone' => '+49 30 / 123456',
            'secret' => 'a password',
            'brand' => '#A1B2C3',
            'mode' => 'on',
        ]);

        $this->assertSame(42, $values['price']);
        $this->assertSame(7, $values['rating']);
        $this->assertSame('editor@example.com', $values['contact']);
        $this->assertSame('/kontakt', $values['website']);
        $this->assertSame('+49 30 / 123456', $values['phone']);
        $this->assertSame('a password', $values['secret']);
        $this->assertSame('#a1b2c3', $values['brand']);
        $this->assertSame('on', $values['mode']);
        $this->assertSame(2.5, $this->service->values($fields, ['price' => '2.5'])['price']);
        $this->assertSame('', $this->service->values($fields, ['price' => ''])['price']);
        $this->assertSame('#aabbcc', $this->service->values($fields, ['brand' => '#ABC'])['brand']);
        $this->assertSame('', $this->service->values($fields, ['mode' => ''])['mode']);
        $this->assertSame(
            ['price' => '', 'rating' => '', 'contact' => '', 'website' => '', 'phone' => '', 'secret' => '', 'brand' => '', 'mode' => ''],
            $this->service->emptyValues($fields),
        );
    }

    /**
     * @covers ::values
     */
    public function testNewInputTypesRejectInvalidValues(): void
    {
        $fields = [
            'price' => ['type' => 'number'],
            'rating' => ['type' => 'range'],
            'contact' => ['type' => 'email'],
            'website' => ['type' => 'url'],
            'phone' => ['type' => 'tel'],
            'brand' => ['type' => 'color'],
            'mode' => ['type' => 'togglegroup', 'items' => ['on' => 'On']],
        ];
        $invalid = [
            'price' => 'abc',
            'rating' => '101',
            'contact' => 'not-an-email',
            'website' => 'not a url',
            'phone' => 'call me',
            'brand' => 'red',
            'mode' => 'bogus',
        ];

        foreach ($invalid as $key => $value) {
            try {
                $this->service->values([$key => $fields[$key]], [$key => $value]);
                $this->fail('Invalid value was accepted for field ' . $key);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid value for field "' . $key . '".', $e->getMessage());
            }
        }

        // Empty values stay allowed for every new type.
        $values = $this->service->values($fields, []);
        $this->assertSame('', $values['contact']);
        $this->assertSame('', $values['brand']);
    }

    /**
     * @covers ::values
     */
    public function testNumberConstraintsAreEnforced(): void
    {
        $fields = ['level' => ['type' => 'number', 'min' => 1, 'max' => 10, 'step' => 2]];

        $this->assertSame(3, $this->service->values($fields, ['level' => '3'])['level']);
        foreach (['0', '11', '4'] as $value) {
            try {
                $this->service->values($fields, ['level' => $value]);
                $this->fail('Out-of-constraint value was accepted: ' . $value);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid value for field "level".', $e->getMessage());
            }
        }

        $range = ['level' => ['type' => 'range', 'min' => 0, 'max' => 5]];
        $this->assertSame(5, $this->service->values($range, ['level' => '5'])['level']);
        $this->expectException(InvalidArgumentException::class);
        $this->service->values($range, ['level' => '6']);
    }

    /**
     * @covers ::values
     */
    public function testPatternConstraintIsEnforced(): void
    {
        $fields = [
            'code' => ['type' => 'text', 'pattern' => '[A-Z]{2}-[0-9]+'],
            'contact' => ['type' => 'email', 'pattern' => '.+@example\\.com'],
        ];

        $values = $this->service->values($fields, ['code' => 'AB-12', 'contact' => 'a@example.com']);
        $this->assertSame('AB-12', $values['code']);
        $this->assertSame('', $this->service->values($fields, ['code' => ''])['code']);

        foreach ([['code', 'ab-12'], ['code', 'AB-'], ['contact', 'a@other.com']] as [$key, $value]) {
            try {
                $this->service->values($fields, [$key => $value]);
                $this->fail('Pattern-violating value was accepted for field ' . $key);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid value for field "' . $key . '".', $e->getMessage());
            }
        }
    }

    /**
     * @covers ::displayValues
     * @covers ::values
     */
    public function testDisplayValuesNormalizeNewTypesForRoundtrip(): void
    {
        $fields = [
            'price' => ['type' => 'number'],
            'rating' => ['type' => 'range'],
            'brand' => ['type' => 'color'],
            'contact' => ['type' => 'email'],
        ];

        $displayed = $this->service->displayValues($fields, [
            'price' => 42,
            'rating' => 250,
            'brand' => '#ABC',
            'contact' => '  editor@example.com ',
        ]);

        $this->assertSame('42', $displayed['price']);
        $this->assertSame('100', $displayed['rating']);
        $this->assertSame('#aabbcc', $displayed['brand']);
        $this->assertSame('editor@example.com', $displayed['contact']);

        $roundtrip = $this->service->values($fields, $displayed);
        $this->assertSame(42, $roundtrip['price']);
        $this->assertSame(100, $roundtrip['rating']);

        $this->assertSame('', $this->service->displayValues($fields, ['price' => 'bogus'])['price']);
        $this->assertSame('#000000', $this->service->displayValues($fields, ['brand' => ''])['brand']);
    }

    /**
     * @covers ::displayValues
     */
    public function testDisplayValuesRangeDefaultsToMidpoint(): void
    {
        $fields = ['rating' => ['type' => 'range', 'min' => 0, 'max' => 5, 'step' => 1]];

        $this->assertSame('3', $this->service->displayValues($fields, ['rating' => ''])['rating']);
        $this->assertSame('3', $this->service->displayValues($fields, ['rating' => 'bogus'])['rating']);
        $this->assertSame('4', $this->service->displayValues($fields, ['rating' => 4])['rating']);

        $default = ['level' => ['type' => 'range']];
        $this->assertSame('50', $this->service->displayValues($default, ['level' => ''])['level']);
    }

    /**
     * @covers ::pageField
     * @covers ::fieldConstraints
     */
    public function testPageFieldAcceptsNewTypesWithConstraints(): void
    {
        [$key, $field] = $this->service->pageField([
            'key' => 'price',
            'type' => 'number',
            'min' => '1',
            'max' => '9.5',
            'step' => '0.5',
            'pattern' => 'ignored',
        ]);

        $this->assertSame('price', $key);
        $this->assertSame([
            'label' => 'price',
            'type' => 'number',
            'min' => 1,
            'max' => 9.5,
            'step' => 0.5,
        ], $field);

        [, $field] = $this->service->pageField([
            'key' => 'code',
            'type' => 'text',
            'pattern' => '[A-Z]+',
            'min' => 'ignored',
        ]);
        $this->assertSame(['label' => 'code', 'type' => 'text', 'pattern' => '[A-Z]+'], $field);

        foreach ([
            ['key' => 'price', 'type' => 'number', 'min' => 'abc'],
            ['key' => 'price', 'type' => 'number', 'step' => '0'],
            ['key' => 'price', 'type' => 'number', 'min' => '5', 'max' => '1'],
            ['key' => 'code', 'type' => 'text', 'pattern' => '[unclosed'],
        ] as $row) {
            try {
                $this->service->pageField($row);
                $this->fail('Invalid constraints were accepted: ' . json_encode($row));
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Invalid field constraints.', $e->getMessage());
            }
        }
    }

    /**
     * @covers ::pageField
     * @covers ::fields
     */
    public function testSortIsNeverAVisiblePageField(): void
    {
        $service = new FieldService([
            'title' => ['type' => 'text'],
            'sort' => ['type' => 'number', 'label' => 'Sort'],
        ], [], []);

        $this->assertSame(['title' => ['type' => 'text']], $service->fields());
        $this->assertSame(
            ['title' => ''],
            $service->emptyValues($service->fields()),
        );

        try {
            $service->pageField(['key' => 'sort', 'type' => 'number']);
            $this->fail('A sort page field was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid field key.', $e->getMessage());
        }
    }

    /**
     * @covers ::pageTypeCatalog
     * @covers ::typeConstraintKeys
     */
    public function testPageTypeCatalog(): void
    {
        $catalog = $this->service->pageTypeCatalog();

        $this->assertSame(array_keys(FieldService::PAGE_TYPES), array_keys($catalog));
        $this->assertSame(['label' => 'Text', 'constraints' => ['fieldConstraintPattern']], $catalog['text']);
        $this->assertSame(['fieldConstraintPattern'], $catalog['email']['constraints']);
        $this->assertSame(['fieldConstraintRange'], $catalog['number']['constraints']);
        $this->assertSame(['fieldConstraintRange'], $catalog['range']['constraints']);
        $this->assertSame(['fieldConstraintOptions'], $catalog['togglegroup']['constraints']);
        $this->assertSame(['fieldConstraintLayouts'], $catalog['pagelayout']['constraints']);
        $this->assertSame(['fieldConstraintTypes'], $catalog['pagetype']['constraints']);
        $this->assertSame(['fieldConstraintContentTypes'], $catalog['contenttype']['constraints']);
        $this->assertSame(['fieldConstraintFormats'], $catalog['pageformat']['constraints']);
        $this->assertSame(['fieldConstraintMedia'], $catalog['mediaimage']['constraints']);
        $this->assertSame([], $catalog['checkbox']['constraints']);
    }

    /**
     * @covers ::fieldsFor
     * @covers ::coreFields
     * @covers ::assignableFields
     * @covers ::fieldUsage
     * @covers ::isEnabledField
     * @covers ::isMandatoryField
     * @covers ::pageTypeFieldKeys
     * @covers ::defaultPageType
     */
    public function testFieldsForShowsCoreAssignedAndStoredFields(): void
    {
        $service = new FieldService(
            [
                'title' => ['type' => 'text'],
                'type' => ['type' => 'pagetype'],
                'excerpt' => ['type' => 'textarea'],
                'publish_at' => ['type' => 'datetime', 'enabled' => false],
                'price' => ['type' => 'number'],
                'teaser' => ['type' => 'textarea'],
                'secret' => ['type' => 'text'],
                'off' => ['type' => 'text', 'enabled' => false],
            ],
            [],
            [],
            false,
            [
                'article' => ['label' => 'Article', 'fields' => ['excerpt', 'teaser', 'secret']],
                'event' => ['label' => 'Event', 'fields' => ['price', 'teaser', 'off', 'publish_at']],
                'page' => ['label' => 'Page'],
            ],
        );

        $this->assertSame('page', $service->defaultPageType());
        $this->assertFalse($service->isEnabledField('publish_at'));
        $this->assertTrue($service->isEnabledField('title'));
        $this->assertSame(['enabled' => true, 'pageTypes' => ['event']], $service->fieldUsage('price'));
        $this->assertSame(['enabled' => true, 'pageTypes' => ['article', 'event']], $service->fieldUsage('teaser'));
        $this->assertSame(['enabled' => true, 'pageTypes' => ['article']], $service->fieldUsage('secret'));
        $this->assertSame(['enabled' => true, 'pageTypes' => ['article']], $service->fieldUsage('excerpt'));
        $this->assertSame(['enabled' => false, 'pageTypes' => ['event']], $service->fieldUsage('publish_at'));
        $this->assertSame(['price', 'teaser', 'off', 'publish_at'], $service->pageTypeFieldKeys('event'));
        $this->assertSame(['enabled' => false, 'pageTypes' => ['event']], $service->fieldUsage('off'));
        $this->assertSame([], $service->pageTypeFieldKeys('unknown'));
        $this->assertArrayHasKey('title', $service->coreFields());
        $this->assertArrayNotHasKey('price', $service->coreFields());
        $this->assertSame(
            ['excerpt', 'publish_at', 'price', 'teaser', 'secret', 'off'],
            array_keys($service->assignableFields()),
        );

        // Disabled fields never appear; assignable fields (core and custom
        // alike) only show when assigned to the effective page type.
        $this->assertSame(['title', 'type'], array_keys($service->fieldsFor(null)));
        $this->assertSame(['title', 'type'], array_keys($service->fieldsFor('')));
        $this->assertSame(['title', 'type', 'price', 'teaser'], array_keys($service->fieldsFor('event')));
        $this->assertSame(['title', 'type', 'excerpt', 'teaser', 'secret'], array_keys($service->fieldsFor('article')));
        // An unmanaged (legacy) type resolves to the default page type.
        $this->assertSame(['title', 'type'], array_keys($service->fieldsFor('legacy_type')));
        // A stored (non-empty) value keeps its field visible outside its
        // assignment; an empty submitted value does not resurrect it.
        $this->assertSame(
            ['title', 'type', 'excerpt', 'price', 'teaser', 'secret'],
            array_keys($service->fieldsFor('article', ['price' => '9.50'])),
        );
        $this->assertSame(
            ['title', 'type', 'excerpt', 'teaser', 'secret'],
            array_keys($service->fieldsFor('article', ['price' => ''])),
        );
    }

    /**
     * @covers ::__construct
     * @covers ::normalizeDefinitions
     * @covers ::normalizePageTypes
     * @covers ::defaultPageType
     */
    public function testNormalizationKeepsMandatoryEnabledAndResolvesTypeReferences(): void
    {
        $service = new FieldService(
            [
                'title' => ['label' => 'My title', 'type' => 'text', 'pageTypes' => ['event'], 'enabled' => false],
                'excerpt' => ['type' => 'textarea'],
                'publish_at' => ['type' => 'datetime', 'enabled' => false],
                'price' => ['type' => 'number', 'pageTypes' => ['event'], 'enabled' => false, 'scope' => ['pageType' => ['event']]],
            ],
            [],
            [],
            false,
            [
                'event' => ['label' => 'Event', 'fields' => ['price', 'excerpt', 'nope', 'title']],
                'page' => ['label' => 'Page'],
            ],
            [],
            'event',
        );

        // Mandatory core fields lose any disabling switch; unknown
        // properties on definitions pass through untouched (assignment
        // still lives on the page types only).
        $this->assertSame(['label' => 'My title', 'type' => 'text', 'pageTypes' => ['event']], $service->fields()['title']);
        $this->assertSame(['type' => 'datetime', 'enabled' => false], $service->fields()['publish_at']);
        $this->assertSame(
            ['type' => 'number', 'pageTypes' => ['event'], 'enabled' => false, 'scope' => ['pageType' => ['event']]],
            $service->fields()['price'],
        );
        // Type references resolve against the registry: optional core
        // fields are assignable like custom fields, while mandatory and
        // unknown keys are dropped.
        $this->assertSame(['label' => 'Event', 'fields' => ['price', 'excerpt']], $service->pageTypes()['event']);
        $this->assertSame('event', $service->defaultPageType());
        $this->assertSame(['title', 'excerpt'], array_keys($service->fieldsFor(null))); // price is disabled
        $this->assertSame(['title'], array_keys($service->fieldsFor('page')));
    }

    /**
     * @covers ::pageField
     */
    public function testPageFieldReturnsPlainDefinitionWithoutVisibility(): void
    {
        [, $field] = $this->service->pageField(['key' => 'price', 'type' => 'number']);
        $this->assertSame(['label' => 'price', 'type' => 'number'], $field);

        // The enabled switch is stored only when disabled, and only when
        // the form marker is present (programmatic calls stay enabled).
        [, $field] = $this->service->pageField([
            'key' => 'price',
            'type' => 'number',
            'enabled_present' => '1',
        ]);
        $this->assertSame(['label' => 'price', 'type' => 'number', 'enabled' => false], $field);

        [, $field] = $this->service->pageField([
            'key' => 'price',
            'type' => 'number',
            'enabled_present' => '1',
            'enabled' => '1',
        ]);
        $this->assertSame(['label' => 'price', 'type' => 'number'], $field);
    }

    /**
     * @covers ::pageField
     * @covers ::isCoreField
     * @covers ::coreField
     */
    public function testPageFieldRejectsCoreKeysAndCoreFieldPreservesStructure(): void
    {
        foreach (['title', 'layout', 'type', 'status', 'tags'] as $key) {
            try {
                $this->service->pageField(['key' => $key, 'type' => 'text']);
                $this->fail('Core field was accepted as custom field: ' . $key);
            } catch (InvalidArgumentException $e) {
                $this->assertSame('Core fields are managed separately.', $e->getMessage());
            }
            $this->assertTrue($this->service->isCoreField($key));
        }
        $this->assertFalse($this->service->isCoreField('price'));

        $existing = [
            'label' => 'Publish at',
            'type' => 'datetime',
            'group' => 'Publishing',
            'hint' => 'Keep me',
            'pageTypes' => ['event'],
        ];
        $this->assertSame([
            'label' => 'Veröffentlichen am',
            'type' => 'datetime',
            'hint' => 'Keep me',
            'pageTypes' => ['event'],
            'enabled' => false,
        ], $this->service->coreField('publish_at', ['label' => ' Veröffentlichen am ', 'group' => '', 'enabled_present' => '1'], $existing));

        $this->assertSame([
            'label' => 'Publish at',
            'type' => 'datetime',
            'group' => 'Info',
            'hint' => 'Keep me',
            'pageTypes' => ['event'],
        ], $this->service->coreField('publish_at', ['label' => 'Publish at', 'group' => 'Info', 'enabled' => '1'], $existing));

        // Mandatory fields stay enabled even when submitted unchecked.
        $title = $this->service->coreField('title', ['label' => 'Titel'], ['label' => 'Title', 'type' => 'text']);
        $this->assertSame(['label' => 'Titel', 'type' => 'text'], $title);

        // Non-mandatory core fields can change their widget type freely;
        // mandatory fields keep theirs even when submitted differently.
        $this->assertSame([
            'label' => 'Publish at',
            'type' => 'text',
            'group' => 'Publishing',
            'hint' => 'Keep me',
            'pageTypes' => ['event'],
        ], $this->service->coreField('publish_at', ['label' => 'Publish at', 'group' => 'Publishing', 'type' => 'text', 'enabled' => '1'], $existing));
        $title = $this->service->coreField('title', ['label' => 'Titel', 'type' => 'textarea'], ['label' => 'Title', 'type' => 'text']);
        $this->assertSame(['label' => 'Titel', 'type' => 'text'], $title);

        try {
            $this->service->coreField('publish_at', ['type' => 'nope'], $existing);
            $this->fail('Invalid widget type was accepted for a core field.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid field type.', $e->getMessage());
        }

        try {
            $this->service->coreField('publish_at', ['group' => 'Nope'], $existing);
            $this->fail('Invalid group was accepted for a core field.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid field group.', $e->getMessage());
        }
    }

    /**
     * @covers ::__construct
     * @covers ::normalizePageTypes
     * @covers ::fieldsFor
     * @covers ::fieldUsage
     */
    public function testPluginCommonFieldsAreSystemFieldsShownEverywhere(): void
    {
        $service = new FieldService(
            [
                'title' => ['type' => 'text'],
                'teaser' => ['type' => 'textarea'],
                'price' => ['type' => 'number'],
            ],
            [],
            [],
            false,
            [
                'event' => ['label' => 'Event', 'fields' => ['price', 'teaser']],
                'page' => ['label' => 'Page'],
            ],
            [],
            '',
            ['teaser', 'unknown_field'],
        );

        // Plugin-common fields are not expanded into the stored type
        // assignments (an explicit listing is stripped as well): they are
        // system fields shown on every page type by definition.
        $this->assertTrue($service->isPluginCommonField('teaser'));
        $this->assertFalse($service->isPluginCommonField('price'));
        $this->assertSame(['label' => 'Event', 'fields' => ['price']], $service->pageTypes()['event']);
        $this->assertSame(['label' => 'Page'], $service->pageTypes()['page']);
        $this->assertSame(['enabled' => true, 'pageTypes' => ['event', 'page']], $service->fieldUsage('teaser'));
        $this->assertContains('teaser', array_keys($service->fieldsFor('page')));
        $this->assertContains('teaser', array_keys($service->fieldsFor('event')));
        $this->assertContains('teaser', array_keys($service->fieldsFor('legacy_type')));
        $this->assertNotContains('price', array_keys($service->fieldsFor('page')));
    }
}
