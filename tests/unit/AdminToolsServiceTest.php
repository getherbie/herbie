<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\Cache;
use herbie\Config;
use herbie\FileCache;
use herbie\NullCache;
use herbie\plugins\admin\data\DataService;
use herbie\plugins\admin\tools\ToolsService;
use herbie\plugins\admin\trash\TrashService;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * @coversDefaultClass \herbie\plugins\admin\tools\ToolsService
 */
final class AdminToolsServiceTest extends Unit
{
    private string $root;
    private string $twigCacheDir;
    private string $systemCacheDir;
    private string $imageCacheDir;
    private string $assetsDir;
    private Alias $alias;
    private ToolsService $service;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-admin-tools-' . bin2hex(random_bytes(8));
        $this->twigCacheDir = $this->root . '/runtime/cache/twig';
        $this->systemCacheDir = $this->root . '/runtime/cache/system';
        $this->imageCacheDir = $this->root . '/web/cache/imagine';
        $this->assetsDir = $this->root . '/web/assets';
        mkdir($this->twigCacheDir, 0755, true);
        mkdir($this->systemCacheDir, 0755, true);
        mkdir($this->imageCacheDir, 0755, true);
        mkdir($this->assetsDir, 0755, true);
        mkdir($this->root . '/data', 0755, true);
        $this->alias = new Alias(['@site' => $this->root, '@web' => $this->root . '/web']);
        $this->service = new ToolsService(
            new Cache(new FileCache($this->systemCacheDir)),
            new DataService($this->alias, new TrashService($this->alias)),
            $this->alias,
            new Config(['plugins' => ['imagine' => ['cachePath' => 'cache/imagine']]]),
        );
    }

    protected function _after(): void
    {
        if (!is_dir($this->root)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($this->root, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            $file->isDir() && !$file->isLink() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($this->root);
    }

    /**
     * @covers ::clearTwigCache
     */
    public function testClearTwigCacheRemovesFilesAndKeepsDirectory(): void
    {
        file_put_contents($this->twigCacheDir . '/compiled.php', '<?php');
        mkdir($this->twigCacheDir . '/nested');
        file_put_contents($this->twigCacheDir . '/nested/compiled.php', '<?php');
        file_put_contents($this->twigCacheDir . '/.gitignore', "*\n!.gitignore\n");

        $this->service->clearTwigCache();

        $this->assertDirectoryExists($this->twigCacheDir);
        $this->assertFileExists($this->twigCacheDir . '/.gitignore');
        $this->assertFileDoesNotExist($this->twigCacheDir . '/compiled.php');
        $this->assertDirectoryDoesNotExist($this->twigCacheDir . '/nested');
    }

    /**
     * @covers ::clearTwigCache
     */
    public function testClearTwigCacheIgnoresMissingDirectory(): void
    {
        rmdir($this->twigCacheDir);

        $this->service->clearTwigCache();

        $this->assertDirectoryDoesNotExist($this->twigCacheDir);
    }

    /**
     * @covers ::reformatAll
     */
    public function testReformatAllFormatsEveryYamlFile(): void
    {
        $dataDir = $this->root . '/data';
        file_put_contents($dataDir . '/first.yml', "items: [one, two]\n");
        file_put_contents($dataDir . '/second.yaml', "name: test\nflags: {a: true, b: false}\n");

        $this->service->reformatAll();

        $this->assertSame(
            "items:\n  - one\n  - two\n",
            (string)file_get_contents($dataDir . '/first.yml'),
        );
        $this->assertSame(
            "name: test\nflags:\n  a: true\n  b: false\n",
            (string)file_get_contents($dataDir . '/second.yaml'),
        );
    }

    /**
     * @covers ::systemInfo
     */
    public function testSystemInfoReportsPathsAndWritableFlags(): void
    {
        $values = [];
        foreach ($this->service->systemInfo('1.2.3') as $row) {
            $values[$row['labelKey']] = $row['valueKey'] ?? $row['value'];
        }

        $this->assertSame('1.2.3', $values['version']);
        $this->assertSame(PHP_VERSION, $values['phpVersion']);
        $this->assertSame($this->root, $values['sitePath']);
        $this->assertSame($this->root . '/data', $values['dataPath']);
        $this->assertSame('yes', $values['dataPathWritable']);
        $this->assertSame($this->root . '/runtime/cache/system', $values['systemCachePath']);
        $this->assertSame('yes', $values['systemCacheWritable']);
        $this->assertSame($this->root . '/runtime/cache/twig', $values['twigCachePath']);
        $this->assertSame('yes', $values['twigCacheWritable']);
    }

    /**
     * @covers ::cacheSizes
     */
    public function testCacheSizesSumsFileSizes(): void
    {
        file_put_contents($this->systemCacheDir . '/page.cache', '1234');
        file_put_contents($this->twigCacheDir . '/compiled.php', '12345');
        file_put_contents($this->imageCacheDir . '/thumb.jpg', '123456');
        file_put_contents($this->assetsDir . '/app.css', '1234567');

        $this->assertSame(
            ['system' => 4, 'twig' => 5, 'images' => 6, 'assets' => 7],
            $this->service->cacheSizes(),
        );
    }

    /**
     * @covers ::cacheSizes
     */
    public function testCacheSizesIgnoresInvalidImageCachePath(): void
    {
        $service = new ToolsService(
            new Cache(new NullCache()),
            new DataService($this->alias, new TrashService($this->alias)),
            $this->alias,
            new Config(['plugins' => ['imagine' => ['cachePath' => '../outside']]]),
        );

        $sizes = $service->cacheSizes();

        $this->assertSame(0, $sizes['images']);
    }

    /**
     * @covers ::clear
     * @covers ::clearCache
     * @covers ::clearImageCache
     * @covers ::clearWebAssets
     */
    public function testClearAllRemovesEveryGeneratedCacheAndKeepsAssetsDirectory(): void
    {
        file_put_contents($this->systemCacheDir . '/page.cache', 'cached');
        file_put_contents($this->twigCacheDir . '/compiled.php', '<?php');
        file_put_contents($this->imageCacheDir . '/thumb.jpg', 'image');
        file_put_contents($this->assetsDir . '/app.css', 'css');
        file_put_contents($this->assetsDir . '/.gitignore', "*\n!.gitignore\n");

        $this->service->clear('all');

        $this->assertFileDoesNotExist($this->systemCacheDir . '/page.cache');
        $this->assertFileDoesNotExist($this->twigCacheDir . '/compiled.php');
        $this->assertFileDoesNotExist($this->imageCacheDir . '/thumb.jpg');
        $this->assertFileDoesNotExist($this->assetsDir . '/app.css');
        $this->assertFileExists($this->assetsDir . '/.gitignore');
        $this->assertDirectoryExists($this->assetsDir);
    }

    /**
     * @covers ::clear
     */
    public function testClearOnlyTouchesTheSelectedTarget(): void
    {
        file_put_contents($this->twigCacheDir . '/compiled.php', '<?php');
        file_put_contents($this->imageCacheDir . '/thumb.jpg', 'image');

        $this->service->clear('images');

        $this->assertFileDoesNotExist($this->imageCacheDir . '/thumb.jpg');
        $this->assertFileExists($this->twigCacheDir . '/compiled.php');
    }

    /**
     * @covers ::clear
     */
    public function testClearRejectsUnknownTarget(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid cache target.');
        $this->service->clear('sessions');
    }

    /**
     * @covers ::clearImageCache
     */
    public function testClearImageCacheRejectsTraversalPath(): void
    {
        $service = new ToolsService(
            new Cache(new NullCache()),
            new DataService($this->alias, new TrashService($this->alias)),
            $this->alias,
            new Config(['plugins' => ['imagine' => ['cachePath' => '../outside']]]),
        );

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid image cache path.');
        $service->clearImageCache();
    }

    /**
     * @covers ::clear
     * @covers ::clearCache
     * @covers ::clearWebAssets
     */
    public function testClearTouchesOnlyTheSelectedTarget(): void
    {
        $seed = function (): void {
            file_put_contents($this->systemCacheDir . '/page.cache', 'cached');
            file_put_contents($this->twigCacheDir . '/compiled.php', '<?php');
            file_put_contents($this->imageCacheDir . '/thumb.jpg', 'image');
            file_put_contents($this->assetsDir . '/app.css', 'css');
        };

        $seed();
        $this->service->clear('twig');
        $this->assertFileDoesNotExist($this->twigCacheDir . '/compiled.php');
        $this->assertFileExists($this->systemCacheDir . '/page.cache');
        $this->assertFileExists($this->imageCacheDir . '/thumb.jpg');
        $this->assertFileExists($this->assetsDir . '/app.css');

        $seed();
        $this->service->clear('assets');
        $this->assertFileDoesNotExist($this->assetsDir . '/app.css');
        $this->assertFileExists($this->systemCacheDir . '/page.cache');
        $this->assertFileExists($this->twigCacheDir . '/compiled.php');
        $this->assertFileExists($this->imageCacheDir . '/thumb.jpg');

        $seed();
        $this->service->clear('system');
        $this->assertFileDoesNotExist($this->systemCacheDir . '/page.cache');
        $this->assertFileExists($this->twigCacheDir . '/compiled.php');
        $this->assertFileExists($this->imageCacheDir . '/thumb.jpg');
        $this->assertFileExists($this->assetsDir . '/app.css');

        $seed();
        $this->service->clearCache();
        $this->assertFileDoesNotExist($this->systemCacheDir . '/page.cache');
        $this->assertFileExists($this->assetsDir . '/app.css');

        $this->service->clearWebAssets();
        $this->assertFileDoesNotExist($this->assetsDir . '/app.css');
        $this->assertDirectoryExists($this->assetsDir);
    }

    /**
     * @covers ::cacheSizes
     */
    public function testCacheSizesHandlesMissingDirectoriesAndSumsMultipleFiles(): void
    {
        rmdir($this->twigCacheDir);
        rmdir($this->assetsDir);
        file_put_contents($this->systemCacheDir . '/page.cache', '1234');
        file_put_contents($this->systemCacheDir . '/extra.cache', '123');
        file_put_contents($this->imageCacheDir . '/thumb.jpg', '123456');

        $this->assertSame(
            ['system' => 7, 'twig' => 0, 'images' => 6, 'assets' => 0],
            $this->service->cacheSizes(),
        );
    }

    /**
     * @covers ::dataFiles
     * @covers ::reformat
     */
    public function testDataFilesListsFilesAndReformatFormatsSingleFile(): void
    {
        $dataDir = $this->root . '/data';
        file_put_contents($dataDir . '/first.yml', "items: [one, two]\n");
        file_put_contents($dataDir . '/second.yaml', "name: test\n");
        file_put_contents($dataDir . '/third.json', '{}');

        $this->assertSame(['first.yml', 'second.yaml', 'third.json'], $this->service->dataFiles());

        $this->service->reformat('first.yml');

        $this->assertSame(
            "items:\n  - one\n  - two\n",
            (string)file_get_contents($dataDir . '/first.yml'),
        );
    }
}
