<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use herbie\Alias;
use herbie\Config;
use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

final class MediaService
{
    private string $root;

    /** @var string[] */
    private array $extensions;

    private int $maxSize;

    public function __construct(Alias $alias, Config $config)
    {
        $root = realpath($alias->get('@media')) ?: $alias->get('@media');
        $this->root = rtrim($root, '/');
        $extensions = [];
        foreach (explode(',', strtolower($config->getAsString('plugins.admin.mediaExtensions'))) as $extension) {
            $extension = trim($extension);
            if ($extension !== '') {
                $extensions[] = $extension;
            }
        }
        $this->extensions = $extensions;
        $this->maxSize = $config->getAsInt('plugins.admin.mediaMaxSize');
    }

    /** @return array{dirs: array<int, string>, files: array<int, array{name: string, size: int, modified: int}>} */
    public function all(string $dir = ''): array
    {
        $base = $this->directory($dir);
        $dirs = [];
        $files = [];
        foreach (scandir($base) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '_') || str_starts_with($entry, '.')) {
                continue;
            }
            $path = $base . '/' . $entry;
            if (is_dir($path)) {
                $dirs[] = $entry;
                continue;
            }
            if (is_file($path)) {
                $files[] = [
                    'name' => $entry,
                    'size' => (int)filesize($path),
                    'modified' => (int)filemtime($path),
                ];
            }
        }
        sort($dirs);
        usort($files, fn(array $a, array $b): int => strcmp($a['name'], $b['name']));
        return ['dirs' => $dirs, 'files' => $files];
    }

    /** @return array{files: int, folders: int} */
    public function counts(): array
    {
        return $this->countDirectory('');
    }

    /** @return array{files: int, folders: int} */
    private function countDirectory(string $dir): array
    {
        $counts = ['files' => 0, 'folders' => 0];
        $base = $this->directory($dir);
        foreach (scandir($base) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '_') || str_starts_with($entry, '.')) {
                continue;
            }
            $path = $base . '/' . $entry;
            if (is_link($path)) {
                continue;
            }
            if (is_dir($path)) {
                $counts['folders']++;
                $child = $dir === '' ? $entry : $dir . '/' . $entry;
                $nested = $this->countDirectory($child);
                $counts['files'] += $nested['files'];
                $counts['folders'] += $nested['folders'];
                continue;
            }
            if (is_file($path)) {
                $counts['files']++;
            }
        }
        return $counts;
    }

    public function createFolder(string $dir, string $name): void
    {
        if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $name) !== 1) {
            throw new InvalidArgumentException('Invalid folder name.');
        }
        $path = $this->directory($dir) . '/' . $name;
        if (is_dir($path) || is_file($path)) {
            throw new InvalidArgumentException('This name is already in use.');
        }
        if (!@mkdir($path, 0755, true) && !is_dir($path)) {
            throw new RuntimeException('Folder could not be created.');
        }
    }

    public function delete(string $dir, string $name): void
    {
        $path = $this->directory($dir) . '/' . $this->fileName($name);
        if (is_dir($path)) {
            $entries = array_diff(scandir($path) ?: [], ['.', '..']);
            if ($entries !== []) {
                throw new InvalidArgumentException('Only empty folders can be deleted.');
            }
            if (!@rmdir($path)) {
                throw new RuntimeException('Folder could not be deleted.');
            }
            return;
        }
        if (!is_file($path) || !@unlink($path)) {
            throw new InvalidArgumentException('Media file could not be deleted.');
        }
        clearstatcache(true, $path);
    }

    public function upload(string $dir, UploadedFileInterface $file): void
    {
        if ($file->getError() !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('The upload failed.');
        }
        $size = $file->getSize() ?? 0;
        if ($this->maxSize > 0 && $size > $this->maxSize) {
            throw new InvalidArgumentException('The file is too large.');
        }
        $clientName = (string)$file->getClientFilename();
        $extension = strtolower(pathinfo($clientName, PATHINFO_EXTENSION));
        if (!in_array($extension, $this->extensions, true)) {
            throw new InvalidArgumentException('This file extension is not allowed.');
        }
        $base = preg_replace('/[^A-Za-z0-9_-]/', '-', pathinfo($clientName, PATHINFO_FILENAME)) ?: 'file';
        $name = trim($base, '-') . '.' . $extension;
        $target = $this->directory($dir) . '/' . $this->fileName($name);
        if (is_file($target)) {
            throw new InvalidArgumentException('A file with this name already exists.');
        }
        $file->moveTo($target);
        clearstatcache(true, $target);
    }

    private function directory(string $dir): string
    {
        $path = $this->root;
        if (trim($dir) !== '') {
            foreach (explode('/', trim($dir, '/')) as $segment) {
                if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $segment) !== 1) {
                    throw new InvalidArgumentException('Invalid directory path.');
                }
                $path .= '/' . $segment;
            }
        }
        $real = realpath($path);
        if ($real === false) {
            if ($path === $this->root) {
                return $this->root;
            }
            throw new InvalidArgumentException('Directory does not exist or is outside of the media root.');
        }
        if ($real !== $this->root && !str_starts_with($real, $this->root . '/')) {
            throw new InvalidArgumentException('Directory does not exist or is outside of the media root.');
        }
        return $real;
    }

    private function fileName(string $name): string
    {
        if ($name === '' || $name === '.' || $name === '..' || str_contains($name, '/') || str_contains($name, '\\')) {
            throw new InvalidArgumentException('Invalid file name.');
        }
        return $name;
    }
}
