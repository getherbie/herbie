<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\JsonConfigFile;
use herbie\plugins\admin\data\JsonEntityStore;
use herbie\plugins\admin\data\JsonFileWriter;
use herbie\plugins\admin\data\JsonSectionStore;
use herbie\plugins\admin\trash\TrashService;
use herbie\SiteConfigDataLoader;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;
use RuntimeException;

final class SiteConfigDataTest extends Unit
{
    private string $root;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-site-config-data-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/config', 0755, true);
    }

    protected function _after(): void
    {
        $remove = function (string $dir) use (&$remove): void {
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (is_dir($path) && !is_link($path)) {
                    $remove($path);
                } else {
                    unlink($path);
                }
            }
            rmdir($dir);
        };
        if (is_dir($this->root)) {
            $remove($this->root);
        }
    }

    private function writeData(string $relative, string $content): string
    {
        $path = $this->root . '/config/data/' . $relative;
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }
        file_put_contents($path, $content);
        return $path;
    }

    private function loader(bool $debug = true, ?string $cacheFile = null): SiteConfigDataLoader
    {
        return new SiteConfigDataLoader($this->root, $cacheFile, $debug);
    }

    public function testJsonencodePreservesFloatTypes(): void
    {
        $data = ['price' => ['min' => 0, 'step' => 0.5, 'whole' => 1.0]];
        $decoded = JsonConfigFile::decode(JsonConfigFile::encode($data));
        Assert::assertSame($data, $decoded);
    }

    public function testLoaderPrefersJsonSectionsOverMainValues(): void
    {
        $this->writeData('users.json', '{"admin":{"password":"hash","role":"admin"}}' . "\n");
        $this->writeData('schemas/menu.json', '{"route":{"label":"Route","type":"text"}}' . "\n");
        $this->writeData('redirects.json', '{"old-page":["new-page",301]}' . "\n");

        $config = $this->loader()->apply([
            'plugins' => ['admin' => [
                'users' => ['legacy' => 'x'],
                'dataSchemas' => ['legacy' => ['config' => ['x' => ['type' => 'text']]]],
                'pageFields' => ['legacy_field' => ['label' => 'Legacy']],
            ]],
            'redirects' => ['legacy-old' => 'legacy-new'],
        ]);

        // Users are the permanent exception: a stray users.json is ignored
        // by the loader, the main.php users stay effective.
        Assert::assertSame(['legacy' => 'x'], $config['plugins']['admin']['users']);
        Assert::assertSame(
            ['menu' => ['config' => ['route' => ['label' => 'Route', 'type' => 'text']]]],
            $config['plugins']['admin']['dataSchemas'],
        );
        Assert::assertSame(['old-page' => ['new-page', 301]], $config['redirects']);
        // Managed sections in main.php are ignored entirely: without a
        // JSON source the section is absent (plugin defaults fill it in
        // the full config assembly).
        Assert::assertArrayNotHasKey('pageFields', $config['plugins']['admin']);
    }

    public function testLoaderIgnoresMainManagedSectionsWithoutJsonFiles(): void
    {
        $config = $this->loader()->apply([
            'plugins' => ['admin' => [
                'dataSchemas' => ['menu' => ['config' => ['route' => ['type' => 'text']]]],
                'users' => ['admin' => 'hash'],
            ]],
            'redirects' => ['old' => 'new'],
        ]);

        Assert::assertArrayNotHasKey('dataSchemas', $config['plugins']['admin']);
        Assert::assertArrayNotHasKey('redirects', $config);
        Assert::assertSame(['admin' => 'hash'], $config['plugins']['admin']['users']);
    }

    public function testLoaderIgnoresEntityFilesWithInvalidNames(): void
    {
        $this->writeData('schemas/invalid+name.json', '{"x":{"type":"text"}}' . "\n");
        $this->writeData('schemas/menu.json', '{"route":{"type":"text"}}' . "\n");

        $loader = $this->loader();
        $config = $loader->apply([]);
        Assert::assertSame(['menu'], array_keys($config['plugins']['admin']['dataSchemas'] ?? []));
        Assert::assertNotEmpty($loader->errors());
    }

    public function testLoaderMalformedJsonDegradesInProductionAndThrowsInDebug(): void
    {
        $this->writeData('layouts.json', '{invalid' . "\n");

        $production = $this->loader(false);
        $config = $production->apply(['plugins' => ['admin' => ['layouts' => ['legacy.twig' => ['segments' => ['']]]]]]);
        Assert::assertSame([], $config['plugins']['admin']['layouts']);
        Assert::assertNotEmpty($production->errors());

        $this->expectException(RuntimeException::class);
        $this->loader(true)->apply([]);
    }

    public function testLoaderSubstitutesEnvironmentTokens(): void
    {
        $previous = getenv('HERBIE_TEST_LABEL');
        putenv('HERBIE_TEST_LABEL');
        try {
            $this->writeData('layouts.json', '{"default.twig":{"segments":{"":"${env:HERBIE_TEST_LABEL:-Content}"}}}' . "\n");
            $config = $this->loader()->apply([]);
            Assert::assertSame('Content', $config['plugins']['admin']['layouts']['default.twig']['segments'][''] ?? null);
        } finally {
            putenv($previous === false ? 'HERBIE_TEST_LABEL' : 'HERBIE_TEST_LABEL=' . $previous);
        }
    }

    public function testLoaderCompiledCacheRebuildsAfterSourceChange(): void
    {
        $cacheFile = $this->root . '/runtime/cache/system/site-config.php';
        $this->writeData('layouts.json', '{"default.twig":{"segments":{"":"One"}}}' . "\n");

        $first = $this->loader(false, $cacheFile)->apply([]);
        Assert::assertSame('One', $first['plugins']['admin']['layouts']['default.twig']['segments'][''] ?? null);
        Assert::assertFileExists($cacheFile);

        // Same size, newer mtime: the fingerprint must still miss.
        $this->writeData('layouts.json', '{"default.twig":{"segments":{"":"Two"}}}' . "\n");
        touch($this->root . '/config/data/layouts.json', time() + 2);
        $second = $this->loader(false, $cacheFile)->apply([]);
        Assert::assertSame('Two', $second['plugins']['admin']['layouts']['default.twig']['segments'][''] ?? null);

        SiteConfigDataLoader::invalidateCacheFor($this->root);
        Assert::assertFileDoesNotExist($cacheFile);
    }

    public function testEntityStoreCrudIsJsonOnly(): void
    {
        $alias = new Alias(['@site' => $this->root]);
        $writer = new JsonFileWriter($alias, new TrashService($alias));
        $store = new JsonEntityStore(
            $alias,
            'config/data/schemas',
            '/^[a-z0-9][a-z0-9_-]*$/',
            $writer,
        );

        Assert::assertSame([], $store->all());
        Assert::assertNull($store->get('menu'));

        $store->put('menu', ['route' => ['type' => 'text']]);
        $store->put('nav', ['label' => ['type' => 'text']]);
        Assert::assertFileExists($this->root . '/config/data/schemas/menu.json');
        Assert::assertFileExists($this->root . '/config/data/schemas/nav.json');
        Assert::assertSame(
            ['menu' => ['route' => ['type' => 'text']], 'nav' => ['label' => ['type' => 'text']]],
            $store->all(),
        );

        Assert::assertTrue($store->remove('menu'));
        Assert::assertTrue($store->remove('nav'));
        Assert::assertSame([], $store->all());
    }

    public function testEntityStoreRejectsDuplicatesAndRenamesAtomically(): void
    {
        $alias = new Alias(['@site' => $this->root]);
        $writer = new JsonFileWriter($alias, new TrashService($alias));
        $store = new JsonEntityStore(
            $alias,
            'config/data/page-types',
            '/^[a-z][a-z0-9_-]*$/',
            $writer,
        );

        $store->put('page', ['label' => 'Page']);
        try {
            $store->put('page', ['label' => 'Again'], 'Page type already exists.');
            Assert::fail('Duplicate put should throw.');
        } catch (InvalidArgumentException $e) {
            Assert::assertSame('Page type already exists.', $e->getMessage());
        }

        Assert::assertTrue($store->rename('page', 'article'));
        Assert::assertSame(['label' => 'Page'], $store->get('article'));
        Assert::assertFalse($store->rename('article', 'article'));
    }

    public function testSectionStoreHonoursFileMode(): void
    {
        $alias = new Alias(['@site' => $this->root]);
        $writer = new JsonFileWriter($alias, new TrashService($alias));
        $store = new JsonSectionStore(
            $alias,
            'config/data/layouts.json',
            $writer,
            0600,
        );

        $store->put('doc.twig', ['segments' => ['' => 'Content']]);
        $path = $this->root . '/config/data/layouts.json';
        Assert::assertSame(0600, (int)(fileperms($path) & 0777));
        Assert::assertNull($store->get('default.twig'));
        Assert::assertSame(['segments' => ['' => 'Content']], $store->get('doc.twig'));
    }
}
