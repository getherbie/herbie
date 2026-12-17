<?php

declare(strict_types=1);

namespace herbie\plugins\admin\trash;

use DateTimeImmutable;
use herbie\Alias;
use InvalidArgumentException;
use RuntimeException;

/**
 * Safety net for destructive admin actions: deleted pages, data files and
 * media items are moved to a trash directory instead of being unlinked, and
 * files about to be overwritten are copied to a backups directory first.
 * Both live below the site runtime directory, outside every content root,
 * so the page finder and the media middleware can never see them.
 */
final class TrashService
{
    /** @var array<int, string> */
    private const TYPES = ['page', 'data', 'media'];

    /** @var array<int, string> */
    private const BACKUP_GROUPS = ['pages', 'data', 'media', 'config-data'];

    private readonly string $trashRoot;
    private readonly string $backupRoot;

    public function __construct(
        private readonly Alias $alias,
        ?string $trashRoot = null,
        ?string $backupRoot = null,
    ) {
        $this->trashRoot = rtrim($trashRoot ?? $alias->get('@site/runtime/admin-trash'), '/');
        $this->backupRoot = rtrim($backupRoot ?? $alias->get('@site/runtime/admin-backups'), '/');
    }

    /**
     * Copies the file or folder at the aliased path into the trash and returns
     * the entry id. Symlinks and missing paths are left alone (null), so the
     * caller's own delete handling still applies to them.
     */
    public function trash(string $aliasPath, string $type, string $deletedBy = ''): ?string
    {
        if (!in_array($type, self::TYPES, true)) {
            throw new InvalidArgumentException('Invalid trash type.');
        }
        $source = $this->alias->get($aliasPath);
        if (is_link($source) || !file_exists($source)) {
            return null;
        }
        $entryId = (new DateTimeImmutable())->format('Y-m-d-His-u') . '-' . bin2hex(random_bytes(4));
        $entryDir = $this->trashRoot . '/' . $entryId;
        $name = basename($source);
        try {
            $this->ensureDirectory($entryDir . '/payload', 'Trash entry could not be moved.');
            // Copy instead of moving: the caller's own delete path still runs
            // afterwards and removes (and cache-invalidates) the original.
            if (!$this->copyPath($source, $entryDir . '/payload/' . $name)) {
                throw new RuntimeException('Trash entry could not be moved.');
            }
            $meta = [
                'id' => $entryId,
                'type' => $type,
                'original' => $aliasPath,
                'name' => $name,
                'isDir' => is_dir($entryDir . '/payload/' . $name),
                'deletedAt' => date('c'),
                'deletedBy' => $deletedBy,
            ];
            if (!$this->writeJson($entryDir . '/meta.json', $meta)) {
                throw new RuntimeException('Trash entry could not be moved.');
            }
        } catch (\Throwable $e) {
            $this->removePath($entryDir);
            if ($e instanceof RuntimeException && $e->getMessage() === 'Trash entry could not be moved.') {
                throw $e;
            }
            throw new RuntimeException('Trash entry could not be moved.', 0, $e);
        }
        clearstatcache(true, $source);
        return $entryId;
    }

    /**
     * @return array<int, array{id: string, type: string, original: string, name: string, isDir: bool, deletedAt: string, deletedBy: string}>
     */
    public function entries(): array
    {
        if (!is_dir($this->trashRoot)) {
            return [];
        }
        $entries = [];
        foreach (scandir($this->trashRoot) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $dir = $this->trashRoot . '/' . $entry;
            $meta = is_dir($dir) ? $this->readJson($dir . '/meta.json') : null;
            if ($meta === null || !isset($meta['original'], $meta['type'], $meta['name'])) {
                continue;
            }
            $entries[] = [
                'id' => $entry,
                'type' => (string)$meta['type'],
                'original' => (string)$meta['original'],
                'name' => (string)$meta['name'],
                'isDir' => (bool)($meta['isDir'] ?? false),
                'deletedAt' => (string)($meta['deletedAt'] ?? ''),
                'deletedBy' => (string)($meta['deletedBy'] ?? ''),
            ];
        }
        usort(
            $entries,
            static fn(array $a, array $b): int => strtotime($b['deletedAt']) <=> strtotime($a['deletedAt']),
        );
        return $entries;
    }

    public function count(): int
    {
        return count($this->entries());
    }

    /**
     * Restores a trash entry to its original aliased path. When the target
     * path is taken, the entry is restored under a `-2`, `-3`, … name instead
     * of overwriting.
     *
     * @return array{id: string, type: string, original: string, name: string, isDir: bool, deletedAt: string, deletedBy: string, restored: string, renamed: bool}
     */
    public function restore(string $id): array
    {
        $entryDir = $this->entryDirectory($id);
        $meta = $this->readJson($entryDir . '/meta.json');
        if ($meta === null || !isset($meta['original'], $meta['name'])) {
            throw new InvalidArgumentException('Trash entry not found.');
        }
        $name = (string)$meta['name'];
        $payload = $entryDir . '/payload/' . $name;
        if (!file_exists($payload)) {
            throw new InvalidArgumentException('Trash entry not found.');
        }
        $target = $this->alias->get((string)$meta['original']);
        [$target, $renamed] = $this->uniqueTarget($target);
        $this->ensureDirectory(dirname($target), 'Trash entry could not be moved.');
        if (!$this->movePath($payload, $target)) {
            throw new RuntimeException('Trash entry could not be moved.');
        }
        $this->removePath($entryDir);
        clearstatcache(true, $target);
        $restored = (string)$meta['original'];
        if ($renamed) {
            $restored = substr($restored, 0, strrpos($restored, '/') + 1) . basename($target);
        }
        return [
            'id' => $id,
            'type' => (string)($meta['type'] ?? ''),
            'original' => (string)$meta['original'],
            'name' => $name,
            'isDir' => (bool)($meta['isDir'] ?? false),
            'deletedAt' => (string)($meta['deletedAt'] ?? ''),
            'deletedBy' => (string)($meta['deletedBy'] ?? ''),
            'restored' => $restored,
            'renamed' => $renamed,
        ];
    }

    public function purge(string $id): void
    {
        $this->removePath($this->entryDirectory($id));
    }

    /** Deletes trash entries older than the retention window. Returns how many were removed. */
    public function purgeExpired(int $retentionDays): int
    {
        if ($retentionDays <= 0) {
            return 0;
        }
        $threshold = time() - $retentionDays * 86400;
        $purged = 0;
        foreach ($this->entries() as $entry) {
            $deletedAt = strtotime($entry['deletedAt']);
            if ($deletedAt !== false && $deletedAt < $threshold) {
                $this->purge($entry['id']);
                $purged++;
            }
        }
        return $purged;
    }

    /**
     * Copies a file into the backups directory, keeping the newest $keep
     * versions of that file. Returns the backup id, or null when there is
     * nothing to back up (missing file, symlink, backups disabled).
     */
    public function backup(string $source, string $group, string $relative, string $by = '', int $keep = 5): ?string
    {
        if ($keep <= 0 || is_link($source) || !is_file($source)) {
            return null;
        }
        $dir = $this->backupDirectory($group, $relative);
        $backupId = (new DateTimeImmutable())->format('Ymd-His-u') . '-' . bin2hex(random_bytes(4));
        $extension = pathinfo($source, PATHINFO_EXTENSION);
        // Distinct from the <backupId>.json metadata file, which would
        // otherwise overwrite the payload of a backed-up .json file.
        $fileName = $backupId . '.backup' . ($extension !== '' ? '.' . $extension : '');
        try {
            $this->ensureDirectory($dir, 'Backup could not be saved.');
            if (!@copy($source, $dir . '/' . $fileName)) {
                throw new RuntimeException('Backup could not be saved.');
            }
            $meta = [
                'id' => $backupId,
                'file' => $fileName,
                'group' => $group,
                'relative' => $relative,
                'createdAt' => date('c'),
                'by' => $by,
                'size' => (int)filesize($dir . '/' . $fileName),
            ];
            if (!$this->writeJson($dir . '/' . $backupId . '.json', $meta)) {
                @unlink($dir . '/' . $fileName);
                throw new RuntimeException('Backup could not be saved.');
            }
        } catch (\Throwable $e) {
            if ($e instanceof RuntimeException && $e->getMessage() === 'Backup could not be saved.') {
                throw $e;
            }
            throw new RuntimeException('Backup could not be saved.', 0, $e);
        }
        $this->pruneBackups($dir, $keep);
        return $backupId;
    }

    /**
     * @return array<int, array{id: string, createdAt: string, by: string, size: int}>
     */
    public function backups(string $group, string $relative): array
    {
        $dir = $this->backupDirectory($group, $relative);
        if (!is_dir($dir)) {
            return [];
        }
        $backups = [];
        foreach (glob($dir . '/*.json') ?: [] as $metaPath) {
            if (preg_match('/^\d{8}-\d{6}-\d{6}-[a-f0-9]{8}\.json$/', basename($metaPath)) !== 1) {
                continue;
            }
            $meta = $this->readJson($metaPath);
            if ($meta === null || !isset($meta['id'], $meta['file'])) {
                continue;
            }
            // Legacy .json backups from before distinct payload names: the
            // metadata overwrote the payload, so file and metadata share one
            // path and the entry cannot be restored. Hide it instead of
            // offering the metadata as the backup content.
            if ((string)$meta['file'] === basename($metaPath)) {
                continue;
            }
            if (!is_file($dir . '/' . (string)$meta['file'])) {
                continue;
            }
            $backups[] = [
                'id' => (string)$meta['id'],
                'createdAt' => (string)($meta['createdAt'] ?? ''),
                'by' => (string)($meta['by'] ?? ''),
                'size' => (int)($meta['size'] ?? 0),
            ];
        }
        usort(
            $backups,
            static fn(array $a, array $b): int => strcmp($b['id'], $a['id']),
        );
        return $backups;
    }

    /**
     * Restores one backup over the target file. The current target content is
     * backed up first, so restoring can never destroy the newer state.
     */
    public function restoreBackup(
        string $target,
        string $group,
        string $relative,
        string $backupId,
        string $by = '',
        int $keep = 5,
    ): void {
        if (preg_match('/^\d{8}-\d{6}-\d{6}-[a-f0-9]{8}$/', $backupId) !== 1) {
            throw new InvalidArgumentException('Backup not found.');
        }
        $dir = $this->backupDirectory($group, $relative);
        $meta = $this->readJson($dir . '/' . $backupId . '.json');
        if ($meta === null || !isset($meta['file']) || !is_file($dir . '/' . (string)$meta['file'])) {
            throw new InvalidArgumentException('Backup not found.');
        }
        if ((string)$meta['file'] === $backupId . '.json') {
            // Legacy .json backup whose payload was overwritten by its metadata.
            throw new InvalidArgumentException('Backup not found.');
        }
        $parent = dirname($target);
        $this->ensureDirectory($parent, 'Backup could not be restored.');
        $tmp = @tempnam($parent, '.herbie-restore-');
        if ($tmp === false || !@copy($dir . '/' . (string)$meta['file'], $tmp)) {
            if ($tmp !== false && is_file($tmp)) {
                @unlink($tmp);
            }
            throw new RuntimeException('Backup could not be restored.');
        }
        try {
            // Copy first: backing up the current state may prune the very
            // backup being restored when only few versions are kept.
            $this->backup($target, $group, $relative, $by, $keep);
        } catch (\Throwable $e) {
            @unlink($tmp);
            throw $e;
        }
        if (!@rename($tmp, $target)) {
            @unlink($tmp);
            throw new RuntimeException('Backup could not be restored.');
        }
        @chmod($target, 0644);
        clearstatcache(true, $target);
    }

    private function pruneBackups(string $dir, int $keep): void
    {
        $backups = [];
        foreach (glob($dir . '/*.json') ?: [] as $metaPath) {
            if (preg_match('/^\d{8}-\d{6}-\d{6}-[a-f0-9]{8}\.json$/', basename($metaPath)) !== 1) {
                continue;
            }
            $backups[] = basename($metaPath, '.json');
        }
        rsort($backups);
        foreach (array_slice($backups, max(1, $keep)) as $backupId) {
            $meta = $this->readJson($dir . '/' . $backupId . '.json');
            if ($meta !== null && isset($meta['file'])) {
                @unlink($dir . '/' . (string)$meta['file']);
            }
            @unlink($dir . '/' . $backupId . '.json');
        }
    }

    private function entryDirectory(string $id): string
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}-\d{6}-\d{6}-[a-f0-9]{8}$/', $id) !== 1) {
            throw new InvalidArgumentException('Trash entry not found.');
        }
        $dir = realpath($this->trashRoot . '/' . $id);
        $root = realpath($this->trashRoot);
        if ($dir === false || $root === false || !str_starts_with($dir, $root . '/')) {
            throw new InvalidArgumentException('Trash entry not found.');
        }
        return $dir;
    }

    private function backupDirectory(string $group, string $relative): string
    {
        if (!in_array($group, self::BACKUP_GROUPS, true)) {
            throw new InvalidArgumentException('Invalid trash type.');
        }
        $relative = trim(str_replace('\\', '/', $relative), '/');
        foreach (explode('/', $relative) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..' || str_contains($segment, "\0")) {
                throw new InvalidArgumentException('Invalid trash path.');
            }
        }
        return $this->backupRoot . '/' . $group . '/' . $relative;
    }

    /** @return array{0: string, 1: bool} target path and whether it was suffixed */
    private function uniqueTarget(string $target): array
    {
        if (!file_exists($target) && !is_link($target)) {
            return [$target, false];
        }
        $info = pathinfo($target);
        $extension = ($info['extension'] ?? '') !== '' ? '.' . $info['extension'] : '';
        $dir = $info['dirname'] ?? dirname($target);
        $stem = $info['filename'];
        for ($n = 2; $n <= 999; $n++) {
            $candidate = $dir . '/' . $stem . '-' . $n . $extension;
            if (!file_exists($candidate) && !is_link($candidate)) {
                return [$candidate, true];
            }
        }
        throw new RuntimeException('Trash entry could not be moved.');
    }

    private function movePath(string $source, string $destination): bool
    {
        if (@rename($source, $destination)) {
            return true;
        }
        if (!$this->copyPath($source, $destination)) {
            return false;
        }
        return $this->removePath($source);
    }

    private function copyPath(string $source, string $destination): bool
    {
        if (is_link($source)) {
            return false;
        }
        if (is_dir($source)) {
            if (!@mkdir($destination, 0755, true) && !is_dir($destination)) {
                return false;
            }
            foreach (scandir($source) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..' || is_link($source . '/' . $entry)) {
                    continue;
                }
                if (!$this->copyPath($source . '/' . $entry, $destination . '/' . $entry)) {
                    return false;
                }
            }
            return true;
        }
        return @copy($source, $destination);
    }

    private function removePath(string $path): bool
    {
        if (is_link($path) || is_file($path)) {
            return @unlink($path);
        }
        if (!is_dir($path)) {
            return true;
        }
        $removed = true;
        foreach (scandir($path) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $removed = $this->removePath($path . '/' . $entry) && $removed;
        }
        return @rmdir($path) && $removed;
    }

    private function ensureDirectory(string $dir, string $errorMessage): void
    {
        if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
            throw new RuntimeException($errorMessage);
        }
    }

    /** @param array<string, mixed> $data */
    private function writeJson(string $path, array $data): bool
    {
        $json = json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        return $json !== false && @file_put_contents($path, $json . "\n") !== false;
    }

    /** @return array<string, mixed>|null */
    private function readJson(string $path): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $decoded = json_decode((string)@file_get_contents($path), true);
        return is_array($decoded) ? $decoded : null;
    }
}
