<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\users\Session;
use PHPUnit\Framework\Assert;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * @coversDefaultClass \herbie\plugins\admin\users\Session
 */
final class AdminSessionTest extends Unit
{
    private const string ADMIN_PASSWORD = 'admin1234';
    private const string EDITOR_PASSWORD = 'editor1234';

    #[\Override]
    protected function _before(): void
    {
        $this->resetSession();
        @ini_set('session.use_cookies', '0');
        @ini_set('session.use_strict_mode', '0');
        @ini_set('session.cache_limiter', '');

        // Codeception writes to stdout before tests run, so PHP refuses to
        // start a native session here ("headers already sent"). The session
        // state itself lives in $_SESSION, which works without a started
        // session; ignore only those environment warnings from Session.php.
        $previous = null;
        $previous = set_error_handler(static function (
            int $errno,
            string $errstr,
            string $errfile,
            int $errline,
        ) use (&$previous): bool {
            if (str_contains($errfile, 'plugins/admin/users/Session.php') && stripos($errstr, 'session') !== false) {
                return true;
            }
            return $previous !== null ? (bool)$previous($errno, $errstr, $errfile, $errline) : false;
        });
    }

    #[\Override]
    protected function _after(): void
    {
        restore_error_handler();
        $this->resetSession();
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorAcceptsPasswordHash(): void
    {
        $session = new Session([
            'admin' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy',
        ]);
        Assert::assertInstanceOf(Session::class, $session);
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorRejectsPlainTextPassword(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('password_hash()');
        new Session(['admin' => 'secret']);
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorNormalizesLegacyAndStructuredCredentials(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $session = new Session([
            'admin' => $hash,
            'editor' => ['password' => $hash, 'language' => 'fr', 'role' => 'editor'],
        ]);
        $property = new ReflectionProperty(Session::class, 'users');

        Assert::assertSame([
            'admin' => ['password' => $hash, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
            'editor' => ['password' => $hash, 'language' => 'fr', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'editor', 'readOnly' => false],
        ], $property->getValue($session));
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorRejectsInvalidStructuredCredential(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('password_hash()');
        new Session(['admin' => ['password' => 'secret', 'language' => 'de']]);
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorAcceptsAllUiLanguages(): void
    {
        $property = new ReflectionProperty(Session::class, 'defaultLanguage');
        foreach (['de', 'en', 'it', 'fr'] as $language) {
            $session = new Session([
                'admin' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy',
            ], 1800, $language);
            Assert::assertSame($language, $property->getValue($session));
        }
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorFallsBackForUnsupportedLanguage(): void
    {
        $session = new Session([
            'admin' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy',
        ], 1800, 'es');
        $property = new ReflectionProperty(Session::class, 'defaultLanguage');
        Assert::assertSame('de', $property->getValue($session));
    }

    /**
     * @covers ::__construct
     */
    public function testConstructorRejectsInvalidRole(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('password_hash()');
        new Session(['admin' => [
            'password' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy',
            'role' => 'author',
        ]]);
    }

    /**
     * @covers ::role
     * @covers ::isAdmin
     */
    public function testRoleAndAdminFlagUseStoredCredential(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $session = new Session([
            'admin' => $hash,
            'editor' => ['password' => $hash, 'role' => 'editor'],
        ]);
        (new ReflectionProperty(Session::class, 'started'))->setValue($session, true);

        $_SESSION['user'] = 'editor';
        Assert::assertSame('editor', $session->role());
        Assert::assertFalse($session->isAdmin());

        $_SESSION['user'] = 'admin';
        Assert::assertSame('admin', $session->role());
        Assert::assertTrue($session->isAdmin());
        unset($_SESSION['user']);
    }

    /**
     * @covers ::can
     * @covers ::canWrite
     * @covers ::isReadOnly
     * @covers ::isAdmin
     */
    public function testReadOnlyAccountCanOpenFormsButNotWrite(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $session = new Session([
            'demo' => ['password' => $hash, 'role' => 'admin', 'readOnly' => true],
            'editor' => ['password' => $hash, 'role' => 'editor'],
        ]);
        (new ReflectionProperty(Session::class, 'started'))->setValue($session, true);

        $_SESSION['user'] = 'demo';
        Assert::assertTrue($session->isReadOnly());
        // Permissions stay role-based, so every form (GET) the role may
        // open stays open for a read-only account - including edit forms.
        Assert::assertTrue($session->can('pages.view'));
        Assert::assertTrue($session->can('pages.update'));
        Assert::assertTrue($session->can('pages.create'));
        Assert::assertTrue($session->can('users.update'));
        Assert::assertTrue($session->can('*'));
        Assert::assertTrue($session->isAdmin());
        // Only the effectively writing request is rejected.
        Assert::assertTrue($session->canWrite('GET'));
        Assert::assertTrue($session->canWrite('HEAD'));
        Assert::assertTrue($session->canWrite('get'));
        Assert::assertFalse($session->canWrite('POST'));
        Assert::assertFalse($session->canWrite('post'));
        Assert::assertFalse($session->canWrite('PUT'));
        Assert::assertFalse($session->canWrite('DELETE'));

        $_SESSION['user'] = 'editor';
        Assert::assertFalse($session->isReadOnly());
        Assert::assertTrue($session->can('pages.update'));
        Assert::assertTrue($session->canWrite('POST'));
        unset($_SESSION['user']);
    }

    /**
     * @covers ::hasSessionCookie
     */
    public function testHasSessionCookieRequiresAStringCookie(): void
    {
        $session = $this->session();

        Assert::assertFalse($session->hasSessionCookie());

        $_COOKIE['herbie_admin'] = ['unexpected'];
        Assert::assertFalse($session->hasSessionCookie());

        $_COOKIE['herbie_admin'] = 'session-id';
        Assert::assertTrue($session->hasSessionCookie());
    }

    /**
     * @covers ::login
     * @covers ::isLoggedIn
     * @covers ::user
     * @covers ::role
     * @covers ::isAdmin
     * @covers ::language
     */
    public function testLoginStoresUserAppliesLanguageAndRotatesCsrfToken(): void
    {
        $session = $this->session();
        $session->start();
        $before = $session->csrfToken();

        Assert::assertTrue($session->login('editor', self::EDITOR_PASSWORD));
        Assert::assertTrue($session->isLoggedIn());
        Assert::assertSame('editor', $session->user());
        Assert::assertSame('editor', $session->role());
        Assert::assertSame('fr', $session->language());
        Assert::assertFalse($session->isAdmin());
        Assert::assertNotSame($before, $session->csrfToken());
    }

    /**
     * @covers ::login
     * @covers ::isLoggedIn
     */
    public function testLoginRejectsWrongPasswordAndUnknownUser(): void
    {
        $session = $this->session();
        $session->start();

        Assert::assertFalse($session->login('editor', 'wrong-password'));
        Assert::assertFalse($session->isLoggedIn());

        Assert::assertFalse($session->login('missing', self::EDITOR_PASSWORD));
        Assert::assertFalse($session->isLoggedIn());
    }

    /**
     * @covers ::login
     * @covers ::isLoggedIn
     * @covers ::refreshPasswordFingerprint
     */
    public function testChangedPasswordHashInvalidatesExistingSession(): void
    {
        $session = $this->session();
        $session->start();
        Assert::assertTrue($session->login('admin', self::ADMIN_PASSWORD));
        Assert::assertTrue($session->isLoggedIn());

        // A later request loads a changed password hash (e.g. after an
        // email password reset wrote the site config): the session issued
        // before the change no longer matches its login fingerprint.
        $changed = new Session([
            'admin' => [
                'password' => password_hash('new-secret', PASSWORD_BCRYPT, ['cost' => 4]),
                'role' => 'admin',
                'language' => 'de',
            ],
        ]);
        $changed->start();
        Assert::assertFalse($changed->isLoggedIn());

        Assert::assertTrue($changed->login('admin', 'new-secret'));
        Assert::assertTrue($changed->isLoggedIn());
    }

    /**
     * @covers ::verifyPassword
     */
    public function testVerifyPasswordUsesTheLoggedInUser(): void
    {
        $session = $this->session();
        $session->start();

        Assert::assertFalse($session->verifyPassword(self::ADMIN_PASSWORD));

        $session->login('admin', self::ADMIN_PASSWORD);
        Assert::assertTrue($session->verifyPassword(self::ADMIN_PASSWORD));
        Assert::assertFalse($session->verifyPassword(self::EDITOR_PASSWORD));
    }

    /**
     * @covers ::logout
     * @covers ::flash
     * @covers ::takeFlashes
     */
    public function testLogoutClearsLoginAndKeepsSessionUsableForFlash(): void
    {
        $session = $this->session();
        $session->start();
        $session->login('admin', self::ADMIN_PASSWORD);
        $csrf = $session->csrfToken();

        $session->logout();

        Assert::assertFalse($session->isLoggedIn());
        Assert::assertSame('', $session->user());
        Assert::assertNotSame($csrf, $session->csrfToken());

        $session->flash('success', 'logoutSuccess');

        Assert::assertSame([['type' => 'success', 'message' => 'logoutSuccess']], $session->takeFlashes());
        Assert::assertSame([], $session->takeFlashes());
    }

    /**
     * @covers ::start
     */
    public function testExpiredSessionIsClearedOnActivityCheck(): void
    {
        $session = $this->session(60);
        $session->start();
        $session->login('admin', self::ADMIN_PASSWORD);

        $_SESSION['lastActivity'] = time() - 61;
        (new ReflectionMethod(Session::class, 'checkTimeout'))->invoke($session);

        Assert::assertFalse($session->isLoggedIn());
    }

    /**
     * @covers ::start
     */
    public function testActiveSessionIsKeptAfterActivityCheck(): void
    {
        $session = $this->session(60);
        $session->start();
        $session->login('admin', self::ADMIN_PASSWORD);

        $_SESSION['lastActivity'] = time() - 10;
        (new ReflectionMethod(Session::class, 'checkTimeout'))->invoke($session);

        Assert::assertTrue($session->isLoggedIn());
        Assert::assertEqualsWithDelta(time(), $_SESSION['lastActivity'], 2);
    }

    /**
     * @covers ::isLoggedIn
     */
    public function testIsLoggedInClearsRemovedUsers(): void
    {
        $session = $this->session();
        $session->start();
        $_SESSION['user'] = 'removed';

        Assert::assertFalse($session->isLoggedIn());
        Assert::assertArrayNotHasKey('user', $_SESSION);
    }

    /**
     * @covers ::profile
     * @covers ::language
     */
    public function testProfileReturnsStoredDataOrFallbackForAnonymousUser(): void
    {
        $session = $this->session();
        $session->start();

        Assert::assertSame('', $session->profile()['password']);
        Assert::assertSame('de', $session->profile()['language']);
        Assert::assertSame('', $session->profile()['role']);

        $session->login('editor', self::EDITOR_PASSWORD);
        $profile = $session->profile();

        Assert::assertSame('editor', $profile['role']);
        Assert::assertSame('fr', $profile['language']);
        Assert::assertTrue(password_verify(self::EDITOR_PASSWORD, $profile['password']));
    }

    /**
     * @covers ::setLanguage
     * @covers ::language
     */
    public function testLanguageOnlyAcceptsSupportedValues(): void
    {
        $session = $this->session();
        $session->start();

        Assert::assertSame('de', $session->language());
        Assert::assertTrue($session->setLanguage('it'));
        Assert::assertSame('it', $session->language());
        Assert::assertFalse($session->setLanguage('es'));
        Assert::assertSame('it', $session->language());

        $_SESSION['language'] = 'unsupported';
        Assert::assertSame('de', $session->language());
    }

    /**
     * @covers ::isSecureContext
     */
    public function testSecureContextIsDetectedFromServerVariables(): void
    {
        $originalServer = $_SERVER;
        $method = new ReflectionMethod(Session::class, 'isSecureContext');
        $session = $this->session();
        $cases = [
            'https on' => [['HTTPS' => 'on'], true],
            'https off' => [['HTTPS' => 'off'], false],
            'plain http' => [[], false],
            'forwarded https' => [['HTTP_X_FORWARDED_PROTO' => 'https'], true],
            'forwarded padded uppercase' => [['HTTP_X_FORWARDED_PROTO' => ' HTTPS '], true],
            'forwarded list first https' => [['HTTP_X_FORWARDED_PROTO' => 'https, http'], true],
            'forwarded http' => [['HTTP_X_FORWARDED_PROTO' => 'http'], false],
        ];

        try {
            foreach ($cases as $label => [$serverVars, $expectedSecure]) {
                unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
                foreach ($serverVars as $key => $value) {
                    $_SERVER[$key] = $value;
                }

                Assert::assertSame($expectedSecure, $method->invoke($session), $label);
            }
        } finally {
            $_SERVER = $originalServer;
        }
    }

    /**
     * @covers ::start
     */
    public function testSessionAtExactTimeoutBoundaryIsStillActive(): void
    {
        $session = $this->session(60);
        $session->start();
        $session->login('admin', self::ADMIN_PASSWORD);

        $_SESSION['lastActivity'] = time() - 60;
        (new ReflectionMethod(Session::class, 'checkTimeout'))->invoke($session);

        Assert::assertTrue($session->isLoggedIn());

        $_SESSION['lastActivity'] = time() - 61;
        (new ReflectionMethod(Session::class, 'checkTimeout'))->invoke($session);

        Assert::assertFalse($session->isLoggedIn());
    }

    /**
     * @covers ::start
     * @covers ::csrfToken
     */
    public function testCsrfTokenIsRegeneratedWhenStoredValueIsNotAString(): void
    {
        $_SESSION['csrf'] = 123;
        $session = $this->session();
        $session->start();

        Assert::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $session->csrfToken());
    }

    /**
     * @covers ::login
     * @covers ::logout
     * @covers ::csrfToken
     */
    public function testCsrfTokensKeepFullLengthAfterLoginAndLogout(): void
    {
        $session = $this->session();
        $session->start();
        $session->login('admin', self::ADMIN_PASSWORD);
        Assert::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $session->csrfToken());

        $session->logout();
        Assert::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $session->csrfToken());
    }

    /**
     * @covers ::flash
     * @covers ::takeFlashes
     */
    public function testFlashResetsNonArrayAlertsValue(): void
    {
        $session = $this->session();
        $session->start();
        $_SESSION['alerts'] = 'broken';

        $session->flash('success', 'x');

        Assert::assertSame([['type' => 'success', 'message' => 'x']], $session->takeFlashes());
    }

    /**
     * @covers ::isLoggedIn
     */
    public function testIsLoggedInRejectsNonStringUserId(): void
    {
        $session = new Session([
            '0' => [
                'password' => password_hash('secret', PASSWORD_BCRYPT, ['cost' => 4]),
                'role' => 'editor',
                'language' => 'de',
            ],
        ], 1800, 'de');
        $session->start();
        $_SESSION['user'] = 0;

        Assert::assertFalse($session->isLoggedIn());
    }

    /**
     * @covers ::__construct
     */
    public function testDefaultTimeoutIs1800Seconds(): void
    {
        $session = new Session([
            'admin' => [
                'password' => password_hash('secret', PASSWORD_BCRYPT, ['cost' => 4]),
                'role' => 'admin',
                'language' => 'de',
            ],
        ]);

        $property = new ReflectionProperty(Session::class, 'timeout');

        Assert::assertSame(1800, $property->getValue($session));
    }

    /**
     * @covers ::csrfToken
     * @covers ::isCsrfValid
     */
    public function testCsrfTokenIsStableAndOnlyMatchesTheStoredToken(): void
    {
        $session = $this->session();
        $session->start();
        $token = $session->csrfToken();

        Assert::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $token);
        Assert::assertSame($token, $session->csrfToken());
        Assert::assertTrue($session->isCsrfValid($token));
        Assert::assertFalse($session->isCsrfValid('invalid'));
        Assert::assertFalse($session->isCsrfValid(null));
        Assert::assertFalse($session->isCsrfValid(['token']));
    }

    /**
     * @covers ::flash
     * @covers ::takeFlashes
     */
    public function testTakeFlashesDropsInvalidEntries(): void
    {
        $session = $this->session();
        $session->start();

        $_SESSION['alerts'] = [
            ['type' => 'success', 'message' => 'first'],
            'invalid',
            ['type' => 123, 'message' => 'bad type'],
            ['type' => 'info'],
            ['type' => 'danger', 'message' => 'second'],
        ];

        Assert::assertSame([
            ['type' => 'success', 'message' => 'first'],
            ['type' => 'danger', 'message' => 'second'],
        ], $session->takeFlashes());
        Assert::assertSame([], $session->takeFlashes());
    }

    /**
     * @covers ::regenerate
     */
    public function testRegenerateRotatesTheCsrfToken(): void
    {
        $session = $this->session();
        $session->start();
        $before = $session->csrfToken();

        $session->regenerate();

        Assert::assertNotSame($before, $session->csrfToken());
        Assert::assertMatchesRegularExpression('/^[a-f0-9]{64}$/', $session->csrfToken());
    }

    private function session(
        int $timeout = 1800,
        ?string $throttleDir = null,
        int $maxLoginAttempts = 5,
        int $loginLockoutSeconds = 900,
        int $maxLoginIpAttempts = 30,
    ): Session {
        static $hashes = [];
        $hashes[self::ADMIN_PASSWORD] ??= password_hash(self::ADMIN_PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);
        $hashes[self::EDITOR_PASSWORD] ??= password_hash(self::EDITOR_PASSWORD, PASSWORD_BCRYPT, ['cost' => 4]);

        return new Session([
            'admin' => [
                'password' => $hashes[self::ADMIN_PASSWORD],
                'role' => 'admin',
                'language' => 'de',
            ],
            'editor' => [
                'password' => $hashes[self::EDITOR_PASSWORD],
                'role' => 'editor',
                'language' => 'fr',
            ],
        ], $timeout, 'de', [], $throttleDir, $maxLoginAttempts, $loginLockoutSeconds, $maxLoginIpAttempts);
    }

    /**
     * @covers ::login
     */
    public function testLoginLocksUserNameAfterMaxAttemptsUntilLockoutExpires(): void
    {
        $throttleDir = sys_get_temp_dir() . '/herbie-login-throttle-' . bin2hex(random_bytes(8));

        try {
            $session = $this->session(1800, $throttleDir, 3, 900);

            Assert::assertFalse($session->isLoginLocked('editor'));
            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertTrue($session->isLoginLocked('editor'));

            // Locked: even the correct password is rejected now.
            Assert::assertFalse($session->login('editor', self::EDITOR_PASSWORD));
            Assert::assertFalse($session->isLoggedIn());

            $path = $throttleDir . '/attempts.json';
            $key = 'u#' . hash('sha256', 'editor');
            Assert::assertFileExists($path);
            $state = json_decode((string)file_get_contents($path), true);
            Assert::assertIsArray($state);
            Assert::assertGreaterThan(time(), (int)($state[$key]['lockedUntil'] ?? 0));

            $state[$key]['lockedUntil'] = time() - 1;
            file_put_contents($path, (string)json_encode($state));

            Assert::assertFalse($session->isLoginLocked('editor'));
            Assert::assertTrue($session->login('editor', self::EDITOR_PASSWORD));

            $stateAfter = json_decode((string)file_get_contents($path), true);
            Assert::assertIsArray($stateAfter);
            Assert::assertArrayNotHasKey($key, $stateAfter);
        } finally {
            $this->removeDirectory($throttleDir);
        }
    }

    /**
     * @covers ::login
     */
    public function testSuccessfulLoginResetsFailureCount(): void
    {
        $throttleDir = sys_get_temp_dir() . '/herbie-login-throttle-' . bin2hex(random_bytes(8));

        try {
            $session = $this->session(1800, $throttleDir, 3, 900);

            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertTrue($session->login('editor', self::EDITOR_PASSWORD));
            $session->logout();

            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertTrue($session->login('editor', self::EDITOR_PASSWORD));
        } finally {
            $this->removeDirectory($throttleDir);
        }
    }

    /**
     * @covers ::login
     */
    public function testLoginThrottleIsPerUserNameAndCountsUnknownUsers(): void
    {
        $throttleDir = sys_get_temp_dir() . '/herbie-login-throttle-' . bin2hex(random_bytes(8));

        try {
            $session = $this->session(1800, $throttleDir, 2, 900);

            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertFalse($session->login('editor', 'wrong'));
            Assert::assertFalse($session->login('editor', self::EDITOR_PASSWORD));

            Assert::assertFalse($session->login('ghost', 'wrong'));
            Assert::assertFalse($session->login('ghost', 'wrong'));
            $state = json_decode((string)file_get_contents($throttleDir . '/attempts.json'), true);
            Assert::assertIsArray($state);
            $ghostState = $state['u#' . hash('sha256', 'ghost')] ?? null;
            Assert::assertIsArray($ghostState);
            Assert::assertGreaterThan(time(), (int)($ghostState['lockedUntil'] ?? 0));

            Assert::assertTrue($session->login('admin', self::ADMIN_PASSWORD));
        } finally {
            $this->removeDirectory($throttleDir);
        }
    }

    /**
     * @covers ::login
     */
    public function testRecordingFailureDoesNotOverwriteActiveLock(): void
    {
        $throttleDir = sys_get_temp_dir() . '/herbie-login-throttle-' . bin2hex(random_bytes(8));

        try {
            mkdir($throttleDir, 0775, true);
            $lockedUntil = time() + 900;
            $path = $throttleDir . '/attempts.json';
            $key = 'u#' . hash('sha256', 'editor');
            file_put_contents($path, (string)json_encode([
                $key => [
                    'failures' => 0,
                    'lastFailure' => time(),
                    'lockedUntil' => $lockedUntil,
                ],
            ]));

            $session = $this->session(1800, $throttleDir, 3, 900);
            (new ReflectionMethod(Session::class, 'recordLoginFailure'))->invoke($session, 'editor');

            $state = json_decode((string)file_get_contents($path), true);
            Assert::assertIsArray($state);
            Assert::assertSame($lockedUntil, (int)($state[$key]['lockedUntil'] ?? 0));
            Assert::assertSame(0, (int)($state[$key]['failures'] ?? -1));
        } finally {
            $this->removeDirectory($throttleDir);
        }
    }

    /**
     * @covers ::login
     */
    public function testLoginThrottleIsDisabledWithZeroMaxAttempts(): void
    {
        $throttleDir = sys_get_temp_dir() . '/herbie-login-throttle-' . bin2hex(random_bytes(8));

        try {
            $session = $this->session(1800, $throttleDir, 0, 900, 0);

            for ($i = 0; $i < 5; $i++) {
                Assert::assertFalse($session->login('editor', 'wrong'));
            }

            Assert::assertTrue($session->login('editor', self::EDITOR_PASSWORD));
            Assert::assertDirectoryDoesNotExist($throttleDir);
        } finally {
            $this->removeDirectory($throttleDir);
        }
    }

    /**
     * @covers ::login
     * @covers ::isIpLocked
     */
    public function testLoginThrottleLocksIpAcrossUserNames(): void
    {
        $throttleDir = sys_get_temp_dir() . '/herbie-login-throttle-' . bin2hex(random_bytes(8));
        $originalRemote = $_SERVER['REMOTE_ADDR'] ?? null;
        $originalForwarded = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;

        try {
            $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
            unset($_SERVER['HTTP_X_FORWARDED_FOR']);

            // Username layer effectively disabled; only the IP limit (3) applies.
            $session = $this->session(1800, $throttleDir, 100, 900, 3);

            Assert::assertFalse($session->isIpLocked());
            Assert::assertFalse($session->login('ghost-a', 'wrong'));
            Assert::assertFalse($session->login('ghost-b', 'wrong'));
            Assert::assertFalse($session->login('ghost-c', 'wrong'));
            Assert::assertTrue($session->isIpLocked());
            Assert::assertFalse($session->isLoginLocked('editor'));

            // Correct password is rejected from the locked IP.
            Assert::assertFalse($session->login('editor', self::EDITOR_PASSWORD));

            $_SERVER['REMOTE_ADDR'] = '198.51.100.23';
            Assert::assertFalse($session->isIpLocked());

            // X-Forwarded-For takes precedence over REMOTE_ADDR.
            $_SERVER['HTTP_X_FORWARDED_FOR'] = '203.0.113.10, 198.51.100.23';
            Assert::assertTrue($session->isIpLocked());
            unset($_SERVER['HTTP_X_FORWARDED_FOR']);

            Assert::assertTrue($session->login('editor', self::EDITOR_PASSWORD));
        } finally {
            if ($originalRemote === null) {
                unset($_SERVER['REMOTE_ADDR']);
            } else {
                $_SERVER['REMOTE_ADDR'] = $originalRemote;
            }
            if ($originalForwarded === null) {
                unset($_SERVER['HTTP_X_FORWARDED_FOR']);
            } else {
                $_SERVER['HTTP_X_FORWARDED_FOR'] = $originalForwarded;
            }
            $this->removeDirectory($throttleDir);
        }
    }

    /**
     * @covers ::login
     */
    public function testExpiredThrottleEntriesArePrunedOnFailure(): void
    {
        $throttleDir = sys_get_temp_dir() . '/herbie-login-throttle-' . bin2hex(random_bytes(8));

        try {
            mkdir($throttleDir, 0775, true);
            $now = time();
            $path = $throttleDir . '/attempts.json';
            file_put_contents($path, (string)json_encode([
                'u#' . hash('sha256', 'ghost-expired') => [
                    'failures' => 0,
                    'lastFailure' => $now - 1000,
                    'lockedUntil' => $now - 10,
                ],
                'u#' . hash('sha256', 'ghost-stale') => [
                    'failures' => 2,
                    'lastFailure' => $now - 1000,
                    'lockedUntil' => 0,
                ],
                'u#' . hash('sha256', 'ghost-fresh') => [
                    'failures' => 1,
                    'lastFailure' => $now,
                    'lockedUntil' => 0,
                ],
            ]));

            $session = $this->session(1800, $throttleDir, 3, 900);
            Assert::assertFalse($session->login('editor', 'wrong'));

            $state = json_decode((string)file_get_contents($path), true);
            Assert::assertIsArray($state);
            Assert::assertArrayNotHasKey('u#' . hash('sha256', 'ghost-expired'), $state);
            Assert::assertArrayNotHasKey('u#' . hash('sha256', 'ghost-stale'), $state);
            Assert::assertSame(1, (int)($state['u#' . hash('sha256', 'ghost-fresh')]['failures'] ?? -1));
            Assert::assertSame(1, (int)($state['u#' . hash('sha256', 'editor')]['failures'] ?? -1));
        } finally {
            $this->removeDirectory($throttleDir);
        }
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (glob($dir . '/*') ?: [] as $file) {
            unlink($file);
        }
        rmdir($dir);
    }

    private function resetSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            @session_destroy();
        }
        $_SESSION = [];
        $_COOKIE = [];
    }
}
