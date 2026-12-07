<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\Session;
use PHPUnit\Framework\Assert;
use ReflectionMethod;
use ReflectionProperty;
use RuntimeException;

/**
 * @coversDefaultClass \herbie\plugins\admin\Session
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
            if (str_contains($errfile, 'plugins/admin/Session.php') && stripos($errstr, 'session') !== false) {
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
            'admin' => ['password' => $hash, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'role' => 'admin'],
            'editor' => ['password' => $hash, 'language' => 'fr', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'role' => 'editor'],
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

    private function session(int $timeout = 1800): Session
    {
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
        ], $timeout, 'de');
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
