<?php

declare(strict_types=1);

namespace herbie\plugins\admin\data;

use herbie\Alias;
use InvalidArgumentException;
use RuntimeException;

/**
 * One JSON file holding a whole map below @site (for example
 * config/data/layouts.json). Read-modify-write operations run under an
 * exclusive lock on a sibling .lock file. The JSON file is the only
 * source: there is no fallback storage.
 */
final class JsonSectionStore
{
    public function __construct(
        private readonly Alias $alias,
        private readonly string $relativeFile,
        private readonly JsonFileWriter $writer,
        private readonly int $mode = 0644,
    ) {}

    /** @return array<string, mixed> */
    public function all(): array
    {
        if (!is_file($this->path())) {
            return [];
        }
        return $this->readMap();
    }

    public function present(): bool
    {
        return is_file($this->path());
    }

    public function exists(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    public function get(string $key): mixed
    {
        return $this->all()[$key] ?? null;
    }

    public function put(string $key, mixed $value, string $duplicateMessage = 'Duplicate key.'): void
    {
        $this->writer->withLock($this->lockPath(), function () use ($key, $value, $duplicateMessage): void {
            $map = $this->readMap();
            if (array_key_exists($key, $map)) {
                throw new InvalidArgumentException($duplicateMessage);
            }
            $map[$key] = $value;
            $this->writeMap($map);
        });
    }

    public function replace(string $key, mixed $value): bool
    {
        return $this->writer->withLock($this->lockPath(), function () use ($key, $value): bool {
            $map = $this->readMap();
            if (!array_key_exists($key, $map)) {
                return false;
            }
            $map[$key] = $value;
            $this->writeMap($map);
            return true;
        });
    }

    public function remove(string $key): bool
    {
        return $this->writer->withLock($this->lockPath(), function () use ($key): bool {
            $map = $this->readMap();
            if (!array_key_exists($key, $map)) {
                return false;
            }
            unset($map[$key]);
            $this->writeMap($map);
            return true;
        });
    }

    /**
     * Replaces the whole map.
     *
     * @param array<string, mixed> $map
     */
    public function replaceAll(array $map): void
    {
        $this->writer->withLock($this->lockPath(), function () use ($map): void {
            $this->writeMap($map);
        });
    }

    /**
     * Locked read-modify-write: $transform receives the current map and
     * returns the new map, which is written back.
     *
     * @param callable(array<string, mixed>): array<string, mixed> $transform
     * @return array<string, mixed>
     */
    public function update(callable $transform): array
    {
        return $this->writer->withLock($this->lockPath(), function () use ($transform): array {
            $updated = $transform($this->readMap());
            $this->writeMap($updated);
            return $updated;
        });
    }

    /** @return array<string, mixed> */
    private function readMap(): array
    {
        if (!is_file($this->path())) {
            return [];
        }
        $value = $this->writer->decodeFile($this->path());
        if (!is_array($value)) {
            throw new RuntimeException(sprintf('Invalid config data file "%s": top level must be a JSON object.', $this->path()));
        }
        return $value;
    }

    /** @param array<string, mixed> $map */
    private function writeMap(array $map): void
    {
        $this->writer->write(
            $this->path(),
            $this->writer->encode($map, true),
            'config-data',
            basename($this->relativeFile),
            $this->mode,
            true,
        );
    }

    private function path(): string
    {
        return $this->alias->get('@site/' . $this->relativeFile);
    }

    private function lockPath(): string
    {
        return $this->path() . '.lock';
    }
}
