<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use InvalidArgumentException;

use function filter_var;
use function password_get_info;
use function password_hash;
use function preg_match;
use function trim;

/**
 * Normalizes credentials and validates user form input.
 */
final class UserService
{
    /** @return array{password: string, language: string, firstName: string, lastName: string, avatar: string}|null */
    public static function credential(mixed $value): ?array
    {
        if (is_string($value)) {
            return password_get_info($value)['algo'] === null
                ? null
                : self::profile(['password' => $value, 'language' => '']);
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
        return self::profile([
            'password' => $password,
            'language' => $language,
            'firstName' => $value['firstName'] ?? '',
            'lastName' => $value['lastName'] ?? '',
            'avatar' => $value['avatar'] ?? '',
        ]);
    }

    /**
     * @param array<string, mixed> $value
     * @return array{password: string, language: string, firstName: string, lastName: string, avatar: string}
     */
    private static function profile(array $value): array
    {
        return [
            'password' => (string)$value['password'],
            'language' => (string)$value['language'],
            'firstName' => is_string($value['firstName'] ?? null) ? trim($value['firstName']) : '',
            'lastName' => is_string($value['lastName'] ?? null) ? trim($value['lastName']) : '',
            'avatar' => self::normalizeAvatar($value['avatar'] ?? ''),
        ];
    }

    public static function validateUsername(string $username): void
    {
        if ($username === '' || preg_match('/^[A-Za-z0-9_.-]+$/', $username) !== 1) {
            throw new InvalidArgumentException('Invalid user name.');
        }
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: string, 1: array{password: string, language: string, firstName: string, lastName: string, avatar: string}}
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
        return [$username, self::profile([
            'password' => $hash,
            'language' => $language,
            'firstName' => $body['firstName'] ?? '',
            'lastName' => $body['lastName'] ?? '',
            'avatar' => self::validateAvatar($body['avatar'] ?? ''),
        ])];
    }

    public static function validateAvatar(mixed $value): string
    {
        $avatar = self::normalizeAvatar($value);
        $raw = is_string($value) ? trim($value) : '';
        if ($raw !== '' && $avatar === '') {
            throw new InvalidArgumentException('Invalid avatar.');
        }
        return $avatar;
    }

    private static function normalizeAvatar(mixed $value): string
    {
        $avatar = is_string($value) ? trim($value) : '';
        if ($avatar === '') {
            return '';
        }
        if (preg_match('~^https?://~i', $avatar) === 1) {
            if (filter_var($avatar, FILTER_VALIDATE_URL) === false) {
                return '';
            }
            return preg_match('~[^A-Za-z0-9_\-./:?&=+%]~', $avatar) === 1 ? '' : $avatar;
        }
        if (preg_match('~^[A-Za-z0-9][A-Za-z0-9_\-./]*$~', $avatar) !== 1) {
            return '';
        }
        foreach (explode('/', $avatar) as $segment) {
            if ($segment === '' || $segment === '.' || $segment === '..') {
                return '';
            }
        }
        return $avatar;
    }
}
