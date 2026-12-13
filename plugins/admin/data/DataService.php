<?php

declare(strict_types=1);

namespace herbie\plugins\admin\data;

use herbie\Alias;
use herbie\plugins\admin\trash\TrashService;
use InvalidArgumentException;
use JsonException;
use RuntimeException;
use Symfony\Component\Yaml\Yaml;

final class DataService
{
    /** Sentinel name selecting every data file for reformatting. */
    public const string REFORMAT_ALL = '__all__';

    private string $root;
    private readonly string $defaultExtension;
    private readonly TrashService $safety;
    private readonly int $backupKeep;

    public function __construct(
        Alias $alias,
        TrashService $safety,
        string $defaultExtension = 'yml',
        int $backupKeep = 5,
    ) {
        $root = realpath($alias->get('@site/data')) ?: $alias->get('@site/data');
        $this->root = rtrim($root, '/');
        $extension = strtolower(ltrim($defaultExtension, '.'));
        $this->defaultExtension = in_array($extension, ['yml', 'yaml', 'json'], true) ? $extension : 'yml';
        $this->safety = $safety;
        $this->backupKeep = $backupKeep;
    }

    public function defaultExtension(): string
    {
        return $this->defaultExtension;
    }

    /** @return array<int, array{name: string, size: int, modified: int}> */
    public function all(): array
    {
        $files = [];
        $paths = array_merge(
            glob($this->root . '/*.yml') ?: [],
            glob($this->root . '/*.yaml') ?: [],
            glob($this->root . '/*.json') ?: [],
        );
        foreach ($paths as $path) {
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

    /**
     * Files whose format differs from the configured data repository
     * adapter; the website only loads files in the configured format.
     *
     * @return string[]
     */
    public function mismatchedFiles(): array
    {
        $isJson = $this->defaultExtension === 'json';
        $names = [];
        foreach ($this->all() as $file) {
            $isJsonFile = str_ends_with(strtolower($file['name']), '.json');
            if ($isJsonFile !== $isJson) {
                $names[] = $file['name'];
            }
        }
        return $names;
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
        $this->writeFile($path, $this->encode($name, []));
    }

    public function write(string $name, string $content, string $by = ''): void
    {
        $parsed = $this->parse($name, $content);
        if (!is_array($parsed)) {
            throw new InvalidArgumentException('A data file must contain a YAML mapping or list.');
        }
        $this->writeParsed($name, $parsed, $by);
    }

    /** @param array<string, mixed>|array<int, mixed> $data */
    public function writeRecords(string $name, array $data, string $by = ''): void
    {
        $this->writeParsed($name, $data, $by);
    }

    public function parse(string $name, string $content): mixed
    {
        $this->path($name);
        if (str_ends_with(strtolower($name), '.json')) {
            try {
                return json_decode($content, true, 512, JSON_THROW_ON_ERROR);
            } catch (JsonException) {
                throw new InvalidArgumentException('Data file is not valid JSON.');
            }
        }
        return Yaml::parse($content);
    }

    /** @param array<string, mixed>|array<int, mixed> $data */
    private function writeParsed(string $name, array $data, string $by = ''): void
    {
        $path = $this->path($name);
        if (!is_file($path)) {
            throw new InvalidArgumentException('Data file not found.');
        }
        $this->safety->backup($path, 'data', $name, $by, $this->backupKeep);
        $this->writeFile($path, $this->encode($name, $data));
    }

    /** @return array<int, array{id: string, createdAt: string, by: string, size: int}> */
    public function backups(string $name): array
    {
        return $this->safety->backups('data', $name);
    }

    public function restoreBackup(string $name, string $backupId, string $by = ''): void
    {
        $this->safety->restoreBackup($this->path($name), 'data', $name, $backupId, $by, $this->backupKeep);
    }

    /** @param array<string, mixed>|array<int, mixed> $data */
    private function encode(string $name, array $data): string
    {
        if (str_ends_with(strtolower($name), '.json')) {
            $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
            if ($json === false) {
                throw new RuntimeException('Data file could not be written.');
            }
            return $json . "\n";
        }
        return Yaml::dump($data, 100, 2);
    }

    public function reformat(string $name, string $by = ''): void
    {
        $yaml = $this->read($name);
        if ($yaml === null) {
            throw new InvalidArgumentException('Data file not found.');
        }
        $this->write($name, $yaml, $by);
    }

    public function reformatAll(string $by = ''): void
    {
        foreach ($this->all() as $file) {
            $this->reformat($file['name'], $by);
        }
    }

    public function delete(string $name, string $by = ''): void
    {
        $path = $this->path($name);
        $this->safety->trash('@site/data/' . $name, 'data', $by);
        if (!is_file($path) || !@unlink($path)) {
            throw new InvalidArgumentException('Data file could not be deleted.');
        }
        clearstatcache(true, $path);
    }

    public function rename(string $name, string $newName): void
    {
        $source = $this->path($name);
        $destination = $this->path($newName);
        if ($source === $destination) {
            return;
        }
        if (!is_file($source)) {
            throw new InvalidArgumentException('Data file not found.');
        }
        if (file_exists($destination) || is_link($destination)) {
            throw new InvalidArgumentException('A data file with this name already exists.');
        }
        if (!@rename($source, $destination)) {
            throw new RuntimeException('Data file could not be renamed.');
        }
        clearstatcache(true, $source);
        clearstatcache(true, $destination);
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
        return preg_match('/^[a-z0-9][a-z0-9_-]*\.(yml|yaml|json)$/', $name) === 1;
    }
}
