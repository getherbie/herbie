<?php

declare(strict_types=1);

namespace herbie\plugins\admin\media;

use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\support\ImageCachePath;
use herbie\plugins\admin\trash\TrashService;
use Imagine\Gd\Imagine;
use Imagine\Image\Box;
use Imagine\Image\ImageInterface;
use InvalidArgumentException;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Throwable;

use function herbie\str_trailing_slash;

final class MediaService
{
    private const array THUMBNAIL_EXTENSIONS = ['avif', 'gif', 'jpeg', 'jpg', 'png', 'webp'];

    private const array IMAGE_EXTENSIONS = ['avif', 'gif', 'jpeg', 'jpg', 'png', 'svg', 'webp'];

    private const int THUMBNAIL_SIZE = 96;

    private const string THUMBNAIL_SUFFIX = '-admin-media-thumb';

    private const string DEFAULT_IMAGE_CACHE_PATH = 'cache/imagine';

    private string $root;

    /** @var string[] */
    private array $extensions;

    private int $maxSize;

    public function __construct(
        private readonly Alias $alias,
        private readonly Config $config,
        private readonly TrashService $safety,
        private readonly int $mediaBackupKeep = 2,
    ) {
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

    /**
     * Returns the public URL of a generated thumbnail, or an empty string when
     * no thumbnail can be created (non-image, SVG, missing Imagine or failure).
     */
    public function thumbnailUrl(string $path): string
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (
            $path === ''
            || !in_array($extension, self::THUMBNAIL_EXTENSIONS, true)
            || !class_exists(Imagine::class)
        ) {
            return '';
        }

        try {
            $source = $this->filePath($path);
            $cachePath = $this->imageCachePath();
            $cacheRelative = 'media/' . $this->thumbnailCacheName($path);
            $cacheFile = $this->alias->get('@web/' . $cachePath) . '/' . $cacheRelative;
            if (!is_file($cacheFile) || filemtime($cacheFile) < filemtime($source)) {
                $this->createThumbnail($source, $cacheFile);
            }
            return str_trailing_slash($this->config->getAsString('urls.web'))
                . $this->encodeUrlPath($cachePath . '/' . $cacheRelative);
        } catch (Throwable) {
            return '';
        }
    }

    /**
     * Returns the media-relative paths of all image files in all folders,
     * sorted by path.
     *
     * @return array<int, string>
     */
    public function imageFiles(): array
    {
        return array_column($this->imageFileEntries(), 'path');
    }

    /**
     * Same files as imageFiles(), but each entry also carries the file
     * size in bytes (for picker info lines), sorted by path.
     *
     * @return array<int, array{path: string, size: int}>
     */
    public function imageFileEntries(): array
    {
        $images = [];
        $this->collectFileEntries('', $images, self::IMAGE_EXTENSIONS);
        usort($images, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        return $images;
    }

    /**
     * All media files below the media root, each entry carrying the
     * file size in bytes (for picker info lines), sorted by path.
     *
     * @return array<int, array{path: string, size: int}>
     */
    public function allFileEntries(): array
    {
        $files = [];
        $this->collectFileEntries('', $files, null);
        usort($files, static fn(array $a, array $b): int => strcmp($a['path'], $b['path']));
        return $files;
    }

    /**
     * Recursively collects file entries below $dir, skipping symlinked
     * folders. When $extensions is given, only files with one of those
     * extensions are included.
     *
     * @param array<int, array{path: string, size: int}> $entries
     * @param array<int, string>|null $extensions
     */
    private function collectFileEntries(string $dir, array &$entries, ?array $extensions): void
    {
        $listing = $this->all($dir);
        foreach ($listing['dirs'] as $subdir) {
            if (is_link($this->directory($dir) . '/' . $subdir)) {
                continue;
            }
            $this->collectFileEntries($dir === '' ? $subdir : $dir . '/' . $subdir, $entries, $extensions);
        }
        foreach ($listing['files'] as $file) {
            if ($extensions !== null && !in_array(strtolower(pathinfo($file['name'], PATHINFO_EXTENSION)), $extensions, true)) {
                continue;
            }
            $entries[] = [
                'path' => $dir === '' ? $file['name'] : $dir . '/' . $file['name'],
                'size' => $file['size'],
            ];
        }
    }

    /**
     * Returns the pages and data files that reference the given media file
     * or folder (by media-relative path or, for files, by file name), as
     * display paths such as `@page/section/team.md` or `@site/data/menu.yml`.
     *
     * @return array<int, string>
     */
    public function references(string $path): array
    {
        $needles = $this->referenceNeedles($path);
        $found = [];
        foreach ($this->referenceSources() as [$display, $content]) {
            foreach ($needles as $needle) {
                if (str_contains($content, $needle)) {
                    $found[] = $display;
                    break;
                }
            }
        }
        sort($found);

        return array_values(array_unique($found));
    }

    /**
     * Reference counts for many media paths in one pass over all pages
     * and data files (for list views; semantics as in references()).
     *
     * @param array<int, string> $paths Media-relative paths
     * @return array<string, int> Count per normalized path
     */
    public function referenceCounts(array $paths): array
    {
        $counts = [];
        $needlesByPath = [];
        foreach ($paths as $path) {
            $normalized = trim(str_replace('\\', '/', (string)$path), '/');
            if ($normalized === '' || isset($counts[$normalized])) {
                continue;
            }
            $counts[$normalized] = 0;
            $needlesByPath[$normalized] = $this->referenceNeedles($normalized);
        }
        if ($needlesByPath === []) {
            return [];
        }
        foreach ($this->referenceSources() as [, $content]) {
            foreach ($needlesByPath as $path => $needles) {
                foreach ($needles as $needle) {
                    if (str_contains($content, $needle)) {
                        $counts[$path]++;
                        break;
                    }
                }
            }
        }
        return $counts;
    }

    /** @return array<int, string> */
    private function referenceNeedles(string $path): array
    {
        $path = trim(str_replace('\\', '/', $path), '/');
        $dir = dirname($path);
        $name = $this->fileName(basename($path));
        $baseDir = $this->directory($dir === '.' ? '' : $dir);
        $relative = ($dir === '.' ? '' : $dir . '/') . $name;

        $needles = [$relative];
        if (!is_dir($baseDir . '/' . $name)) {
            $needles[] = $name;
        }
        return $needles;
    }

    /** @return array<int, array{0: string, 1: string}> Display path and normalized content of files that may reference media */
    private function referenceSources(): array
    {
        $sources = [];
        $this->collectReferenceSources($this->alias->get('@site/pages'), 'page', $this->pageExtensions(), true, $sources);
        $this->collectReferenceSources($this->alias->get('@site/data'), 'data', ['yml', 'yaml', 'json'], false, $sources);
        return $sources;
    }

    /** @return array<int, string> */
    private function pageExtensions(): array
    {
        // Page file extensions come from the global fileExtensions.pages
        // setting (see config/defaults.php); fall back to the usual page
        // formats when a minimal config does not define it. Twig partials
        // under pages/ may embed media too, so always include twig.
        $configured = $this->config->getAsString('fileExtensions.pages');
        $extensions = array_values(array_filter(array_map(
            static fn(string $extension): string => strtolower(trim($extension)),
            explode(',', $configured),
        )));
        if ($extensions === []) {
            $extensions = ['md', 'markdown', 'mdown', 'textile', 'rst', 'html', 'htm', 'twig', 'txt'];
        } elseif (!in_array('twig', $extensions, true)) {
            $extensions[] = 'twig';
        }
        return $extensions;
    }

    /**
     * @param array<int, string> $extensions
     * @param array<int, array{0: string, 1: string}> $sources
     */
    private function collectReferenceSources(string $root, string $kind, array $extensions, bool $recursive, array &$sources): void
    {
        $root = rtrim($root, '/');
        if (!is_dir($root)) {
            return;
        }

        $stack = [$root];
        while ($stack !== []) {
            $current = array_pop($stack);
            foreach (scandir($current) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $current . '/' . $entry;
                if (is_link($path)) {
                    continue;
                }
                if (is_dir($path)) {
                    if ($recursive && !str_starts_with($entry, '.')) {
                        $stack[] = $path;
                    }
                    continue;
                }
                if (!is_file($path)) {
                    continue;
                }
                $extension = strtolower(pathinfo($entry, PATHINFO_EXTENSION));
                if (!in_array($extension, $extensions, true)) {
                    continue;
                }
                $size = @filesize($path);
                if ($size === false || $size > 2_000_000) {
                    continue;
                }
                $content = @file_get_contents($path);
                if ($content === false) {
                    continue;
                }
                $sources[] = [
                    $kind === 'page'
                        ? '@page/' . substr($path, strlen($root) + 1)
                        : '@site/data/' . $entry,
                    str_replace('\\', '/', $content),
                ];
            }
        }
    }


    /** @return array{files: int, folders: int} */
    public function counts(): array
    {
        return $this->countDirectory('');
    }

    /** @return array<int, array{name: string, modified: int}> */
    public function recent(int $limit): array
    {
        if ($limit <= 0) {
            return [];
        }
        $files = [];
        $this->collectRecent('', $files);
        usort($files, static fn(array $a, array $b): int => $b['modified'] <=> $a['modified'] ?: strcmp($a['name'], $b['name']));

        return array_slice($files, 0, $limit);
    }

    /** @param array<int, array{name: string, modified: int}> $files */
    private function collectRecent(string $dir, array &$files): void
    {
        $base = $this->directory($dir);
        foreach (scandir($base) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..' || str_starts_with($entry, '_') || str_starts_with($entry, '.')) {
                continue;
            }
            $path = $base . '/' . $entry;
            if (is_link($path)) {
                continue;
            }
            $child = $dir === '' ? $entry : $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->collectRecent($child, $files);
            } elseif (is_file($path)) {
                $files[] = ['name' => $child, 'modified' => (int)filemtime($path)];
            }
        }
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

    public function delete(string $dir, string $name, string $by = ''): void
    {
        $path = $this->directory($dir) . '/' . $this->fileName($name);
        if (!is_link($path)) {
            $prefix = trim(str_replace('\\', '/', $dir), '/');
            $relative = $prefix === '' ? $name : $prefix . '/' . $name;
            $this->safety->trash('@media/' . $relative, 'media', $by);
        }
        if (is_dir($path) && !is_link($path)) {
            if (!$this->removeDirectory($path)) {
                throw new RuntimeException('Folder could not be deleted.');
            }
            clearstatcache(true, $path);
            return;
        }
        if ((!is_file($path) && !is_link($path)) || !@unlink($path)) {
            throw new InvalidArgumentException('Media file could not be deleted.');
        }
        clearstatcache(true, $path);
    }

    /**
     * Renames or moves a file or folder to a new media-relative target path
     * (for example "pics/neu.jpg"). The target folder must already exist.
     * Returns the normalized target path.
     */
    public function move(string $dir, string $name, string $target): string
    {
        $source = $this->directory($dir) . '/' . $this->fileName($name);
        $isDir = is_dir($source);
        if (!$isDir && !is_file($source)) {
            throw new InvalidArgumentException('Invalid file name.');
        }

        $target = trim(str_replace('\\', '/', trim($target)), '/');
        if ($target === '') {
            throw new InvalidArgumentException('Invalid directory path.');
        }
        $parts = explode('/', $target);
        $targetName = (string)array_pop($parts);
        $targetDir = implode('/', $parts);

        if ($isDir) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $targetName) !== 1) {
                throw new InvalidArgumentException('Invalid folder name.');
            }
        } else {
            $this->fileName($targetName);
            if (str_starts_with($targetName, '.')) {
                throw new InvalidArgumentException('Invalid file name.');
            }
            $extension = strtolower(pathinfo($targetName, PATHINFO_EXTENSION));
            $sourceExtension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
            // Renaming or moving a file without changing its extension is always
            // allowed; the upload whitelist only applies to a new extension.
            if ($extension !== $sourceExtension && !in_array($extension, $this->extensions, true)) {
                throw new InvalidArgumentException('This file extension is not allowed.');
            }
        }

        $destination = $this->directory($targetDir) . '/' . $targetName;
        if ($isDir && ($destination === $source || str_starts_with($destination, $source . '/'))) {
            throw new InvalidArgumentException('Invalid directory path.');
        }
        if (file_exists($destination) || is_link($destination)) {
            throw new InvalidArgumentException('This name is already in use.');
        }
        if (!@rename($source, $destination)) {
            throw new RuntimeException('Media item could not be moved.');
        }
        clearstatcache(true, $source);
        clearstatcache(true, $destination);
        return $targetDir === '' ? $targetName : $targetDir . '/' . $targetName;
    }

    /**
     * Renames a file or folder within its directory. Returns the new name.
     */
    public function rename(string $dir, string $name, string $newName): string
    {
        $newName = trim(str_replace('\\', '/', trim($newName)), '/');
        if ($newName === '' || str_contains($newName, '/')) {
            throw new InvalidArgumentException('Invalid file name.');
        }
        $prefix = trim(str_replace('\\', '/', trim($dir)), '/');
        $this->move($dir, $name, ($prefix === '' ? '' : $prefix . '/') . $newName);
        return $newName;
    }

    /**
     * Copies a file or folder (recursively) to a new name in an existing
     * target directory. Returns the normalized target path.
     */
    public function copy(string $dir, string $name, string $targetDir, string $targetName): string
    {
        $source = $this->directory($dir) . '/' . $this->fileName($name);
        // A top-level symlink must not be followed out of the media root
        // (nested symlinks are skipped by copyDirectory()).
        if (is_link($source)) {
            throw new InvalidArgumentException('Invalid file name.');
        }
        $isDir = is_dir($source);
        if (!$isDir && !is_file($source)) {
            throw new InvalidArgumentException('Invalid file name.');
        }
        if ($isDir) {
            if (preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $targetName) !== 1) {
                throw new InvalidArgumentException('Invalid folder name.');
            }
        } else {
            $this->fileName($targetName);
            if (str_starts_with($targetName, '.')) {
                throw new InvalidArgumentException('Invalid file name.');
            }
            $extension = strtolower(pathinfo($targetName, PATHINFO_EXTENSION));
            $sourceExtension = strtolower(pathinfo($source, PATHINFO_EXTENSION));
            if ($extension !== $sourceExtension && !in_array($extension, $this->extensions, true)) {
                throw new InvalidArgumentException('This file extension is not allowed.');
            }
        }
        $targetDir = trim(str_replace('\\', '/', trim($targetDir)), '/');
        $destination = $this->directory($targetDir) . '/' . $targetName;
        if ($isDir && ($destination === $source || str_starts_with($destination, $source . '/'))) {
            throw new InvalidArgumentException('Invalid directory path.');
        }
        if (file_exists($destination) || is_link($destination)) {
            throw new InvalidArgumentException('This name is already in use.');
        }
        $copied = $isDir
            ? @mkdir($destination, 0755, true) && $this->copyDirectory($source, $destination)
            : @copy($source, $destination);
        if (!$copied) {
            if ($isDir && is_dir($destination)) {
                $this->removeDirectory($destination);
            }
            throw new RuntimeException('Media item could not be copied.');
        }
        clearstatcache(true, $destination);
        return $targetDir === '' ? $targetName : $targetDir . '/' . $targetName;
    }

    private function copyDirectory(string $source, string $destination): bool
    {
        foreach (scandir($source) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $from = $source . '/' . $entry;
            $to = $destination . '/' . $entry;
            if (is_link($from)) {
                continue;
            }
            $copied = is_dir($from)
                ? (@mkdir($to, 0755, true) && $this->copyDirectory($from, $to))
                : @copy($from, $to);
            if (!$copied) {
                return false;
            }
        }
        return true;
    }

    private function removeDirectory(string $dir): bool
    {
        $removed = true;
        foreach (scandir($dir) ?: [] as $entry) {
            if ($entry === '.' || $entry === '..') {
                continue;
            }
            $path = $dir . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $removed = $this->removeDirectory($path) && $removed;
            } else {
                $removed = @unlink($path) && $removed;
            }
        }
        return @rmdir($dir) && $removed;
    }

    public function upload(string $dir, UploadedFileInterface $file, bool $overwrite = false, string $by = ''): string
    {
        if ($file->getError() === UPLOAD_ERR_INI_SIZE) {
            throw new InvalidArgumentException('The file is too large.');
        }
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
        if (is_file($target) && !$overwrite) {
            throw new InvalidArgumentException('A file with this name already exists.');
        }
        if ($overwrite && is_file($target)) {
            $prefix = trim(str_replace('\\', '/', $dir), '/');
            $relative = $prefix === '' ? $name : $prefix . '/' . $name;
            $this->safety->backup($target, 'media', $relative, $by, $this->mediaBackupKeep);
        }
        $file->moveTo($target);
        clearstatcache(true, $target);
        return $name;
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

    private function filePath(string $path): string
    {
        $dir = dirname($path);
        $base = $this->directory($dir === '.' ? '' : $dir);
        $file = realpath($base . '/' . $this->fileName(basename($path)));
        if (
            $file === false
            || !is_file($file)
            || !str_starts_with($file, $this->root . '/')
        ) {
            throw new InvalidArgumentException('File does not exist or is outside of the media root.');
        }
        return $file;
    }

    private function createThumbnail(string $source, string $target): void
    {
        $thumbnail = (new Imagine())
            ->open($source)
            ->thumbnail(
                new Box(self::THUMBNAIL_SIZE, self::THUMBNAIL_SIZE),
                ImageInterface::THUMBNAIL_OUTBOUND,
            );
        $directory = dirname($target);
        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new RuntimeException('Thumbnail cache directory could not be created.');
        }
        $thumbnail->save($target, ['png_compression_level' => 9]);
    }

    private function imageCachePath(): string
    {
        return ImageCachePath::normalize($this->config->getAsString(
            'plugins.imagine.cachePath',
            self::DEFAULT_IMAGE_CACHE_PATH,
        ));
    }

    private function thumbnailCacheName(string $path): string
    {
        $info = pathinfo($path);
        $dirname = ($info['dirname'] ?? '.') !== '.' ? $info['dirname'] . '/' : '';
        $extension = strtolower((string)($info['extension'] ?? ''));
        return $dirname . $info['filename']
            . ($extension !== '' ? '-' . $extension : '')
            . self::THUMBNAIL_SUFFIX . '.png';
    }

    private function encodeUrlPath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }
}
