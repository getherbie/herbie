<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\pagetypes\PageTypeService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\pagetypes\PageTypeService
 */
final class AdminPageTypeServiceTest extends Unit
{
    private PageTypeService $service;

    protected function _before(): void
    {
        $this->service = new PageTypeService();
    }

    /**
     * @covers ::type
     */
    public function testTypeReturnsNormalizedValueAndLabel(): void
    {
        $this->assertSame(
            ['recipe', ['label' => 'Recipe']],
            $this->service->type(['value' => ' recipe ', 'label' => ' Recipe ']),
        );
    }

    /**
     * @covers ::type
     */
    public function testTypeAcceptsAndValidatesFieldReferences(): void
    {
        $this->assertSame(
            ['event', ['label' => 'Event', 'fields' => ['price', 'teaser']]],
            $this->service->type(
                ['value' => 'event', 'label' => 'Event', 'fields' => ['price', ' teaser ', 'price', '']],
                ['price', 'teaser'],
            ),
        );
        $this->assertSame(
            ['page', ['label' => 'Page']],
            $this->service->type(['value' => 'page', 'label' => 'Page', 'fields' => []], ['price']),
        );
        // Optional core field keys are assignable exactly like custom ones.
        $this->assertSame(
            ['event', ['label' => 'Event', 'fields' => ['excerpt', 'price']]],
            $this->service->type(
                ['value' => 'event', 'label' => 'Event', 'fields' => ['excerpt', 'price']],
                ['excerpt', 'price'],
            ),
        );

        try {
            $this->service->type(['value' => 'event', 'label' => 'Event', 'fields' => ['nope']], ['price']);
            $this->fail('Unknown field reference was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid page type fields.', $e->getMessage());
        }
    }

    /**
     * @covers ::type
     */
    public function testTypeRejectsInvalidValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid page type.');
        $this->service->type(['value' => 'Bad Value', 'label' => 'Bad']);
    }

    /**
     * @covers ::type
     */
    public function testTypeRejectsEmptyLabel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid page type.');
        $this->service->type(['value' => 'recipe', 'label' => '']);
    }
}
