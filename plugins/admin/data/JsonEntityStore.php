<?php

declare(strict_types=1);

namespace herbie\plugins\admin\data;

use herbie\Alias;
use InvalidArgumentException;
use Throwable;

/**
 * One JSON file per entity under a directory below @site (for example
 * config/data/schemas/<name>.json). The file basename is the entity key.
 * The JSON files are the only source: there is no fallback storage.
 */
final class JsonEntityStore
{
    public function __construct(
        private readonly Alias $alias,
        private readonly string $relativeDir,
        private readonly string $keyPattern,
        private readonly JsonFileWriter $writer,
    ) {}

    public function isValidKey(string $key): bool
    {
        return preg_match($this->keyPattern, $key) === 1;
    }

    /** @return array<string, mixed> Entity key => raw entity value. */
    public function all(): array
    {
        $entries = [];
        foreach ($this->entityKeys() as $key) {
            $value = $this->readEntity($key);
            if ($value !== null) {
                $entries[$key] = $value;
            }
        }
        return $entries;
    }

    /** @return array<string, mixed>|null */
    public function get(string $key): ?array
    {
        if (!$this->isValidKey($key) || !is_file($this->pathFor($key))) {
            return null;
        }
        return $this->readEntity($key);
    }

    public function exists(string $key): bool
    {
        return $this->isValidKey($key) && is_file($this->pathFor($key));
    }

    /** @param array<string, mixed> $value */
    public function put(string $key, array $value, string $duplicateMessage = 'Duplicate key.'): void
    {
        $this->assertValidKey($key);
        $this->writer->withLock($this->lockPath($key), function () use ($key, $value, $duplicateMessage): void {
            if (is_file($this->pathFor($key))) {
                throw new InvalidArgumentException($duplicateMessage);
            }
            $this->writeEntity($key, $value, false);
        });
    }

    /** @param array<string, mixed> $value */
    public function replace(string $key, array $value): bool
    {
        $this->assertValidKey($key);
        return $this->writer->withLock($this->lockPath($key), function () use ($key, $value): bool {
            if (!is_file($this->pathFor($key))) {
                return false;
            }
            $this->writeEntity($key, $value, true);
            return true;
        });
    }

    public function remove(string $key): bool
    {
        $this->assertValidKey($key);
        return $this->writer->withLock($this->lockPath($key), fn(): bool => $this->writer->remove(
            $this->pathFor($key),
            'config-data',
            $this->backupRelative($key),
        ));
    }

    public function rename(string $oldKey, string $newKey): bool
    {
        if ($oldKey === $newKey || !$this->isValidKey($oldKey) || !$this->isValidKey($newKey)) {
            return false;
        }
        return $this->writer->withLock($this->lockPath($newKey), function () use ($oldKey, $newKey): bool {
            $source = $this->pathFor($oldKey);
            $target = $this->pathFor($newKey);
            if (!is_file($source) || is_file($target)) {
                return false;
            }
            $this->writer->backup($source, 'config-data', $this->backupRelative($oldKey));
            if (!@rename($source, $target)) {
                return false;
            }
            clearstatcache(true, $source);
            clearstatcache(true, $target);
            $this->writer->invalidateCache();
            return true;
        });
    }

    private function assertValidKey(string $key): void
    {
        if (!$this->isValidKey($key)) {
            throw new InvalidArgumentException('Invalid key.');
        }
    }

    /** @return array<string, mixed>|null */
    private function readEntity(string $key): ?array
    {
        try {
            $value = $this->writer->decodeFile($this->pathFor($key));
        } catch (Throwable) {
            return null;
        }
        return is_array($value) ? $value : null;
    }

    /** @param array<string, mixed> $value */
    private function writeEntity(string $key, array $value, bool $backup): void
    {
        $this->writer->write(
            $this->pathFor($key),
            $this->writer->encode($value),
            'config-data',
            $this->backupRelative($key),
            0644,
            $backup,
        );
    }

    private function backupRelative(string $key): string
    {
        return basename($this->relativeDir) . '/' . $key . '.json';
    }

    /** @return list<string> Valid entity keys, byte-sorted. */
    private function entityKeys(): array
    {
        $dir = $this->directory();
        if (!is_dir($dir)) {
            return [];
        }
        $keys = [];
        foreach (glob($dir . '/*.json') ?: [] as $path) {
            $file = basename($path);
            $key = substr($file, 0, -strlen('.json'));
            if ($this->isValidKey($key) && is_file($path)) {
                $keys[] = $key;
            }
        }
        sort($keys, SORT_STRING);
        return $keys;
    }

    private function directory(): string
    {
        return rtrim($this->alias->get('@site/' . $this->relativeDir), '/');
    }

    private function pathFor(string $key): string
    {
        return $this->directory() . '/' . $key . '.json';
    }

    private function lockPath(string $key): string
    {
        return $this->directory() . '/' . $key . '.json.lock';
    }
}
