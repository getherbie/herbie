<?php

declare(strict_types=1);

namespace herbie\plugins\admin;

use RuntimeException;

use function bin2hex;
use function hash_equals;
use function is_int;
use function is_string;
use function password_verify;
use function random_bytes;
use function session_destroy;
use function session_get_cookie_params;
use function session_name;
use function session_regenerate_id;
use function session_set_cookie_params;
use function session_start;
use function session_status;
use function setcookie;
use function time;

/**
 * Small native session handler: login state, timeout and per-session CSRF token.
 */
final class Session
{
    private const string NAME = 'herbie_admin';

    private bool $started = false;
    private readonly string $defaultLanguage;
    /** @var array<string, array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string}> */
    private readonly array $credentials;
    /** @var array<string, array<string, mixed>> */
    private readonly array $roles;

    /**
     * @param array<string, mixed> $credentials
     * @param array<string, array<string, mixed>> $roles
     */
    public function __construct(
        array $credentials,
        private readonly int $timeout = 1800,
        string $defaultLanguage = 'de',
        array $roles = [],
    ) {
        if ($credentials === []) {
            throw new RuntimeException('Admin: configure plugins.admin.credentials.');
        }
        $this->roles = $roles === [] ? RoleService::defaults()['roles'] : RoleService::normalize($roles);
        $normalized = [];
        foreach ($credentials as $username => $credential) {
            $user = UserService::credential($credential, $this->roles);
            if ($user === null) {
                throw new RuntimeException('Admin: plugins.admin.credentials must contain valid password_hash() values and roles.');
            }
            $normalized[(string)$username] = $user;
        }
        $this->credentials = $normalized;
        $this->defaultLanguage = Languages::isSupported($defaultLanguage) ? $defaultLanguage : 'de';
    }

    public function hasSessionCookie(): bool
    {
        return isset($_COOKIE[self::NAME]) && is_string($_COOKIE[self::NAME]);
    }

    public function start(): void
    {
        if ($this->started || session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;
            return;
        }

        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        ]);
        session_start();
        $this->started = true;

        if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        $this->checkTimeout();
    }

    private function checkTimeout(): void
    {
        $last = $_SESSION['lastActivity'] ?? 0;
        if (is_int($last) && $last > 0 && time() - $last > $this->timeout) {
            $this->clear();
            $this->start();
            return;
        }
        $_SESSION['lastActivity'] = time();
    }

    public function isLoggedIn(): bool
    {
        $this->start();
        return isset($_SESSION['user']) && is_string($_SESSION['user']);
    }

    public function user(): string
    {
        $this->start();
        return is_string($_SESSION['user'] ?? null) ? $_SESSION['user'] : '';
    }

    /** @return array{password: string, language: string, firstName: string, lastName: string, avatar: string, role: string} */
    public function profile(): array
    {
        $this->start();
        $username = is_string($_SESSION['user'] ?? null) ? $_SESSION['user'] : '';
        return $this->credentials[$username] ?? [
            'password' => '',
            'language' => $this->language(),
            'firstName' => '',
            'lastName' => '',
            'avatar' => '',
            'role' => RoleService::LEGACY_ROLE,
        ];
    }

    public function role(): string
    {
        return $this->profile()['role'];
    }

    public function can(string $permission): bool
    {
        return RoleService::can($this->roles, $this->role(), $permission);
    }

    public function isAdmin(): bool
    {
        return $this->can('*');
    }

    public function language(): string
    {
        $this->start();
        $language = $_SESSION['language'] ?? $this->defaultLanguage;
        return is_string($language) && Languages::isSupported($language)
            ? $language
            : $this->defaultLanguage;
    }

    public function setLanguage(string $language): bool
    {
        $this->start();
        if (!Languages::isSupported($language)) {
            return false;
        }
        $_SESSION['language'] = $language;
        return true;
    }

    public function login(string $username, string $password): bool
    {
        $this->start();
        $credential = $this->credentials[$username] ?? null;
        if ($credential === null || !$this->verify($credential['password'], $password)) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['user'] = $username;
        $_SESSION['lastActivity'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['language'] = $credential['language'] !== ''
            ? $credential['language']
            : $this->defaultLanguage;
        return true;
    }

    public function verifyPassword(string $password): bool
    {
        $this->start();
        $user = $this->user();
        $credential = $this->credentials[$user] ?? null;
        if ($credential === null) {
            return false;
        }
        return $this->verify($credential['password'], $password);
    }

    public function logout(): void
    {
        $this->start();
        $params = session_get_cookie_params();
        $this->clear();
        setcookie(self::NAME, '', [
            'expires' => time() - 3600,
            'path' => $params['path'],
            'domain' => $params['domain'],
            'secure' => $params['secure'],
            'httponly' => $params['httponly'],
            'samesite' => 'Lax',
        ]);
    }

    private function clear(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
        $this->started = false;
    }

    public function csrfToken(): string
    {
        $this->start();
        return (string)$_SESSION['csrf'];
    }

    public function isCsrfValid(mixed $token): bool
    {
        $this->start();
        return is_string($token) && hash_equals($this->csrfToken(), $token);
    }

    public function flash(string $type, string $message): void
    {
        $this->start();
        if (!isset($_SESSION['alerts']) || !is_array($_SESSION['alerts'])) {
            $_SESSION['alerts'] = [];
        }
        $_SESSION['alerts'][] = ['type' => $type, 'message' => $message];
    }

    /** @return array<int, array{type: string, message: string}> */
    public function takeFlashes(): array
    {
        $this->start();
        $alerts = $_SESSION['alerts'] ?? [];
        unset($_SESSION['alerts']);
        if (!is_array($alerts)) {
            return [];
        }
        return array_values(array_filter(
            $alerts,
            static fn(mixed $alert): bool => is_array($alert)
                && is_string($alert['type'] ?? null)
                && is_string($alert['message'] ?? null),
        ));
    }

    private function verify(string $stored, string $given): bool
    {
        return password_verify($given, $stored);
    }
}
