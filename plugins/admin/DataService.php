<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use herbie\Alias;
use InvalidArgumentException;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

final class DataService
{
    private string $root;

    public function __construct(Alias $alias)
    {
        $root = realpath($alias->get('@site/data')) ?: $alias->get('@site/data');
        $this->root = rtrim($root, '/');
    }

    /** @return array<int, array{name: string, size: int, modified: int}> */
    public function all(): array
    {
        $files = [];
        foreach (glob($this->root . '/*.y*ml') ?: [] as $path) {
            $name = basename($path);
            if ($this->isValidName($name) !== true) {
                continue;
            }
            $files[] = [
                'name' => $name,
                'size' => (int)filesize($path),
                'modified' => (int)filemtime($path),
            ];
        }
        usort($files, fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        return $files;
    }

    /** @return array<int, array{name: string, modified: int}> */
    public function recent(int $limit): array
    {
        $files = array_values(array_filter(
            $this->all(),
            static fn(array $file): bool => $file['modified'] > 0,
        ));
        usort($files, fn(array $a, array $b): int => $b['modified'] <=> $a['modified']);
        return array_slice($files, 0, max(0, $limit));
    }

    public function read(string $name): ?string
    {
        $path = $this->path($name);
        return is_file($path) ? (string)file_get_contents($path) : null;
    }

    public function create(string $name): void
    {
        $path = $this->path($name);
        if (is_file($path)) {
            throw new InvalidArgumentException('A data file with this name already exists.');
        }
        $this->writeFile($path, Yaml::dump([]));
    }

    public function write(string $name, string $yaml): void
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            throw new InvalidArgumentException('Data file not found.');
        }
        $parsed = Yaml::parse($yaml);
        if (!is_array($parsed)) {
            throw new InvalidArgumentException('A data file must contain a YAML mapping or list.');
        }
        $this->writeFile($path, Yaml::dump($parsed, 100, 2));
    }

    public function reformat(string $name): void
    {
        $yaml = $this->read($name);
        if ($yaml === null) {
            throw new InvalidArgumentException('Data file not found.');
        }
        $this->write($name, $yaml);
    }

    public function delete(string $name): void
    {
        $path = $this->path($name);
        if (!is_file($path) || !@unlink($path)) {
            throw new InvalidArgumentException('Data file could not be deleted.');
        }
        clearstatcache(true, $path);
    }

    private function writeFile(string $path, string $content): void
    {
        $tmp = @tempnam($this->root, '.herbie-data-');
        if ($tmp === false || @file_put_contents($tmp, $content) === false) {
            throw new RuntimeException('Data file could not be written.');
        }
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Data file could not be saved.');
        }
        clearstatcache(true, $path);
    }

    private function path(string $name): string
    {
        if ($this->isValidName($name) !== true) {
            throw new InvalidArgumentException('Invalid data file name.');
        }
        $path = $this->root . '/' . $name;
        $real = realpath(dirname($path));
        if ($real !== $this->root) {
            throw new InvalidArgumentException('Data file points outside of the data directory.');
        }
        return $path;
    }

    private function isValidName(string $name): bool
    {
        return preg_match('/^[a-z0-9][a-z0-9_-]*\.(yml|yaml)$/', $name) === 1;
    }
}
