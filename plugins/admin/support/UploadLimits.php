<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

use herbie\plugins\admin\media\MediaService;

use herbie\Config;
use Psr\Http\Message\ServerRequestInterface;

final class UploadLimits
{
    public function __construct(
        private readonly Config $config,
    ) {}

    public function exceedsPostSizeLimit(ServerRequestInterface $request): bool
    {
        $length = $request->getHeaderLine('Content-Length');
        if ($length === '' || !ctype_digit($length)) {
            return false;
        }
        return (int)$length > self::parseIniSize((string)ini_get('post_max_size'));
    }

    /**
     * Effective per-file upload limit in bytes: the smallest of the app
     * limit (when enabled) and the PHP ini limits, as enforced by
     * MediaService::upload() plus the SAPI layer above it.
     */
    public function maxSize(): int
    {
        $limits = [
            self::parseIniSize((string)ini_get('upload_max_filesize')),
            self::parseIniSize((string)ini_get('post_max_size')),
        ];
        $appLimit = $this->config->getAsInt('plugins.admin.mediaMaxSize');
        if ($appLimit > 0) {
            $limits[] = $appLimit;
        }
        return min($limits);
    }

    /**
     * Total request limit (post_max_size) in bytes for multi-file
     * uploads, or 0 when unlimited.
     */
    public function postMaxSize(): int
    {
        $size = self::parseIniSize((string)ini_get('post_max_size'));
        return $size === PHP_INT_MAX ? 0 : $size;
    }

    public static function parseIniSize(string $value): int
    {
        $value = trim($value);
        $bytes = (int)$value;
        if ($bytes <= 0) {
            return PHP_INT_MAX;
        }
        $factor = match (strtolower(substr($value, -1))) {
            'g' => 1024 * 1024 * 1024,
            'm' => 1024 * 1024,
            'k' => 1024,
            default => 1,
        };
        if ($bytes > intdiv(PHP_INT_MAX, $factor)) {
            return PHP_INT_MAX;
        }
        return $bytes * $factor;
    }
}
