<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use InvalidArgumentException;

use function password_get_info;
use function password_hash;
use function preg_match;
use function trim;

/**
 * Normalizes credentials and validates user form input.
 */
final class UserService
{
    /** @return array{password: string, language: string}|null */
    public static function credential(mixed $value): ?array
    {
        if (is_string($value)) {
            return password_get_info($value)['algo'] === null
                ? null
                : ['password' => $value, 'language' => ''];
        }
        if (!is_array($value)) {
            return null;
        }
        $password = $value['password'] ?? null;
        if (!is_string($password) || password_get_info($password)['algo'] === null) {
            return null;
        }
        $language = $value['language'] ?? '';
        $language = is_string($language) ? trim($language) : '';
        if ($language !== '' && !Languages::isSupported($language)) {
            $language = '';
        }
        return ['password' => $password, 'language' => $language];
    }

    public static function validateUsername(string $username): void
    {
        if ($username === '' || preg_match('/^[A-Za-z0-9_.-]+$/', $username) !== 1) {
            throw new InvalidArgumentException('Invalid user name.');
        }
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: string, 1: array{password: string, language: string}}
     */
    public static function fromForm(array $body, string $existingHash = ''): array
    {
        $username = trim((string)($body['user'] ?? ''));
        self::validateUsername($username);
        $language = trim((string)($body['language'] ?? ''));
        if (!Languages::isSupported($language)) {
            throw new InvalidArgumentException('Unsupported language.');
        }
        $password = (string)($body['password'] ?? '');
        $confirm = (string)($body['confirmPassword'] ?? '');
        if ($password === '') {
            if ($existingHash === '') {
                throw new InvalidArgumentException('The new password must not be empty.');
            }
            $hash = $existingHash;
        } else {
            if ($password !== $confirm) {
                throw new InvalidArgumentException('The new passwords do not match.');
            }
            $hash = password_hash($password, PASSWORD_DEFAULT);
        }
        return [$username, ['password' => $hash, 'language' => $language]];
    }
}
