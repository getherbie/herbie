<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use herbie\plugins\admin\support\Languages;
use herbie\plugins\admin\users\RoleService;
use herbie\plugins\admin\users\UserService;
use RuntimeException;

use function bin2hex;
use function fclose;
use function fflush;
use function file_exists;
use function file_get_contents;
use function filter_var;
use function flock;
use function fopen;
use function ftruncate;
use function fwrite;
use function hash;
use function hash_equals;
use function is_array;
use function is_dir;
use function is_int;
use function is_string;
use function json_decode;
use function json_encode;
use function mkdir;
use function password_verify;
use function random_bytes;
use function rewind;
use function session_destroy;
use function session_name;
use function session_regenerate_id;
use function session_set_cookie_params;
use function session_start;
use function session_status;
use function stream_get_contents;
use function strtoupper;
use function time;
use function unlink;
use function usleep;

/**
 * Small native session handler: login state, timeout and per-session CSRF token.
 */
final class Session
{
    private const string NAME = 'herbie_admin';

    private bool $started = false;
    private readonly string $defaultLanguage;
    /** @var array<string, array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool}> */
    private readonly array $users;
    /** @var array<string, array<string, mixed>> */
    private readonly array $roles;

    /**
     * @param array<string, mixed> $users
     * @param array<string, array<string, mixed>> $roles
     */
    public function __construct(
        array $users,
        private readonly int $timeout = 1800,
        string $defaultLanguage = 'de',
        array $roles = [],
        private readonly ?string $throttleDir = null,
        private readonly int $maxLoginAttempts = 5,
        private readonly int $loginLockoutSeconds = 900,
        private readonly int $maxLoginIpAttempts = 30,
    ) {
        if ($users === []) {
            throw new RuntimeException('Admin: configure plugins.admin.users.');
        }
        $this->roles = $roles === [] ? RoleService::defaults()['roles'] : RoleService::normalize($roles);
        $normalized = [];
        foreach ($users as $username => $value) {
            $user = UserService::user($value, $this->roles);
            if ($user === null) {
                throw new RuntimeException('Admin: plugins.admin.users must contain valid password_hash() values and roles.');
            }
            $normalized[(string)$username] = $user;
        }
        $this->users = $normalized;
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

        $secure = $this->isSecureContext();
        session_name(self::NAME);
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => $secure,
        ]);
        session_start();
        $this->started = true;

        if (!isset($_SESSION['csrf']) || !is_string($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        $this->checkTimeout();
    }

    private function isSecureContext(): bool
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '';

        return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (is_string($forwarded) && strtolower(trim(explode(',', $forwarded)[0])) === 'https');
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
        $user = $_SESSION['user'] ?? null;
        if (!is_string($user) || $user === '' || !isset($this->users[$user])) {
            if (isset($_SESSION['user'])) {
                $this->clear();
                $this->start();
            }
            return false;
        }
        // A password change (e.g. via email reset) changes the stored
        // hash; sessions issued before it no longer match the fingerprint
        // taken at login and are ended.
        $fingerprint = $_SESSION['passwordFingerprint'] ?? null;
        if (!is_string($fingerprint) || !hash_equals(hash('sha256', $this->users[$user]['password']), $fingerprint)) {
            $this->clear();
            $this->start();
            return false;
        }
        return true;
    }

    public function refreshPasswordFingerprint(string $passwordHash): void
    {
        $this->start();
        $_SESSION['passwordFingerprint'] = hash('sha256', $passwordHash);
    }

    public function user(): string
    {
        $this->start();
        return is_string($_SESSION['user'] ?? null) ? $_SESSION['user'] : '';
    }

    /** @return array{password: string, language: string, firstName: string, lastName: string, avatar: string, email: string, role: string, readOnly: bool} */
    public function profile(): array
    {
        $this->start();
        $username = is_string($_SESSION['user'] ?? null) ? $_SESSION['user'] : '';
        return $this->users[$username] ?? [
            'password' => '',
            'language' => $this->language(),
            'firstName' => '',
            'lastName' => '',
            'avatar' => '',
            'email' => '',
            'role' => '',
            'readOnly' => false,
        ];
    }

    public function role(): string
    {
        return $this->profile()['role'];
    }

    public function isReadOnly(): bool
    {
        return $this->profile()['readOnly'];
    }

    public function can(string $permission): bool
    {
        return RoleService::can($this->roles, $this->role(), $permission);
    }

    /**
     * Whether the given HTTP method may write for this account.
     * Read-only accounts (public demo, onboarding) may do everything a
     * safe method allows — opening and filling forms included — but the
     * effectively writing request itself (POST) is rejected. Every
     * writing handler in the admin requires POST + CSRF, so this method
     * check is a complete write block; AdminPlugin enforces it centrally.
     */
    public function canWrite(string $method): bool
    {
        if (!$this->isReadOnly()) {
            return true;
        }
        $method = strtoupper($method);
        return $method === 'GET' || $method === 'HEAD';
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
        if ($this->isLoginLocked($username) || $this->isIpLocked()) {
            return false;
        }
        $user = $this->users[$username] ?? null;
        if ($user === null || !$this->verify($user['password'], $password)) {
            $this->recordLoginFailure($username);
            return false;
        }
        $this->clearLoginFailures($username);
        session_regenerate_id(true);
        $_SESSION['user'] = $username;
        $_SESSION['passwordFingerprint'] = hash('sha256', $user['password']);
        $_SESSION['lastActivity'] = time();
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['language'] = $user['language'] !== ''
            ? $user['language']
            : $this->defaultLanguage;
        return true;
    }

    public function verifyPassword(string $password): bool
    {
        $this->start();
        $username = $this->user();
        $user = $this->users[$username] ?? null;
        if ($user === null) {
            return false;
        }
        return $this->verify($user['password'], $password);
    }

    public function logout(): void
    {
        $this->start();
        $this->clear();
        // Keep the session alive with a fresh id so the logout flash survives
        // the redirect. Destroying it here would drop the flash on setups where
        // PHP does not re-send the session cookie (session.use_strict_mode=0).
        $this->start();
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
        $_SESSION['lastActivity'] = time();
    }

    public function regenerate(): void
    {
        $this->start();
        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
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

    /** @return array{dir: string, name: string, mode: string, isDir: bool}|null */
    public function mediaClipboard(): ?array
    {
        $this->start();
        $clipboard = $_SESSION['mediaClipboard'] ?? null;
        if (
            !is_array($clipboard)
            || !is_string($clipboard['dir'] ?? null)
            || !is_string($clipboard['name'] ?? null)
            || !in_array($clipboard['mode'] ?? null, ['cut', 'copy'], true)
        ) {
            return null;
        }
        return [
            'dir' => $clipboard['dir'],
            'name' => $clipboard['name'],
            'mode' => $clipboard['mode'],
            'isDir' => is_bool($clipboard['isDir'] ?? null) && $clipboard['isDir'],
        ];
    }

    public function setMediaClipboard(string $dir, string $name, string $mode, bool $isDir = false): void
    {
        $this->start();
        $_SESSION['mediaClipboard'] = ['dir' => $dir, 'name' => $name, 'mode' => $mode, 'isDir' => $isDir];
    }

    public function clearMediaClipboard(): void
    {
        $this->start();
        unset($_SESSION['mediaClipboard']);
    }

    /** @return array{id: string, mode: string, isBranch: bool}|null */
    public function pageClipboard(): ?array
    {
        $this->start();
        $clipboard = $_SESSION['pageClipboard'] ?? null;
        if (
            !is_array($clipboard)
            || !is_string($clipboard['id'] ?? null)
            || !str_starts_with($clipboard['id'], '@page/')
            || !in_array($clipboard['mode'] ?? null, ['cut', 'copy'], true)
        ) {
            return null;
        }
        return [
            'id' => $clipboard['id'],
            'mode' => $clipboard['mode'],
            'isBranch' => is_bool($clipboard['isBranch'] ?? null) && $clipboard['isBranch'],
        ];
    }

    public function setPageClipboard(string $id, string $mode, bool $isBranch = false): void
    {
        $this->start();
        $_SESSION['pageClipboard'] = ['id' => $id, 'mode' => $mode, 'isBranch' => $isBranch];
    }

    public function clearPageClipboard(): void
    {
        $this->start();
        unset($_SESSION['pageClipboard']);
    }

    private function verify(string $stored, string $given): bool
    {
        return password_verify($given, $stored);
    }

    private function loginThrottleEnabled(): bool
    {
        return $this->throttleDir !== null && $this->throttleDir !== ''
            && $this->loginLockoutSeconds > 0
            && ($this->maxLoginAttempts > 0 || $this->maxLoginIpAttempts > 0);
    }

    private function loginThrottlePath(): string
    {
        return rtrim((string)$this->throttleDir, '/') . '/attempts.json';
    }

    /**
     * Whether logins for the user name are currently locked out after too many
     * failed attempts.
     */
    public function isLoginLocked(string $username): bool
    {
        return $this->throttleKeyLocked('u#' . hash('sha256', $username));
    }

    /**
     * Whether logins from the current client IP are currently locked out
     * after too many failed attempts across all user names.
     */
    public function isIpLocked(): bool
    {
        if ($this->maxLoginIpAttempts <= 0) {
            return false;
        }
        $ip = $this->clientIp();

        return $ip !== null && $this->throttleKeyLocked('i#' . hash('sha256', $ip));
    }

    private function throttleKeyLocked(string $key): bool
    {
        if (!$this->loginThrottleEnabled()) {
            return false;
        }
        $entry = $this->readThrottleState()[$key] ?? null;

        return $entry !== null && $entry['lockedUntil'] > time();
    }

    /** @return array<string, array{failures: int, lastFailure: int, lockedUntil: int}> */
    private function readThrottleState(): array
    {
        $path = $this->loginThrottlePath();
        if (!file_exists($path)) {
            return [];
        }

        return $this->decodeThrottleState((string)@file_get_contents($path));
    }

    /**
     * @return array<string, array{failures: int, lastFailure: int, lockedUntil: int}>
     */
    private function decodeThrottleState(string $contents): array
    {
        $data = json_decode($contents, true);
        if (!is_array($data)) {
            return [];
        }

        $state = [];
        foreach ($data as $key => $entry) {
            if (!is_array($entry)) {
                continue;
            }
            $state[(string)$key] = [
                'failures' => max(0, (int)($entry['failures'] ?? 0)),
                'lastFailure' => max(0, (int)($entry['lastFailure'] ?? 0)),
                'lockedUntil' => max(0, (int)($entry['lockedUntil'] ?? 0)),
            ];
        }

        return $state;
    }

    private function clientIp(): ?string
    {
        $forwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
        if (is_string($forwarded) && trim($forwarded) !== '') {
            $first = trim(explode(',', $forwarded)[0]);
            if (filter_var($first, FILTER_VALIDATE_IP) !== false) {
                return $first;
            }
        }
        $remote = $_SERVER['REMOTE_ADDR'] ?? null;

        return is_string($remote) && filter_var($remote, FILTER_VALIDATE_IP) !== false ? $remote : null;
    }

    private function recordLoginFailure(string $username): void
    {
        if (!$this->loginThrottleEnabled()) {
            return;
        }
        $dir = rtrim((string)$this->throttleDir, '/');
        if (!is_dir($dir) && !@mkdir($dir, 0775, true) && !is_dir($dir)) {
            return;
        }

        $now = time();
        $this->updateThrottleState(function (array &$state) use ($username, $now): bool {
            // Drop expired locks and failure streaks outside the lockout window.
            foreach ($state as $key => $entry) {
                $expired = $entry['lockedUntil'] > 0 && $entry['lockedUntil'] <= $now;
                $stale = $entry['lockedUntil'] === 0 && $now - $entry['lastFailure'] > $this->loginLockoutSeconds;
                if ($expired || $stale) {
                    unset($state[$key]);
                }
            }

            $userKey = 'u#' . hash('sha256', $username);
            if (isset($state[$userKey]) && $state[$userKey]['lockedUntil'] > $now) {
                // Already locked by a parallel request: neither extend nor
                // overwrite the lock.
                return false;
            }

            $ip = $this->clientIp();
            $ipKey = $ip !== null && $this->maxLoginIpAttempts > 0 ? 'i#' . hash('sha256', $ip) : null;
            if ($ipKey !== null && isset($state[$ipKey]) && $state[$ipKey]['lockedUntil'] > $now) {
                return false;
            }

            if ($this->maxLoginAttempts > 0) {
                $state[$userKey] = $this->nextThrottleEntry($state[$userKey] ?? null, $this->maxLoginAttempts, $now);
            }
            if ($ipKey !== null) {
                $state[$ipKey] = $this->nextThrottleEntry($state[$ipKey] ?? null, $this->maxLoginIpAttempts, $now);
            }

            return true;
        });
    }

    /**
     * @param array{failures: int, lastFailure: int, lockedUntil: int}|null $entry
     * @return array{failures: int, lastFailure: int, lockedUntil: int}
     */
    private function nextThrottleEntry(?array $entry, int $maxAttempts, int $now): array
    {
        $failures = $entry === null ? 1 : $entry['failures'] + 1;
        $lockedUntil = 0;
        if ($failures >= $maxAttempts) {
            $lockedUntil = $now + $this->loginLockoutSeconds;
            $failures = 0;
        }

        return ['failures' => $failures, 'lastFailure' => $now, 'lockedUntil' => $lockedUntil];
    }

    private function clearLoginFailures(string $username): void
    {
        if (!$this->loginThrottleEnabled()) {
            return;
        }
        if (!file_exists($this->loginThrottlePath())) {
            return;
        }

        // Fast path: most successful logins have no recorded failures for
        // the user name — avoid touching the file (and its lock) at all.
        $userKey = 'u#' . hash('sha256', $username);
        if (!isset($this->readThrottleState()[$userKey])) {
            return;
        }

        $this->updateThrottleState(function (array &$state) use ($userKey): bool {
            if (!isset($state[$userKey])) {
                return false;
            }
            unset($state[$userKey]);

            return true;
        });
    }

    /**
     * Runs $mutator against the decoded throttle state under the file
     * lock and writes it back when the mutator returns true.
     *
     * @param callable(array<string, array{failures: int, lastFailure: int, lockedUntil: int}>): bool $mutator
     */
    private function updateThrottleState(callable $mutator): void
    {
        $handle = @fopen($this->loginThrottlePath(), 'c+');
        if ($handle === false) {
            return;
        }

        try {
            // Bounded lock acquisition: never block a login request forever
            // on a contended throttle file (e.g. a leaked handle in a
            // long-running single-threaded dev server). After ~1s give up
            // locking and write best-effort without it.
            $locked = false;
            for ($attempt = 0; $attempt < 50 && !$locked; $attempt++) {
                $locked = @flock($handle, LOCK_EX | LOCK_NB);
                if (!$locked) {
                    usleep(20_000);
                }
            }

            rewind($handle);
            $state = $this->decodeThrottleState((string)stream_get_contents($handle));
            if (!$mutator($state)) {
                return;
            }

            rewind($handle);
            ftruncate($handle, 0);
            fwrite($handle, (string)json_encode($state));
            fflush($handle);
        } finally {
            if ($locked) {
                flock($handle, LOCK_UN);
            }
            fclose($handle);
        }
    }
}
