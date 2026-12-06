<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\AdminPlugin;
use ReflectionClass;
use ReflectionMethod;

/**
 * @coversNothing
 */
final class AdminPostSizeLimitTest extends Unit
{
    /**
     * @dataProvider iniSizes
     */
    public function testParseIniSize(string $value, int $expected): void
    {
        $plugin = (new ReflectionClass(AdminPlugin::class))->newInstanceWithoutConstructor();
        $method = new ReflectionMethod(AdminPlugin::class, 'parseIniSize');

        $this->assertSame($expected, $method->invoke($plugin, $value));
    }

    /** @return array<string, array{string, int}> */
    public static function iniSizes(): array
    {
        return [
            'megabytes' => ['8M', 8388608],
            'lowercase megabytes' => ['8m', 8388608],
            'kilobytes' => ['512K', 524288],
            'gigabytes' => ['2G', 2147483648],
            'bytes' => ['1024', 1024],
            'with whitespace' => [' 4M ', 4194304],
            'unlimited' => ['-1', PHP_INT_MAX],
            'zero' => ['0', PHP_INT_MAX],
            'empty' => ['', PHP_INT_MAX],
        ];
    }
}
