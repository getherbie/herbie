<?php

declare(strict_types=1);

namespace herbie;

use RuntimeException;
use Throwable;

/**
 * Loads the admin-managed site config sections from the JSON files under
 * site/config/data/. Those files are the only source for the managed
 * sections: copies still present in site/config/main.php are ignored
 * (user credentials are the exception and stay in main.php). Outside
 * the debug mode the assembled sections are cached as a PHP file in
 * the system cache directory; the cache is invalidated by a
 * fingerprint over the source files and explicitly after admin writes.
 */
final class SiteConfigDataLoader
{
    private const int CACHE_VERSION = 1;

    /** plugins.admin section => entity subdirectory under config/data/. */
    private const array ENTITY_DIRS = [
        'pageFields' => 'page-fields',
        'layouts' => null,
        'pageTypes' => 'page-types',
        'contentTypes' => null,
        'dataSchemas' => 'schemas',
    ];

    /** Entity key patterns per section (same rules as the admin services). */
    private const array ENTITY_PATTERNS = [
        'pageFields' => '/^[a-z][a-z0-9_]*$/',
        'pageTypes' => '/^[a-z][a-z0-9_-]*$/',
        'dataSchemas' => '/^[a-z0-9][a-z0-9_-]*$/',
    ];

    /** plugins.admin section => single section file under config/data/. User credentials stay in main.php (secret area). */
    private const array SECTION_FILES = [
        'layouts' => 'layouts.json',
        'contentTypes' => 'content-types.json',
        'roles' => 'roles.json',
    ];

    /** @var list<string> */
    private array $errors = [];

    /** @var null|callable(mixed): mixed */
    private $processor;

    /** @param null|callable(mixed): mixed $processor */
    public function __construct(
        private readonly string $sitePath,
        private readonly ?string $cacheFile = null,
        private readonly bool $debug = false,
        ?callable $processor = null,
    ) {
        $this->processor = $processor;
    }

    public static function cachePathFor(string $sitePath): string
    {
        return rtrim($sitePath, '/') . '/runtime/cache/system/site-config.php';
    }

    public static function invalidateCacheFor(string $sitePath): void
    {
        $cacheFile = self::cachePathFor($sitePath);
        if (is_file($cacheFile)) {
            @unlink($cacheFile);
            clearstatcache(true, $cacheFile);
        }
    }

    /** @return list<string> Files that were ignored or failed to parse. */
    public function errors(): array
    {
        return $this->errors;
    }

    /**
     * Applies the JSON-managed sections to the user config (array from
     * the slim main.php). Managed sections still present in main.php
     * are removed first: the JSON files are their only source. User
     * credentials are not managed here and stay untouched in main.php.
     *
     * @param array<string, mixed> $userConfig
     * @return array<string, mixed>
     */
    public function apply(array $userConfig): array
    {
        $payload = $this->load();
        $sections = $payload['data'];
        $present = $payload['present'];

        unset($userConfig['redirects']);
        if (!empty($present['redirects'])) {
            $userConfig['redirects'] = $sections['redirects'] ?? [];
        }
        $adminSections = array_unique(array_merge(array_keys(self::SECTION_FILES), array_keys(self::ENTITY_DIRS)));
        foreach ($adminSections as $section) {
            unset($userConfig['plugins']['admin'][$section]);
            if (empty($present[$section])) {
                continue;
            }
            if (!isset($userConfig['plugins']) || !is_array($userConfig['plugins'])) {
                $userConfig['plugins'] = [];
            }
            if (!isset($userConfig['plugins']['admin']) || !is_array($userConfig['plugins']['admin'])) {
                $userConfig['plugins']['admin'] = [];
            }
            $userConfig['plugins']['admin'][$section] = $sections[$section] ?? [];
        }
        return $userConfig;
    }

    /**
     * @return array{data: array<string, mixed>, present: array<string, bool>}
     */
    public function load(): array
    {
        $fingerprint = $this->fingerprint();
        if ($fingerprint !== null && $this->cacheFile !== null && !$this->debug) {
            $payload = $this->readCache($fingerprint);
            if ($payload !== null) {
                return $payload;
            }
        }
        $payload = $this->build();
        if ($fingerprint !== null && $this->cacheFile !== null && !$this->debug) {
            $this->writeCache($fingerprint, $payload);
        }
        return $payload;
    }

    public function invalidateCache(): void
    {
        if ($this->cacheFile !== null && is_file($this->cacheFile)) {
            @unlink($this->cacheFile);
            clearstatcache(true, $this->cacheFile);
        }
    }

    /** Relative path of the config data directory below the site path. */
    public function dataDirectory(): string
    {
        return rtrim($this->sitePath, '/') . '/config/data';
    }

    /**
     * @return array{data: array<string, mixed>, present: array<string, bool>}
     */
    private function build(): array
    {
        $data = [];
        $present = [];

        $redirects = $this->loadSectionFile('redirects', $this->dataDirectory() . '/redirects.json', $present);
        if ($redirects !== null) {
            $data['redirects'] = $redirects;
        }

        foreach (self::SECTION_FILES as $section => $file) {
            $value = $this->loadSectionFile($section, $this->dataDirectory() . '/' . $file, $present);
            if ($value !== null) {
                $data[$section] = $value;
            }
        }

        foreach (self::ENTITY_DIRS as $section => $subdir) {
            if ($subdir === null) {
                continue;
            }
            $value = $this->loadEntityDirectory($section, $this->dataDirectory() . '/' . $subdir, $present);
            if ($value !== null) {
                $data[$section] = $value;
            }
        }

        $data['redirects'] ??= [];
        return ['data' => $data, 'present' => $present];
    }

    /**
     * @param array<string, bool> $present Set by reference.
     */
    private function loadSectionFile(string $section, string $path, array &$present): ?array
    {
        if (!is_file($path)) {
            return null;
        }
        $present[$section] = true;
        try {
            $value = JsonConfigFile::decodeFile($path, fn(mixed $data): mixed => $this->process($data));
        } catch (Throwable $e) {
            $this->fail(sprintf('Invalid config data file "%s": %s', $path, $e->getMessage()));
            return [];
        }
        if (!is_array($value)) {
            $this->fail(sprintf('Invalid config data file "%s": top level must be a JSON object.', $path));
            return [];
        }
        return $value;
    }

    /**
     * @param array<string, bool> $present Set by reference.
     */
    private function loadEntityDirectory(string $section, string $dir, array &$present): ?array
    {
        if (!is_dir($dir)) {
            return null;
        }
        $pattern = self::ENTITY_PATTERNS[$section];
        $entries = [];
        foreach ($this->entityFiles($dir) as $file) {
            $key = substr($file, 0, -strlen('.json'));
            if (preg_match($pattern, $key) !== 1) {
                $this->errors[] = sprintf('Ignored config data file "%s/%s": invalid entity name.', $dir, $file);
                continue;
            }
            $path = $dir . '/' . $file;
            try {
                $value = JsonConfigFile::decodeFile($path, fn(mixed $data): mixed => $this->process($data));
            } catch (Throwable $e) {
                $this->fail(sprintf('Invalid config data file "%s": %s', $path, $e->getMessage()));
                continue;
            }
            if (!is_array($value)) {
                $this->fail(sprintf('Invalid config data file "%s": top level must be a JSON object.', $path));
                continue;
            }
            $entries[$key] = $section === 'dataSchemas' ? ['config' => $value] : $value;
        }
        if ($entries === []) {
            return null;
        }
        $present[$section] = true;
        return $entries;
    }

    private function fail(string $message): void
    {
        $this->errors[] = $message;
        if ($this->debug) {
            throw new RuntimeException($message);
        }
        error_log($message);
    }

    private function process(mixed $data): mixed
    {
        if ($this->processor !== null && is_array($data)) {
            $data = ($this->processor)($data);
        }
        return JsonConfigFile::processEnvTokens($data);
    }

    /** @return list<string> Basenames of *.json files, byte-sorted. */
    private function entityFiles(string $dir): array
    {
        $files = [];
        foreach (glob($dir . '/*.json') ?: [] as $path) {
            $file = basename($path);
            if (str_starts_with($file, '.') || !is_file($path)) {
                continue;
            }
            $files[] = $file;
        }
        sort($files, SORT_STRING);
        return $files;
    }

    private function fingerprint(): ?string
    {
        $dir = $this->dataDirectory();
        if (!is_dir($dir)) {
            return null;
        }
        $sources = [];
        $candidates = [$dir . '/redirects.json'];
        foreach (self::SECTION_FILES as $file) {
            $candidates[] = $dir . '/' . $file;
        }
        foreach (self::ENTITY_DIRS as $section => $subdir) {
            if ($subdir === null) {
                continue;
            }
            $entityDir = $dir . '/' . $subdir;
            if (is_dir($entityDir)) {
                foreach ($this->entityFiles($entityDir) as $file) {
                    $candidates[] = $entityDir . '/' . $file;
                }
            }
        }
        $parts = ['v' . self::CACHE_VERSION];
        foreach ($candidates as $path) {
            if (!is_file($path)) {
                continue;
            }
            clearstatcache(true, $path);
            $parts[] = $path . '|' . (int)@filesize($path) . '|' . (int)@filemtime($path);
        }
        return hash('sha256', implode("\n", $parts));
    }

    /**
     * @return array{data: array<string, mixed>, present: array<string, bool>}|null
     */
    private function readCache(string $fingerprint): ?array
    {
        if ($this->cacheFile === null || !is_file($this->cacheFile)) {
            return null;
        }
        try {
            $cached = @include $this->cacheFile;
        } catch (Throwable) {
            return null;
        }
        if (!is_array($cached) || ($cached['fingerprint'] ?? null) !== $fingerprint || !is_array($cached['payload'] ?? null)) {
            return null;
        }
        $payload = $cached['payload'];
        if (!is_array($payload['data'] ?? null) || !is_array($payload['present'] ?? null)) {
            return null;
        }
        $data = [];
        foreach ($payload['data'] as $key => $value) {
            if (is_string($key)) {
                $data[$key] = $value;
            }
        }
        $present = [];
        foreach ($payload['present'] as $key => $value) {
            if (is_string($key) && is_bool($value)) {
                $present[$key] = $value;
            }
        }
        return ['data' => $data, 'present' => $present];
    }

    /**
     * @param array{data: array<string, mixed>, present: array<string, bool>} $payload
     */
    private function writeCache(string $fingerprint, array $payload): void
    {
        if ($this->cacheFile === null) {
            return;
        }
        try {
            $dir = dirname($this->cacheFile);
            if (!is_dir($dir) && !@mkdir($dir, 0755, true) && !is_dir($dir)) {
                return;
            }
            $code = '<?php return ' . var_export(['fingerprint' => $fingerprint, 'payload' => $payload], true) . ";\n";
            $tmp = @tempnam($dir, '.herbie-site-config-');
            if ($tmp === false || @file_put_contents($tmp, $code) === false) {
                return;
            }
            @chmod($tmp, 0644);
            if (!@rename($tmp, $this->cacheFile)) {
                @unlink($tmp);
            }
        } catch (Throwable) {
            // A missing cache is not an error: the next request parses JSON.
        }
    }
}
