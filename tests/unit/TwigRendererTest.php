<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Config;
use herbie\DataRepositoryInterface;
use herbie\EventManager;
use herbie\events\TwigInitializedEvent;
use herbie\Page;
use herbie\PageList;
use herbie\PageRepositoryInterface;
use herbie\PageVisibility;
use herbie\PreviewToken;
use herbie\Site;
use herbie\TwigRenderer;
use herbie\UrlManager;
use Laminas\Diactoros\ServerRequest;
use Psr\Log\NullLogger;
use Twig\TwigFilter;
use Twig\TwigFunction;
use Twig\TwigTest;

final class TwigRendererTest extends Unit
{
    public function testRendererIsNotInitializedBeforeInit(): void
    {
        $renderer = $this->createRenderer();

        $this->assertFalse($renderer->isInitialized());
    }

    public function testInitMakesTheEnvironmentAvailable(): void
    {
        $renderer = $this->createRenderer();

        $renderer->init();

        $this->assertTrue($renderer->isInitialized());
        $this->assertSame($renderer->getTwigEnvironment(), $renderer->getTwigEnvironment());
    }

    public function testInitIsIdempotent(): void
    {
        $renderer = $this->createRenderer();

        $renderer->init();
        $environment = $renderer->getTwigEnvironment();
        $renderer->init();

        $this->assertSame($environment, $renderer->getTwigEnvironment());
    }

    public function testInitDispatchesTheTwigInitializedEvent(): void
    {
        $eventManager = new EventManager();
        $dispatched = false;
        $eventManager->addListener(TwigInitializedEvent::class, function () use (&$dispatched): void {
            $dispatched = true;
        });
        $renderer = $this->createRenderer($eventManager);

        $renderer->init();

        $this->assertTrue($dispatched);
    }

    public function testInitIsNotDispatchedTwice(): void
    {
        $eventManager = new EventManager();
        $count = 0;
        $eventManager->addListener(TwigInitializedEvent::class, function () use (&$count): void {
            $count++;
        });
        $renderer = $this->createRenderer($eventManager);

        $renderer->init();
        $renderer->init();

        $this->assertSame(1, $count);
    }

    public function testSiteIsAvailableAsGlobal(): void
    {
        $renderer = $this->createRenderer();

        $renderer->init();

        $this->assertSame('de', $renderer->renderString('{{ site.language }}'));
    }

    public function testTemplateIsRenderedWithContext(): void
    {
        $renderer = $this->createRenderer();

        $renderer->init();

        $this->assertSame('Hello Twig', $renderer->renderString('Hello {{ name }}', ['name' => 'Twig']));
    }

    public function testHtmlIsEscapedByDefault(): void
    {
        $renderer = $this->createRenderer();

        $renderer->init();

        $this->assertSame(
            '&lt;script&gt;alert(1)&lt;/script&gt;',
            $renderer->renderString('{{ value }}', ['value' => '<script>alert(1)</script>']),
        );
    }

    public function testFunctionCanBeAdded(): void
    {
        $renderer = $this->createRenderer();
        $renderer->init();

        $renderer->addFunction(new TwigFunction('shout', fn(string $s): string => strtoupper($s)));

        $this->assertSame('LOUD', $renderer->renderString("{{ shout('loud') }}"));
    }

    public function testFilterCanBeAdded(): void
    {
        $renderer = $this->createRenderer();
        $renderer->init();

        $renderer->addFilter(new TwigFilter('customReverse', fn(string $s): string => strrev($s)));

        $this->assertSame('cba', $renderer->renderString("{{ 'abc'|customReverse }}"));
    }

    public function testTestCanBeAdded(): void
    {
        $renderer = $this->createRenderer();
        $renderer->init();

        $renderer->addTest(new TwigTest('customOdd', fn(int $i): bool => $i % 2 !== 0));

        $this->assertSame('odd', $renderer->renderString("{{ 3 is customOdd ? 'odd' : 'even' }}"));
    }

    public function testGlobalCanBeAdded(): void
    {
        $renderer = $this->createRenderer();
        $renderer->init();

        $renderer->addGlobal('greeting', 'Hallo');

        $this->assertSame('Hallo', $renderer->renderString('{{ greeting }}'));
    }

    public function testTemplateFromTheThemeIsRendered(): void
    {
        $renderer = $this->createRenderer();

        $renderer->init();

        $this->assertSame("Hello\n", $renderer->renderTemplate('greeting.twig', ['name' => 'Welt']));
    }

    public function testPluginTemplateCanBeOverriddenByTheme(): void
    {
        $renderer = $this->createRenderer();

        $renderer->init();

        $this->assertSame(
            "theme widget\n",
            $renderer->renderTemplate('@plugin/dummy/templates/widget.twig'),
        );
    }

    public function testPluginTemplateFallsBackToParentTheme(): void
    {
        $renderer = $this->createRenderer(null, 'parent');

        $renderer->init();

        $this->assertSame(
            "parent widget\n",
            $renderer->renderTemplate('@plugin/dummy/templates/parent-only.twig'),
        );
    }

    /**
     * @param array<string, mixed> $configOverrides
     */
    public function testAutoescapeCanBeDisabledViaConfig(): void
    {
        $renderer = $this->createRenderer(null, '', [
            'components' => ['twigRenderer' => ['autoescape' => '']],
        ]);

        $renderer->init();

        $this->assertSame('<b>x</b>', $renderer->renderString('{{ value }}', ['value' => '<b>x</b>']));
    }

    public function testDebugConfigEnablesDumpFunction(): void
    {
        $renderer = $this->createRenderer(null, '', [
            'components' => ['twigRenderer' => ['debug' => true]],
        ]);

        $renderer->init();

        $this->assertStringContainsString('42', $renderer->renderString('{{ dump(42) }}'));
    }

    public function testStrictVariablesThrowsOnUndefinedVariable(): void
    {
        $renderer = $this->createRenderer(null, '', [
            'components' => ['twigRenderer' => ['strictVariables' => true]],
        ]);

        $renderer->init();

        $this->expectException(\Twig\Error\RuntimeError::class);
        $renderer->renderString('{{ missingVariable }}');
    }

    public function testThemeConfigValuesAreTrimmed(): void
    {
        $renderer = $this->createRenderer(null, '', [
            'theme' => ' theme ',
            'themeParent' => ' parent ',
            'paths' => ['themes' => dirname(__DIR__) . '/_data/twigrenderer/themes '],
        ]);

        $renderer->init();

        $this->assertSame("Hello\n", $renderer->renderTemplate('greeting.twig'));
        $this->assertSame("parent widget\n", $renderer->renderTemplate('@plugin/dummy/templates/parent-only.twig'));
    }

    public function testParentThemeEqualToThemeIsRegisteredOnce(): void
    {
        $renderer = $this->createRenderer(null, '', ['themeParent' => 'theme']);

        $renderer->init();

        $loaders = $renderer->getTwigEnvironment()->getLoader()->getLoaders();
        $this->assertCount(1, $loaders[1]->getPaths());
        $this->assertSame("Hello\n", $renderer->renderTemplate('greeting.twig'));
    }

    public function testMissingParentThemeIsIgnored(): void
    {
        $renderer = $this->createRenderer(null, 'missing-parent');

        $renderer->init();

        $loaders = $renderer->getTwigEnvironment()->getLoader()->getLoaders();
        $this->assertCount(1, $loaders[1]->getPaths());
        $this->assertSame("Hello\n", $renderer->renderTemplate('greeting.twig'));
    }

    public function testMissingThemeDirectoryFallsBackToStringLoader(): void
    {
        $renderer = $this->createRenderer(null, '', ['theme' => 'missing-theme']);

        $renderer->init();

        $this->assertSame('Hello Twig', $renderer->renderString('Hello {{ name }}', ['name' => 'Twig']));
    }

    public function testVendorNamespaceResolvesAppVendorPath(): void
    {
        $base = sys_get_temp_dir() . '/herbie-twig-' . bin2hex(random_bytes(8));
        mkdir($base . '/app/vendor', 0755, true);
        file_put_contents($base . '/app/vendor/hello.twig', "Vendor {{ name }}\n");

        try {
            $renderer = $this->createRenderer(null, '', ['paths' => ['app' => $base . '/app']]);
            $renderer->init();

            $this->assertSame("Vendor Welt\n", $renderer->renderTemplate('@vendor/hello.twig', ['name' => 'Welt']));
        } finally {
            $this->removeDirectory($base);
        }
    }

    public function testSiteNamespaceTemplateIsRendered(): void
    {
        $base = sys_get_temp_dir() . '/herbie-twig-' . bin2hex(random_bytes(8));
        mkdir($base . '/site', 0755, true);
        file_put_contents($base . '/site/hello.twig', "Site {{ name }}\n");

        try {
            $renderer = $this->createRenderer(null, '', ['paths' => ['site' => $base . '/site']]);
            $renderer->init();

            $this->assertSame("Site Welt\n", $renderer->renderTemplate('@site/hello.twig', ['name' => 'Welt']));
        } finally {
            $this->removeDirectory($base);
        }
    }

    public function testPluginOverridePrefersThemeOverParentTheme(): void
    {
        $base = sys_get_temp_dir() . '/herbie-twig-' . bin2hex(random_bytes(8));
        mkdir($base . '/themes/child/plugins/dummy/templates', 0755, true);
        mkdir($base . '/themes/parent/plugins/dummy/templates', 0755, true);
        file_put_contents($base . '/themes/child/plugins/dummy/templates/widget.twig', "child widget\n");
        file_put_contents($base . '/themes/parent/plugins/dummy/templates/widget.twig', "parent widget\n");

        try {
            $renderer = $this->createRenderer(null, 'parent', [
                'theme' => 'child',
                'paths' => ['themes' => $base . '/themes'],
            ]);
            $renderer->init();

            $this->assertSame("child widget\n", $renderer->renderTemplate('@plugin/dummy/templates/widget.twig'));
        } finally {
            $this->removeDirectory($base);
        }
    }

    public function testMissingCacheDirectoryIsCreated(): void
    {
        $base = sys_get_temp_dir() . '/herbie-twig-cache-' . bin2hex(random_bytes(8));
        mkdir($base . '/site', 0755, true);

        try {
            $renderer = $this->createRenderer(null, '', [
                'paths' => ['site' => $base . '/site'],
                'components' => ['twigRenderer' => ['cache' => true]],
            ]);

            $renderer->init();

            $this->assertDirectoryExists($base . '/site/runtime/cache/twig');
            $this->assertSame('Hello Twig', $renderer->renderString('Hello {{ name }}', ['name' => 'Twig']));
        } finally {
            $this->removeDirectory($base);
        }
    }

    private function createRenderer(?EventManager $eventManager = null, string $themeParent = '', array $configOverrides = []): TwigRenderer
    {
        $sitePath = dirname(__DIR__) . '/_data/twigrenderer';
        $configData = [
            'language' => 'de',
            'locale' => 'de_DE',
            'theme' => 'theme',
            'themeParent' => $themeParent,
            'paths' => [
                'app' => dirname(__DIR__, 2),
                'pages' => $sitePath . '/pages',
                'plugins' => $sitePath . '/plugins',
                'site' => $sitePath,
                'themes' => $sitePath . '/themes',
            ],
            'fileExtensions' => ['layouts' => 'twig'],
        ];
        if ($configOverrides !== []) {
            $configData = array_replace_recursive($configData, $configOverrides);
        }
        $config = new Config($configData);

        $dataRepository = new class ($sitePath) implements DataRepositoryInterface {
            public function __construct(string $path) {}

            public function load(string $name): array
            {
                return [];
            }

            public function loadAll(): array
            {
                return [];
            }
        };

        $pageRepository = new class implements PageRepositoryInterface {
            public function find(string $id): ?Page
            {
                return null;
            }

            public function findAll(): PageList
            {
                return new PageList();
            }
        };

        $clock = new class (new \DateTimeImmutable('2026-06-01T12:00:00+00:00')) implements \Psr\Clock\ClockInterface {
            public function __construct(private \DateTimeImmutable $now) {}
            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        };
        $pvConfig = new \herbie\Config(['pages' => ['preview' => ['secret' => '', 'ttl' => 3600]]]);
        $pageVisibility = new PageVisibility($clock, new PreviewToken($pvConfig, $clock), new ServerRequest(), $pageRepository);
        $site = new Site($config, $dataRepository, $pageRepository, new UrlManager(new ServerRequest()), $pageVisibility);

        return new TwigRenderer($config, $eventManager ?? new EventManager(), new NullLogger(), $site);
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        rmdir($dir);
    }
}
