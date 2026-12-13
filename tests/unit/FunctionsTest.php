<?php

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use Exception;
use herbie\Cache;
use herbie\Config;
use Psr\Container\ContainerInterface;
use Psr\SimpleCache\CacheInterface;
use RuntimeException;

use function herbie\di_class_whitelist;
use function herbie\di_constructor_params_from_container;
use function herbie\is_digit;
use function herbie\is_natural;
use function herbie\render_exception;

class FunctionsTest extends Unit
{
    public function testIsDigit(): void
    {
        $tests = [
            [42, true],
            [-42, true],
            ['42', true],
            ['-42', true],
            [42.12, false],
            ['42.12', false],
            [-42.12, false],
            ['-42.12', false],
            ['0155', false],
            [0xFF, true], // same as 255
            ['0xFF', false],
            ['a', false],
            [[], false],
            [null, false],
            [false, false],
            ['', false],
        ];
        foreach ($tests as $test) {
            $message = sprintf('testing "%s"', is_array($test[0]) ? 'array' : $test[0]);
            $this->assertEquals($test[1], is_digit($test[0]), $message);
        }
    }

    public function testIsNatural(): void
    {
        // without zero
        $tests = [
            [-42, false],
            [0, false],
            [1, true],
            [42, true],
            [PHP_INT_MAX, true],
        ];
        foreach ($tests as $test) {
            $message = sprintf('testing "%s"', $test[0]);
            $this->assertEquals($test[1], is_natural($test[0]), $message);
        }
        // including zero
        $this->assertFalse(is_natural(-1, true));
        $this->assertTrue(is_natural(0, true));
        $this->assertTrue(is_natural(1, true));
    }

    public function testRenderExceptionEscapesHtml(): void
    {
        $previous = getenv('HERBIE_DEBUG');
        putenv('HERBIE_DEBUG=0');
        try {
            $html = render_exception(new Exception('<script>alert(1)</script>'));
        } finally {
            putenv($previous === false ? 'HERBIE_DEBUG' : 'HERBIE_DEBUG=' . $previous);
        }

        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
    }

    public function testDiWhitelistContainsBothCacheIds(): void
    {
        $whitelist = di_class_whitelist();

        $this->assertContains(Cache::class, $whitelist);
        $this->assertContains(CacheInterface::class, $whitelist);
    }

    public function testDiConstructorParamsKeepParameterPositions(): void
    {
        $config = new Config(['key' => 'value']);
        $container = new class ($config) implements ContainerInterface {
            public function __construct(private Config $config) {}

            public function get(string $id): mixed
            {
                if ($id === Config::class) {
                    return $this->config;
                }
                throw new RuntimeException('Unexpected container lookup: ' . $id);
            }

            public function has(string $id): bool
            {
                return $id === Config::class;
            }
        };

        $params = di_constructor_params_from_container(DiParamsFixture::class, $container, di_class_whitelist());

        $this->assertCount(5, $params);
        $this->assertNull($params[0]);
        $this->assertSame('default-name', $params[1]);
        $this->assertSame(5, $params[2]);
        $this->assertNull($params[3]);
        $this->assertSame($config, $params[4]);

        $fixture = new DiParamsFixture(...$params);
        $this->assertSame($config, $fixture->config);
    }
}

final class DiParamsFixture
{
    public function __construct(
        public $untyped,
        public string $name = 'default-name',
        public int $count = 5,
        public Config|string|null $maybe = null,
        public ?Config $config = null,
    ) {}
}
