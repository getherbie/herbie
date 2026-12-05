<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use herbie\Alias;
use herbie\Cache;
use herbie\Config;
use InvalidArgumentException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;

final class ToolsService
{
    public const string REFORMAT_ALL = '__all__';
    public const array CLEAR_TARGETS = ['system', 'twig', 'images', 'assets', 'all'];

    private const array KEEP_FILES = ['.gitignore', '.gitkeep'];
    private const string DEFAULT_IMAGE_CACHE_PATH = 'cache/imagine';

    public function __construct(
        private readonly Cache $cache,
        private readonly DataService $dataService,
        private readonly Alias $alias,
        private readonly Config $config,
    ) {}

    public function clear(string $target): void
    {
        if (!in_array($target, self::CLEAR_TARGETS, true)) {
            throw new InvalidArgumentException('Invalid cache target.');
        }
        if ($target === 'system' || $target === 'all') {
            $this->clearCache();
        }
        if ($target === 'twig' || $target === 'all') {
            $this->clearTwigCache();
        }
        if ($target === 'images' || $target === 'all') {
            $this->clearImageCache();
        }
        if ($target === 'assets' || $target === 'all') {
            $this->clearWebAssets();
        }
    }

    public function clearCache(): void
    {
        $this->cache->clear();
    }

    public function clearTwigCache(): void
    {
        $this->clearDirectory(
            $this->alias->get('@site/runtime/cache/twig'),
            'Twig cache could not be cleared.',
        );
    }

    public function clearImageCache(): void
    {
        $this->clearDirectory($this->imageCachePath(), 'Image cache could not be cleared.');
    }

    public function clearWebAssets(): void
    {
        $this->clearDirectory($this->alias->get('@web/assets'), 'Web assets could not be cleared.');
    }

    private function imageCachePath(): string
    {
        $path = str_replace('\\', '/', trim($this->config->getAsString(
            'plugins.imagine.cachePath',
            self::DEFAULT_IMAGE_CACHE_PATH,
        )));
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $part) !== 1) {
                throw new InvalidArgumentException('Invalid image cache path.');
            }
            $parts[] = $part;
        }
        if ($parts === []) {
            throw new InvalidArgumentException('Invalid image cache path.');
        }
        return $this->alias->get('@web/' . implode('/', $parts));
    }

    private function clearDirectory(string $path, string $errorMessage): void
    {
        if (!is_dir($path)) {
            return;
        }
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
            RecursiveIteratorIterator::CHILD_FIRST,
        );
        foreach ($iterator as $file) {
            if (in_array($file->getFilename(), self::KEEP_FILES, true)) {
                continue;
            }
            $pathname = $file->getPathname();
            $removed = $file->isDir() && !$file->isLink()
                ? @rmdir($pathname)
                : @unlink($pathname);
            if (!$removed) {
                throw new RuntimeException($errorMessage);
            }
        }
    }

    /** @return array{system: int, twig: int, images: int, assets: int} */
    public function cacheSizes(): array
    {
        $systemPath = $this->config->getAsString('components.fileCache.path', '@site/runtime/cache/system');
        try {
            $imagePath = $this->imageCachePath();
        } catch (InvalidArgumentException) {
            $imagePath = '';
        }
        return [
            'system' => $this->directorySize($this->alias->get($systemPath)),
            'twig' => $this->directorySize($this->alias->get('@site/runtime/cache/twig')),
            'images' => $this->directorySize($imagePath),
            'assets' => $this->directorySize($this->alias->get('@web/assets')),
        ];
    }

    private function directorySize(string $path): int
    {
        if ($path === '' || !is_dir($path)) {
            return 0;
        }
        $size = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($path, RecursiveDirectoryIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if ($file->isFile()) {
                $size += (int)$file->getSize();
            }
        }
        return $size;
    }

    /** @return array<int, string> */
    public function yamlFiles(): array
    {
        return array_map(
            static fn(array $file): string => $file['name'],
            $this->dataService->all(),
        );
    }

    public function reformat(string $name): void
    {
        $this->dataService->reformat($name);
    }

    public function reformatAll(): void
    {
        foreach ($this->yamlFiles() as $name) {
            $this->reformat($name);
        }
    }

    /** @return array<int, array{labelKey: string, value: string, valueKey?: string}> */
    public function systemInfo(string $version): array
    {
        $site = $this->alias->get('@site');
        $data = $this->alias->get('@site/data');
        $systemCache = $this->alias->get('@site/runtime/cache/system');
        $twigCache = $this->alias->get('@site/runtime/cache/twig');

        return [
            ['labelKey' => 'version', 'value' => $version],
            ['labelKey' => 'phpVersion', 'value' => PHP_VERSION],
            ['labelKey' => 'sitePath', 'value' => $site],
            ['labelKey' => 'dataPath', 'value' => $data],
            ['labelKey' => 'dataPathWritable', 'value' => '', 'valueKey' => is_writable($data) ? 'yes' : 'no'],
            ['labelKey' => 'systemCachePath', 'value' => $systemCache],
            ['labelKey' => 'systemCacheWritable', 'value' => '', 'valueKey' => is_writable($systemCache) ? 'yes' : 'no'],
            ['labelKey' => 'twigCachePath', 'value' => $twigCache],
            ['labelKey' => 'twigCacheWritable', 'value' => '', 'valueKey' => is_writable($twigCache) ? 'yes' : 'no'],
        ];
    }
}
