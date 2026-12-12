<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\layouts\LayoutService;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\layouts\LayoutService
 */
final class AdminLayoutServiceTest extends Unit
{
    private string $root;
    private string $themePath;
    private string $parentPath;
    private LayoutService $service;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-admin-layouts-' . bin2hex(random_bytes(8));
        $this->themePath = $this->root . '/themes/default';
        $this->parentPath = $this->root . '/themes/parent';
        mkdir($this->themePath, 0755, true);
        mkdir($this->parentPath, 0755, true);
        file_put_contents($this->themePath . '/default.twig', 'default');
        file_put_contents($this->themePath . '/landing.twig', 'landing');
        file_put_contents($this->parentPath . '/parent.twig', 'parent');
        $this->service = new LayoutService(
            new Alias(['@theme' => $this->themePath]),
            new Config([
                'fileExtensions' => ['layouts' => 'twig'],
                'theme' => 'default',
                'themeParent' => 'parent',
                'paths' => ['themes' => $this->root . '/themes'],
            ]),
        );
    }

    protected function _after(): void
    {
        foreach (glob($this->themePath . '/*') ?: [] as $file) {
            unlink($file);
        }
        foreach (glob($this->parentPath . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->themePath);
        rmdir($this->parentPath);
        rmdir($this->root . '/themes');
        rmdir($this->root);
    }

    /**
     * @covers ::exists
     */
    public function testExistsChecksActiveAndParentTheme(): void
    {
        $this->assertTrue($this->service->exists('default.twig'));
        $this->assertTrue($this->service->exists('parent.twig'));
        $this->assertFalse($this->service->exists('missing.twig'));
    }

    /**
     * @covers ::layout
     */
    public function testLayoutUsesConfiguredDefaultSegment(): void
    {
        [$file, $layout] = $this->service->layout([
            'file' => 'default.twig',
            'segments' => [['key' => '', 'label' => 'Content']],
        ]);

        $this->assertSame('default.twig', $file);
        $this->assertSame(['segments' => ['' => 'Content']], $layout);
    }

    /**
     * @covers ::layout
     */
    public function testLayoutAddsMissingDefaultSegment(): void
    {
        [, $layout] = $this->service->layout([
            'file' => 'landing.twig',
            'segments' => [['key' => 'sidebar', 'label' => 'Sidebar']],
        ]);

        $this->assertSame(['segments' => ['' => 'Content', 'sidebar' => 'Sidebar']], $layout);
    }

    /**
     * @covers ::layout
     */
    public function testLayoutRejectsMissingFile(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Layout file not found.');
        $this->service->layout([
            'file' => 'missing.twig',
            'segments' => [['key' => '', 'label' => 'Content']],
        ]);
    }

    /**
     * @covers ::layout
     */
    public function testLayoutRejectsInvalidFileName(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid layout file name.');
        $this->service->layout([
            'file' => 'Bad Name.twig',
            'segments' => [['key' => '', 'label' => 'Content']],
        ]);
    }

    /**
     * @covers ::layout
     */
    public function testLayoutRequiresAtLeastOneSegment(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid layout segment.');
        $this->service->layout(['file' => 'default.twig', 'segments' => []]);
    }

    /**
     * @covers ::layout
     */
    public function testLayoutRejectsInvalidSegmentKey(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid layout segment.');
        $this->service->layout([
            'file' => 'default.twig',
            'segments' => [['key' => 'Bad Key', 'label' => 'Content']],
        ]);
    }

    /**
     * @covers ::layout
     */
    public function testLayoutRejectsEmptySegmentLabel(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid layout segment.');
        $this->service->layout([
            'file' => 'default.twig',
            'segments' => [['key' => '', 'label' => '']],
        ]);
    }

    /**
     * @covers ::layout
     */
    public function testLayoutRejectsDuplicateSegmentKeys(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid layout segment.');
        $this->service->layout([
            'file' => 'default.twig',
            'segments' => [
                ['key' => 'sidebar', 'label' => 'One'],
                ['key' => 'sidebar', 'label' => 'Two'],
            ],
        ]);
    }
}
