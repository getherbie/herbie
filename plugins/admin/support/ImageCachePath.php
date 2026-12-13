<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use InvalidArgumentException;

/**
 * Validates and normalizes a web-relative image cache path.
 */
final class ImageCachePath
{
    public static function normalize(string $path): string
    {
        $path = str_replace('\\', '/', trim($path));
        $parts = [];
        foreach (explode('/', $path) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..' || preg_match('/^[A-Za-z0-9_.-]+$/', $part) !== 1) {
                throw new InvalidArgumentException('Invalid image cache path.');
            }
            $parts[] = $part;
        }
        if ($parts === []) {
            throw new InvalidArgumentException('Invalid image cache path.');
        }
        return implode('/', $parts);
    }
}
