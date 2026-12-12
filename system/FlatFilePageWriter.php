<?php

declare(strict_types=1);

namespace herbie;

use function array_key_last;
use function array_replace;
use function chmod;
use function clearstatcache;
use function dirname;
use function explode;
use function file_put_contents;
use function implode;
use function in_array;
use function is_dir;
use function is_file;
use function is_string;
use function mkdir;
use function preg_match;
use function realpath;
use function rename;
use function str_contains;
use function str_ends_with;
use function str_starts_with;
use function strtolower;
use function substr;
use function tempnam;
use function time;
use function unlink;

final readonly class FlatFilePageWriter implements PageWriterInterface
{
    private string $root;

    /** @var string[] */
    private array $extensions;

    public function __construct(
        private Alias $alias,
        private Cache $cache,
        private FlatFilePagePersistence $pagePersistence,
        array $options = [],
    ) {
        $this->root = realpath($alias->get('@page')) ?: $alias->get('@page');
        $extensions = [];
        foreach ((array)($options['extensions'] ?? []) as $extension) {
            if (is_string($extension) && $extension !== '') {
                $extensions[] = strtolower($extension);
            }
        }
        $this->extensions = $extensions;
    }

    #[\Override]
    public function create(string $parent, string $filename, array $data, string $content = ''): string
    {
        $id = $this->buildId($parent, $filename);
        $path = $this->resolve($id);
        if (is_file($path)) {
            throw new PageWriteException('A page with this name already exists.', 409);
        }
        $this->write($path, $data, ['default' => $content]);
        return $id;
    }

    #[\Override]
    public function read(string $id): ?array
    {
        $path = $this->resolve($id);
        if (!is_file($path)) {
            return null;
        }
        [$yaml, $segments] = FlatFilePagePersistence::parseFileContent(file_read($path));
        return ['data' => Yaml::parse($yaml), 'segments' => $segments];
    }

    #[\Override]
    public function update(string $id, array $data, array $segments, bool $replace = false): void
    {
        $path = $this->resolve($id);
        $current = $this->read($id);
        if ($current === null) {
            throw new PageWriteException('Page not found.', 404);
        }
        if ($replace) {
            $this->write($path, $data, $segments);
            return;
        }
        /** @var array<string, mixed> $data */
        $data = array_replace($current['data'], $data);
        /** @var array<string, string> $segments */
        $segments = array_replace($current['segments'], $segments);
        $this->write($path, $data, $segments);
    }

    #[\Override]
    public function move(string $id, string $parent, string $filename): string
    {
        $source = $this->resolve($id);
        if (!is_file($source)) {
            throw new PageWriteException('Page not found.', 404);
        }
        $newId = $this->buildId($parent, $filename);
        $target = $this->resolve($newId);
        if ($target === $source) {
            return $newId;
        }
        if (is_file($target)) {
            throw new PageWriteException('A page with this name already exists.', 409);
        }
        $dir = dirname($target);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new PageWriteException('Page directory could not be created.');
        }
        if (!@rename($source, $target)) {
            throw new PageWriteException('Page could not be moved.');
        }
        clearstatcache(true, $source);
        clearstatcache(true, $target);
        $this->invalidate();
        return $newId;
    }

    #[\Override]
    public function delete(string $id): void
    {
        $path = $this->resolve($id);
        if (!is_file($path)) {
            throw new PageWriteException('Page not found.', 404);
        }
        if (!@unlink($path)) {
            throw new PageWriteException('Page could not be deleted.');
        }
        clearstatcache(true, $path);
        $this->invalidate();
    }

    private function buildId(string $parent, string $filename): string
    {
        $segments = [];
        if (trim($parent) !== '') {
            foreach (explode('/', trim($parent, '/')) as $segment) {
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $segment) !== 1) {
                    throw new PageWriteException('Invalid parent path.', 400);
                }
                $segments[] = $segment;
            }
        }
        if (preg_match('/^([A-Za-z0-9][A-Za-z0-9_-]*)\.([A-Za-z0-9]+)$/', $filename, $matches) !== 1) {
            throw new PageWriteException('Invalid page file name.', 400);
        }
        $extension = strtolower($matches[2]);
        if ($this->extensions !== [] && !in_array($extension, $this->extensions, true)) {
            throw new PageWriteException('Invalid page extension.', 400);
        }
        $segments[] = $filename;
        return '@page/' . implode('/', $segments);
    }

    private function resolve(string $id): string
    {
        if (!str_starts_with($id, '@page/')) {
            throw new PageWriteException('Page id must start with @page/.', 400);
        }
        $relative = substr($id, 6);
        if ($relative === '' || str_contains($relative, '\\') || str_contains($relative, "\0")) {
            throw new PageWriteException('Invalid page id.', 400);
        }
        $segments = explode('/', $relative);
        $last = array_key_last($segments);
        foreach ($segments as $index => $segment) {
            $pattern = $index === $last
                ? '/^[A-Za-z0-9][A-Za-z0-9_-]*\.[A-Za-z0-9]+$/'
                : '/^[A-Za-z0-9][A-Za-z0-9_-]*$/';
            if (preg_match($pattern, $segment) !== 1) {
                throw new PageWriteException('Invalid page id.', 400);
            }
        }
        $path = $this->alias->get($id);
        $root = realpath($this->root);
        $dir = realpath(dirname($path));
        if ($dir !== false) {
            if ($root === false || ($dir !== $root && !str_starts_with($dir, $root . DIRECTORY_SEPARATOR))) {
                throw new PageWriteException('Page id points outside of the page root.', 400);
            }
        }
        return $path;
    }

    /**
     * @param array<string, mixed> $data
     * @param array<string, string> $segments
     */
    private function write(string $path, array $data, array $segments): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new PageWriteException('Page directory could not be created.');
        }
        $content = "---\n" . Yaml::dump($data) . "---\n";
        foreach ($segments as $name => $segment) {
            if (!is_string($name) || preg_match('/^[A-Za-z0-9_-]+$/', $name) !== 1 || !is_string($segment)) {
                throw new PageWriteException('Invalid segment name or content.', 400);
            }
            if ($name !== 'default') {
                $content .= '--- ' . $name . " ---\n";
            }
            $content .= $segment;
            if (!str_ends_with($segment, "\n")) {
                $content .= "\n";
            }
        }
        $tmp = @tempnam($dir, '.herbie-write-');
        if ($tmp === false) {
            throw new PageWriteException('Temporary page file could not be created.');
        }
        try {
            if (@file_put_contents($tmp, $content) === false) {
                throw new PageWriteException('Page could not be written.');
            }
            @chmod($tmp, 0644);
            if (!@rename($tmp, $path)) {
                throw new PageWriteException('Page could not be saved.');
            }
        } finally {
            if (is_file($tmp)) {
                @unlink($tmp);
            }
        }
        clearstatcache(true, $path);
        $this->invalidate();
    }

    private function invalidate(): void
    {
        $this->pagePersistence->clearParentsCache();
        $this->cache->set('herbie_pages_modified', time());
    }
}
