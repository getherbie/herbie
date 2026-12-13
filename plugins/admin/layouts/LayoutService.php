<?php

declare(strict_types=1);

namespace herbie\plugins\admin\layouts;

use herbie\Alias;
use herbie\Config;
use InvalidArgumentException;

/**
 * Validates layout definitions against the files in the active theme.
 */
final class LayoutService
{
    public function __construct(
        private readonly Alias $alias,
        private readonly Config $config,
    ) {}

    public function exists(string $file): bool
    {
        foreach ($this->themePaths() as $path) {
            if (is_file($path . '/' . $file)) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $row
     * @return array{0: string, 1: array<string, mixed>}
     */
    public function layout(array $row): array
    {
        $file = trim((string)($row['file'] ?? ''));
        $extension = trim($this->config->getAsString('fileExtensions.layouts'));
        $valid = $extension === ''
            ? preg_match('/^[A-Za-z0-9_-]+(?:\.[A-Za-z0-9_-]+)*$/', $file) === 1
            : preg_match('/^[A-Za-z0-9_-]+\.' . preg_quote($extension, '/') . '$/', $file) === 1;
        if (!$valid) {
            throw new InvalidArgumentException('Invalid layout file name.');
        }
        if (!$this->exists($file)) {
            throw new InvalidArgumentException('Layout file not found.');
        }
        return [$file, ['segments' => $this->segments($row['segments'] ?? [])]];
    }

    /**
     * @param mixed $posted
     * @return array<string, string>
     */
    private function segments(mixed $posted): array
    {
        $rows = is_array($posted) ? array_values($posted) : [];
        if ($rows === []) {
            throw new InvalidArgumentException('Invalid layout segment.');
        }
        $segments = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                throw new InvalidArgumentException('Invalid layout segment.');
            }
            $key = trim((string)($row['key'] ?? ''));
            $label = trim((string)($row['label'] ?? ''));
            if ($label === '' || ($key !== '' && preg_match('/^[A-Za-z0-9_-]+$/', $key) !== 1)) {
                throw new InvalidArgumentException('Invalid layout segment.');
            }
            if (array_key_exists($key, $segments)) {
                throw new InvalidArgumentException('Invalid layout segment.');
            }
            $segments[$key] = $label;
        }
        if (!array_key_exists('', $segments)) {
            $segments = ['' => 'Content'] + $segments;
        }
        return $segments;
    }

    /** @return array<int, string> */
    private function themePaths(): array
    {
        $paths = [];
        try {
            $paths[] = rtrim($this->alias->get('@theme'), '/');
        } catch (InvalidArgumentException) {
            // A missing alias simply means no layout file can be found.
        }
        $theme = trim($this->config->getAsString('theme'));
        $parent = trim($this->config->getAsString('themeParent'));
        $base = trim($this->config->getAsString('paths.themes'));
        if ($parent !== '' && $parent !== $theme && $base !== '') {
            $paths[] = rtrim($base, '/') . '/' . $parent;
        }
        return array_values(array_unique($paths));
    }
}
