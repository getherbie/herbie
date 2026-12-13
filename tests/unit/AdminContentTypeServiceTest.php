<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\contenttypes\ContentTypeService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\contenttypes\ContentTypeService
 */
final class AdminContentTypeServiceTest extends Unit
{
    private ContentTypeService $service;

    protected function _before(): void
    {
        $this->service = new ContentTypeService();
    }

    /**
     * @covers ::type
     */
    public function testTypeReturnsNormalizedValueAndLabel(): void
    {
        $this->assertSame(
            ['application/json', ['label' => 'JSON']],
            $this->service->type(['value' => ' application/json ', 'label' => ' JSON ']),
        );
    }

    /**
     * @covers ::type
     */
    public function testTypeRejectsInvalidValue(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid content type.');
        $this->service->type(['value' => 'text', 'label' => 'Text']);
    }

    /**
     * @covers ::type
     */
    public function testTypeRejectsEmptyLabel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid content type.');
        $this->service->type(['value' => 'text/html', 'label' => '']);
    }
}
