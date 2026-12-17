<?php

declare(strict_types=1);

namespace herbie\plugins\admin\data;

use herbie\Alias;
use herbie\JsonConfigFile;
use herbie\plugins\admin\trash\TrashService;
use herbie\SiteConfigDataLoader;
use RuntimeException;
use Throwable;

/**
 * Atomic, backed-up writing of the JSON config data files under
 * site/config/data/. Every write invalidates the compiled site config
 * cache so the next request rebuilds it from the JSON sources.
 */
final class JsonFileWriter
{
    public function __construct(
        private readonly Alias $alias,
        private readonly TrashService $safety,
        private readonly int $backupKeep = 5,
    ) {}

    public function encode(mixed $value, bool $asMap = false): string
    {
        return JsonConfigFile::encode($value, $asMap);
    }

    public function decodeFile(string $path): mixed
    {
        return JsonConfigFile::decodeFile($path);
    }

    public function backup(string $path, string $group, string $relative): void
    {
        if ($this->backupKeep <= 0) {
            return;
        }
        try {
            $this->safety->backup($path, $group, $relative, '', $this->backupKeep);
        } catch (Throwable) {
            // Best effort, like the former PhpConfigEditor backup: a failed
            // backup never blocks the actual write.
        }
    }

    public function write(string $path, string $content, string $group, string $relative, int $mode = 0644, bool $backup = true): void
    {
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException('Site config could not be written.');
        }
        if ($backup) {
            $this->backup($path, $group, $relative);
        }
        $tmp = @tempnam($dir, '.herbie-config-data-');
        if ($tmp === false || @file_put_contents($tmp, $content) === false) {
            throw new RuntimeException('Site config could not be written.');
        }
        $permissions = is_file($path) ? ((int)@fileperms($path) & 0777) : $mode;
        @chmod($tmp, $permissions);
        if (!@rename($tmp, $path)) {
            @unlink($tmp);
            throw new RuntimeException('Site config could not be written.');
        }
        clearstatcache(true, $path);
        $this->invalidateCache();
    }

    public function remove(string $path, string $group, string $relative): bool
    {
        if (!is_file($path)) {
            return false;
        }
        $this->backup($path, $group, $relative);
        if (!@unlink($path)) {
            return false;
        }
        clearstatcache(true, $path);
        $this->invalidateCache();
        return true;
    }

    public function invalidateCache(): void
    {
        SiteConfigDataLoader::invalidateCacheFor($this->alias->get('@site'));
    }

    /**
     * Runs $callback under an exclusive advisory lock on $lockPath.
     * Locks are best effort: where flock is unavailable the callback
     * runs unlocked.
     *
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    public function withLock(string $lockPath, callable $callback): mixed
    {
        $dir = dirname($lockPath);
        if (!is_dir($dir)) {
            @mkdir($dir, 0755, true);
        }
        $handle = @fopen($lockPath, 'c');
        if ($handle === false) {
            return $callback();
        }
        try {
            @flock($handle, LOCK_EX);
            return $callback();
        } finally {
            @flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
