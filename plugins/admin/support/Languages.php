<?php

declare(strict_types=1);

namespace herbie\plugins\admin\support;

/**
 * Supported UI languages, keyed by code with a native label.
 */
final class Languages
{
    /** @var array<string, string> */
    public const array SUPPORTED = [
        'de' => 'Deutsch',
        'en' => 'English',
        'it' => 'Italiano',
        'fr' => 'Français',
    ];

    /** @return array<string, string> */
    public static function all(): array
    {
        return self::SUPPORTED;
    }

    public static function isSupported(string $language): bool
    {
        return isset(self::SUPPORTED[$language]);
    }

    public static function label(string $language): string
    {
        return self::SUPPORTED[$language] ?? $language;
    }
}
