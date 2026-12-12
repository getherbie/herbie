<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Config;
use herbie\plugins\admin\support\MilkdownContext;
use League\CommonMark\Extension\Autolink\AutolinkExtension;
use League\CommonMark\Extension\GithubFlavoredMarkdownExtension;
use League\CommonMark\Extension\Strikethrough\StrikethroughExtension;
use League\CommonMark\Extension\Table\TableExtension;
use League\CommonMark\Extension\TaskList\TaskListExtension;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

/**
 * @coversNothing
 */
final class AdminMilkdownFlavorTest extends Unit
{
    /**
     * @dataProvider flavors
     * @param array<string, mixed> $markdownConfig
     */
    public function testMilkdownFlavor(array $markdownConfig, string $expected): void
    {
        $plugin = (new ReflectionClass(MilkdownContext::class))->newInstanceWithoutConstructor();
        $property = new ReflectionProperty(MilkdownContext::class, 'config');
        $property->setValue($plugin, new Config(['plugins' => ['markdown' => $markdownConfig]]));
        $method = new ReflectionMethod(MilkdownContext::class, 'flavor');

        $this->assertSame($expected, $method->invoke($plugin));
    }

    /** @return array<string, array{array<string, mixed>, string}> */
    public static function flavors(): array
    {
        return [
            'explicit gfm flavor' => [['flavor' => 'gfm'], 'gfm'],
            'explicit commonmark flavor' => [['flavor' => 'commonmark'], 'commonmark'],
            'no flavor, no extensions' => [[], 'commonmark'],
            'commonmark with bundle extension' => [
                ['flavor' => 'commonmark', 'extensions' => [GithubFlavoredMarkdownExtension::class]],
                'gfm',
            ],
            'commonmark with all individual extensions' => [
                [
                    'flavor' => 'commonmark',
                    'extensions' => [
                        TableExtension::class,
                        StrikethroughExtension::class,
                        TaskListExtension::class,
                        AutolinkExtension::class,
                    ],
                ],
                'gfm',
            ],
            'commonmark with table extension only' => [
                ['flavor' => 'commonmark', 'extensions' => [TableExtension::class]],
                'commonmark',
            ],
            'commonmark with partial individual extensions' => [
                [
                    'flavor' => 'commonmark',
                    'extensions' => [
                        TableExtension::class,
                        StrikethroughExtension::class,
                        AutolinkExtension::class,
                    ],
                ],
                'commonmark',
            ],
            'unknown flavor falls through to extensions' => [
                ['flavor' => 'something-else', 'extensions' => [GithubFlavoredMarkdownExtension::class]],
                'gfm',
            ],
        ];
    }
}
