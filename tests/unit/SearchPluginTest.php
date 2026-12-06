<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\search\SearchPlugin;
use ReflectionClass;
use ReflectionMethod;
use ReflectionProperty;

final class SearchPluginTest extends Unit
{
    public function testExtractSearchTermsSplitsOnWhitespace(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $this->assertSame(['herbie'], $this->invokePrivate($plugin, 'extractSearchTerms', ['herbie']));
        $this->assertSame(['herbie', 'php'], $this->invokePrivate($plugin, 'extractSearchTerms', ['herbie php']));
        $this->assertSame(['herbie', 'php'], $this->invokePrivate($plugin, 'extractSearchTerms', ['  herbie   php  ']));
    }

    public function testExtractSearchTermsHandlesEmptyInput(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $this->assertSame([], $this->invokePrivate($plugin, 'extractSearchTerms', ['']));
        $this->assertSame([], $this->invokePrivate($plugin, 'extractSearchTerms', ['   ']));
    }

    public function testMatchNonExactIsCaseInsensitiveSubstring(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $this->assertTrue($this->invokePrivate($plugin, 'match', ['herbie', ['herbie'], ['Some content with HERBIE rocks'], false]));
        $this->assertTrue($this->invokePrivate($plugin, 'match', ['herbie php', ['herbie', 'php'], ['herbie and php'], false]));
        $this->assertFalse($this->invokePrivate($plugin, 'match', ['herbie php', ['herbie', 'php'], ['herbie only'], false]));
    }

    public function testMatchNonExactRequiresAllTerms(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $this->assertFalse($this->invokePrivate($plugin, 'match', ['herbie rocks', ['herbie', 'rocks'], ['herbie only'], false]));
    }

    public function testMatchExactMatchesSubstringPhrase(): void
    {
        $plugin = $this->createUninitializedPlugin();

        // Exact mode is phrase-based (no word boundaries): "herbie" matches "herbieRocks".
        $this->assertTrue($this->invokePrivate($plugin, 'match', ['herbie', ['herbie'], ['herbieRocks'], true]));
        $this->assertTrue($this->invokePrivate($plugin, 'match', ['herbie', ['herbie'], ['herbie rocks'], true]));
    }

    public function testMatchExactIsCaseInsensitive(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $this->assertTrue($this->invokePrivate($plugin, 'match', ['herbie', ['herbie'], ['Herbie rocks'], true]));
    }

    public function testMatchExactRequiresContiguousPhrase(): void
    {
        $plugin = $this->createUninitializedPlugin();

        // Scattered terms: non-exact matches, exact does not.
        $this->assertTrue($this->invokePrivate($plugin, 'match', ['above commands', ['above', 'commands'], ['above something commands'], false]));
        $this->assertFalse($this->invokePrivate($plugin, 'match', ['above commands', ['above', 'commands'], ['above something commands'], true]));

        // Contiguous phrase: both match.
        $this->assertTrue($this->invokePrivate($plugin, 'match', ['above commands', ['above', 'commands'], ['above commands here'], true]));
    }

    public function testBuildSnippetHighlightsSingleTerm(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $snippet = $this->invokePrivate($plugin, 'buildSnippet', ['This is herbie content.', 'herbie', ['herbie'], false]);

        $this->assertStringContainsString('<mark>herbie</mark>', $snippet);
    }

    public function testBuildSnippetHighlightsAllTerms(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $snippet = $this->invokePrivate($plugin, 'buildSnippet', ['herbie rocks the search', 'herbie rocks', ['herbie', 'rocks'], false]);

        $this->assertStringContainsString('<mark>herbie</mark>', $snippet);
        $this->assertStringContainsString('<mark>rocks</mark>', $snippet);
    }

    public function testBuildSnippetExactHighlightsWholePhrase(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $snippet = $this->invokePrivate($plugin, 'buildSnippet', ['For the above commands here.', 'above commands', ['above', 'commands'], true]);

        $this->assertStringContainsString('<mark>above commands</mark>', $snippet);
    }

    public function testBuildSnippetNormalizesWhitespace(): void
    {
        $plugin = $this->createUninitializedPlugin();

        $snippet = $this->invokePrivate($plugin, 'buildSnippet', ['<p>Alpha</p><p>Beta</p>', 'Alpha', ['Alpha'], false]);

        $this->assertStringNotContainsString('AlphaBeta', $snippet);
        $this->assertStringContainsString('Alpha', $snippet);
    }

    private function createPluginWithCache(\Psr\SimpleCache\CacheInterface $cache, bool $useCache): SearchPlugin
    {
        $plugin = (new ReflectionClass(SearchPlugin::class))->newInstanceWithoutConstructor();
        $this->setPrivateProperty($plugin, 'cache', new \herbie\Cache($cache));
        $this->setPrivateProperty($plugin, 'config', new \herbie\Config(['plugins' => ['search' => ['useCache' => $useCache]]]));
        $this->setPrivateProperty($plugin, 'eventManager', new \herbie\EventManager());
        $this->setPrivateProperty($plugin, 'urlManager', new \herbie\UrlManager(new \Laminas\Diactoros\ServerRequest(), ['niceUrls' => false]));
        return $plugin;
    }

    private function setPrivateProperty(SearchPlugin $plugin, string $propertyName, mixed $value): void
    {
        $property = new ReflectionProperty(SearchPlugin::class, $propertyName);
        $property->setValue($plugin, $value);
    }

    public function testLoadPageDataUsesCacheOnHit(): void
    {
        $cache = $this->createMock(\Psr\SimpleCache\CacheInterface::class);
        $cache->method('get')->willReturn('cached content');
        $cache->expects($this->never())->method('set');

        $plugin = $this->createPluginWithCache($cache, true);
        $page = new \herbie\Page(['title' => 'Test'], ['default' => 'hello']);

        $result = $this->invokePrivate($plugin, 'loadPageData', [$page]);
        $this->assertSame(['Test', 'cached content'], $result);
    }

    public function testLoadPageDataRendersAndCachesOnMiss(): void
    {
        $cache = $this->createMock(\Psr\SimpleCache\CacheInterface::class);
        $cache->method('get')->willReturnCallback(static fn(string $key, mixed $default = null): mixed => $default);
        $cache->expects($this->exactly(2))->method('set');

        $plugin = $this->createPluginWithCache($cache, true);
        $page = new \herbie\Page(['title' => 'Test'], ['default' => 'hello']);

        $result = $this->invokePrivate($plugin, 'loadPageData', [$page]);
        $this->assertSame(['Test', 'hello'], $result);
    }

    public function testLoadPageDataSkipsCacheWhenDisabled(): void
    {
        $cache = $this->createMock(\Psr\SimpleCache\CacheInterface::class);
        $cache->expects($this->never())->method('get');
        $cache->expects($this->never())->method('set');

        $plugin = $this->createPluginWithCache($cache, false);
        $page = new \herbie\Page(['title' => 'Test'], ['default' => 'hello']);

        $result = $this->invokePrivate($plugin, 'loadPageData', [$page]);
        $this->assertSame(['Test', 'hello'], $result);
    }

    public function testCacheInvalidatesOnModifiedChange(): void
    {
        $cache = $this->createMock(\Psr\SimpleCache\CacheInterface::class);
        $store = [];
        $cache->method('get')->willReturnCallback(static function (string $key, mixed $default = null) use (&$store) {
            return $store[$key] ?? $default;
        });
        $cache->method('set')->willReturnCallback(static function (string $key, $value) use (&$store): bool {
            $store[$key] = $value;
            return true;
        });
        $cache->method('delete')->willReturnCallback(static function (string $key) use (&$store): bool {
            unset($store[$key]);
            return true;
        });

        $plugin = $this->createPluginWithCache($cache, true);
        $page = new \herbie\Page(['title' => 'Test'], ['default' => 'hello']);

        // First call -> miss, renders, caches.
        $page->setModified('2026-01-01T00:00:00+00:00');
        $this->invokePrivate($plugin, 'loadPageData', [$page]);
        // Second call with same modified time -> hit, no re-render.
        $r2 = $this->invokePrivate($plugin, 'loadPageData', [$page]);
        $this->assertSame('hello', $r2[1]);
        // Modified time changed -> miss (new key), re-renders.
        $page->setModified('2026-01-02T00:00:00+00:00');
        $r3 = $this->invokePrivate($plugin, 'loadPageData', [$page]);
        $this->assertSame('hello', $r3[1]);

        // Two distinct cache keys were used (invalidation via modified change).
        $this->assertCount(2, $store);
    }

    public function testSearchSkipsDraftPages(): void
    {
        $pageList = new \herbie\PageList();
        $pageList->addItem(new \herbie\Page(['route' => 'a', 'title' => 'Public', 'status' => 'published'], ['default' => 'needle']));
        $pageList->addItem(new \herbie\Page(['route' => 'b', 'title' => 'Draft', 'status' => 'draft'], ['default' => 'needle']));

        $repo = new class ($pageList) implements \herbie\PageRepositoryInterface {
            public function __construct(private \herbie\PageList $pages) {}
            public function findAll(): \herbie\PageList
            {
                return $this->pages;
            }
            public function find(string $path, bool $strict = false): ?\herbie\Page
            {
                return $this->pages->getItem($path);
            }
        };

        $clock = new class (new \DateTimeImmutable('2026-06-01T12:00:00+00:00')) implements \Psr\Clock\ClockInterface {
            public function __construct(private \DateTimeImmutable $now) {}
            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        };
        $config = new \herbie\Config(['plugins' => ['search' => ['useCache' => false]], 'pages' => ['preview' => ['secret' => '', 'ttl' => 3600]]]);
        $visibility = new \herbie\PageVisibility($clock, new \herbie\PreviewToken($config, $clock), new \Laminas\Diactoros\ServerRequest(), $repo);

        $plugin = $this->createUninitializedPlugin();
        (new ReflectionProperty(SearchPlugin::class, 'cache'))->setValue($plugin, new \herbie\Cache(new \herbie\NullCache()));
        (new ReflectionProperty(SearchPlugin::class, 'config'))->setValue($plugin, $config);
        (new ReflectionProperty(SearchPlugin::class, 'eventManager'))->setValue($plugin, new \herbie\EventManager());
        (new ReflectionProperty(SearchPlugin::class, 'pageRepository'))->setValue($plugin, $repo);
        (new ReflectionProperty(SearchPlugin::class, 'request'))->setValue($plugin, new \Laminas\Diactoros\ServerRequest());
        (new ReflectionProperty(SearchPlugin::class, 'urlManager'))->setValue($plugin, new \herbie\UrlManager(new \Laminas\Diactoros\ServerRequest()));
        (new ReflectionProperty(SearchPlugin::class, 'pageVisibility'))->setValue($plugin, $visibility);

        $results = $this->invokePrivate($plugin, 'search', ['needle', false]);

        $this->assertCount(1, $results);
        $this->assertSame('Public', $results[0]['title']);
    }

    public function testPreviewSearchCacheDoesNotLeakDraftsIntoPublicSearch(): void
    {
        $pageList = new \herbie\PageList();
        $pageList->addItem(new \herbie\Page(
            ['route' => 'public', 'title' => 'Public', 'status' => 'published'],
            ['default' => 'needle public'],
        ));
        $pageList->addItem(new \herbie\Page(
            ['route' => 'draft', 'title' => 'Draft', 'status' => 'draft'],
            ['default' => 'needle secret'],
        ));

        $repository = new class ($pageList) implements \herbie\PageRepositoryInterface {
            public function __construct(private \herbie\PageList $pages) {}
            public function findAll(): \herbie\PageList
            {
                return $this->pages;
            }
            public function find(string $path, bool $strict = false): ?\herbie\Page
            {
                return $this->pages->getItem($path);
            }
        };

        $store = [];
        $storage = $this->createMock(\Psr\SimpleCache\CacheInterface::class);
        $storage->method('get')->willReturnCallback(
            static fn(string $key, mixed $default = null): mixed => $store[$key] ?? $default,
        );
        $storage->method('set')->willReturnCallback(static function (string $key, mixed $value) use (&$store): bool {
            $store[$key] = $value;
            return true;
        });
        $storage->method('delete')->willReturnCallback(static function (string $key) use (&$store): bool {
            unset($store[$key]);
            return true;
        });
        $cache = new \herbie\Cache($storage);

        $clock = new class (new \DateTimeImmutable('2026-06-01T12:00:00+00:00')) implements \Psr\Clock\ClockInterface {
            public function __construct(private \DateTimeImmutable $now) {}
            public function now(): \DateTimeImmutable
            {
                return $this->now;
            }
        };
        $config = new \herbie\Config([
            'plugins' => ['search' => ['useCache' => true]],
            'pages' => ['preview' => ['secret' => 'secret', 'ttl' => 3600]],
        ]);
        $previewToken = new \herbie\PreviewToken($config, $clock);
        $token = $previewToken->create(3600);

        $previewVisibility = new \herbie\PageVisibility(
            $clock,
            $previewToken,
            (new \Laminas\Diactoros\ServerRequest())->withQueryParams(['preview' => $token]),
            $repository,
        );
        $publicVisibility = new \herbie\PageVisibility(
            $clock,
            $previewToken,
            new \Laminas\Diactoros\ServerRequest(),
            $repository,
        );

        $previewPlugin = $this->createSearchPlugin($cache, $config, $repository, $previewVisibility);
        $previewResults = $this->invokePrivate($previewPlugin, 'search', ['needle', false]);
        $this->assertSame(['Public', 'Draft'], array_column($previewResults, 'title'));

        // The preview request populated the shared search cache with the draft page.
        // A public request must still only see public pages.
        $publicPlugin = $this->createSearchPlugin($cache, $config, $repository, $publicVisibility);
        $publicResults = $this->invokePrivate($publicPlugin, 'search', ['needle', false]);
        $this->assertSame(['Public'], array_column($publicResults, 'title'));
    }

    private function createSearchPlugin(
        \herbie\Cache $cache,
        \herbie\Config $config,
        \herbie\PageRepositoryInterface $repository,
        \herbie\PageVisibility $visibility,
    ): SearchPlugin {
        $plugin = $this->createUninitializedPlugin();
        $this->setPrivateProperty($plugin, 'cache', $cache);
        $this->setPrivateProperty($plugin, 'config', $config);
        $this->setPrivateProperty($plugin, 'eventManager', new \herbie\EventManager());
        $this->setPrivateProperty($plugin, 'pageRepository', $repository);
        $this->setPrivateProperty($plugin, 'request', new \Laminas\Diactoros\ServerRequest());
        $this->setPrivateProperty($plugin, 'urlManager', new \herbie\UrlManager(new \Laminas\Diactoros\ServerRequest(), ['niceUrls' => false]));
        $this->setPrivateProperty($plugin, 'pageVisibility', $visibility);
        return $plugin;
    }

    private function createUninitializedPlugin(): SearchPlugin
    {
        return (new ReflectionClass(SearchPlugin::class))->newInstanceWithoutConstructor();
    }

    private function invokePrivate(SearchPlugin $plugin, string $methodName, array $arguments): mixed
    {
        $method = new ReflectionMethod(SearchPlugin::class, $methodName);
        return $method->invokeArgs($plugin, $arguments);
    }
}
