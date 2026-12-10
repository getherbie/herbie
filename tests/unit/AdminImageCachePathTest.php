<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\support\ImageCachePath;
use InvalidArgumentException;

/**
 * @coversDefaultClass \herbie\plugins\admin\support\ImageCachePath
 */
final class AdminImageCachePathTest extends Unit
{
    /**
     * @dataProvider validPaths
     */
    public function testNormalizeAcceptsValidPaths(string $path, string $expected): void
    {
        $this->assertSame($expected, ImageCachePath::normalize($path));
    }

    /** @return array<string, array{string, string}> */
    public static function validPaths(): array
    {
        return [
            'default' => ['cache/imagine', 'cache/imagine'],
            'trimmed' => ['  cache/imagine  ', 'cache/imagine'],
            'backslashes' => ['cache\\imagine', 'cache/imagine'],
            'leading slash' => ['/cache/imagine', 'cache/imagine'],
            'empty segments' => ['cache//imagine/', 'cache/imagine'],
            'dot segments' => ['./cache/./imagine', 'cache/imagine'],
        ];
    }

    /**
     * @dataProvider invalidPaths
     */
    public function testNormalizeRejectsInvalidPaths(string $path): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid image cache path.');
        ImageCachePath::normalize($path);
    }

    /** @return array<string, array{string}> */
    public static function invalidPaths(): array
    {
        return [
            'empty' => [''],
            'only slashes' => ['/'],
            'only dots' => ['./.'],
            'traversal' => ['../outside'],
            'nested traversal' => ['cache/../outside'],
            'invalid characters' => ['cache/ima gin'],
        ];
    }
}
