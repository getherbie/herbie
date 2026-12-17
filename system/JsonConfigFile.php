<?php

declare(strict_types=1);

namespace herbie;

use RuntimeException;

/**
 * Canonical JSON reading/writing for the site config data files under
 * site/config/data/. Data files are parsed, never executed.
 */
final class JsonConfigFile
{
    /**
     * @param null|callable(mixed): mixed $processor Applied to the decoded value.
     */
    public static function decode(string $content, ?callable $processor = null): mixed
    {
        if (str_starts_with($content, "\xEF\xBB\xBF")) {
            $content = substr($content, 3);
        }
        if (trim($content) === '') {
            $data = [];
        } else {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        }
        return $processor === null ? $data : $processor($data);
    }

    /**
     * @param null|callable(mixed): mixed $processor Applied to the decoded value.
     */
    public static function decodeFile(string $path, ?callable $processor = null): mixed
    {
        $content = @file_get_contents($path);
        if ($content === false) {
            throw new RuntimeException(sprintf('Config data file "%s" could not be read.', $path));
        }
        return self::decode($content, $processor);
    }

    /**
     * Canonical pretty-printed JSON with a trailing newline. $asMap writes
     * an empty PHP array as a JSON object ({}) instead of a JSON list ([]).
     */
    public static function encode(mixed $value, bool $asMap = false): string
    {
        if ($asMap && $value === []) {
            return "{}\n";
        }
        $json = json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
        if ($json === false) {
            throw new RuntimeException('Config data could not be encoded.');
        }
        return $json . "\n";
    }

    /**
     * Substitutes ${env:NAME} and ${env:NAME:-default} tokens in string
     * values recursively. Keys are left untouched.
     */
    public static function processEnvTokens(mixed $value): mixed
    {
        if (is_string($value)) {
            $result = preg_replace_callback(
                '/\$\{env:([A-Za-z_][A-Za-z0-9_]*)(?::-([^}]*))?\}/',
                static function (array $matches): string {
                    $env = getenv($matches[1]);
                    return $env === false ? ($matches[2] ?? '') : $env;
                },
                $value,
            );
            return $result ?? $value;
        }
        if (is_array($value)) {
            $processed = [];
            foreach ($value as $key => $item) {
                $processed[$key] = self::processEnvTokens($item);
            }
            return $processed;
        }
        return $value;
    }
}
