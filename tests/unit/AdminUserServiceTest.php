<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\users\UserService;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * @coversDefaultClass \herbie\plugins\admin\users\UserService
 */
final class AdminUserServiceTest extends Unit
{
    private const string HASH = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';

    /**
     * @covers ::user
     */
    public function testCredentialAcceptsLegacyHash(): void
    {
        Assert::assertSame(
            ['password' => self::HASH, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
            UserService::user(self::HASH),
        );
    }

    /**
     * @covers ::user
     * @covers ::isValidPasswordHash
     */
    public function testCredentialAcceptsPortableBcryptHashes(): void
    {
        foreach (['2a', '2b'] as $prefix) {
            $hash = '$' . $prefix . substr(self::HASH, 3);
            Assert::assertSame(
                ['password' => $hash, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
                UserService::user($hash),
            );
        }
        Assert::assertFalse(UserService::isValidPasswordHash('$2c' . substr(self::HASH, 3)));
    }

    /**
     * @covers ::user
     */
    public function testCredentialAcceptsPasswordAndLanguage(): void
    {
        Assert::assertSame(
            ['password' => self::HASH, 'language' => 'fr', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
            UserService::user(['password' => self::HASH, 'language' => 'fr']),
        );
    }

    /**
     * @covers ::user
     */
    public function testCredentialNormalizesProfileFields(): void
    {
        Assert::assertSame(
            [
                'password' => self::HASH,
                'language' => 'de',
                'firstName' => 'Ada',
                'lastName' => 'Lovelace',
                'avatar' => 'avatars/ada.png',
                'email' => 'ada@example.org',
                'role' => 'editor',
                'readOnly' => false,
            ],
            UserService::user([
                'password' => self::HASH,
                'language' => 'de',
                'firstName' => ' Ada ',
                'lastName' => ' Lovelace ',
                'avatar' => ' avatars/ada.png ',
                'email' => ' ada@example.org ',
                'role' => 'editor',
            ]),
        );
    }

    /**
     * @covers ::user
     */
    public function testCredentialNormalizesReadOnlyFlag(): void
    {
        $base = ['password' => self::HASH, 'role' => 'editor'];

        Assert::assertTrue(UserService::user($base + ['readOnly' => true])['readOnly'] ?? null);
        Assert::assertTrue(UserService::user($base + ['readOnly' => '1'])['readOnly'] ?? null);
        Assert::assertFalse(UserService::user($base)['readOnly'] ?? null);
        Assert::assertFalse(UserService::user($base + ['readOnly' => false])['readOnly'] ?? null);
        Assert::assertFalse(UserService::user($base + ['readOnly' => 'yes'])['readOnly'] ?? null);
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormReadsReadOnlyCheckbox(): void
    {
        $base = [
            'user' => 'demo',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'language' => 'de',
        ];

        [, $readOnly] = UserService::fromForm($base + ['readOnly' => '1']);
        Assert::assertTrue($readOnly['readOnly']);

        [, $writable] = UserService::fromForm($base);
        Assert::assertFalse($writable['readOnly']);
    }

    /**
     * @covers ::user
     */
    public function testCredentialDropsInvalidAvatar(): void
    {
        $user = UserService::user([
            'password' => self::HASH,
            'language' => 'de',
            'avatar' => 'javascript:alert(1)',
        ]);
        Assert::assertSame('', $user['avatar'] ?? null);
    }

    /**
     * @covers ::user
     */
    public function testCredentialDropsInvalidEmail(): void
    {
        $user = UserService::user([
            'password' => self::HASH,
            'language' => 'de',
            'email' => 'not-an-email',
        ]);
        Assert::assertSame('', $user['email'] ?? null);
    }

    /**
     * @covers ::user
     */
    public function testCredentialFallsBackForInvalidLanguage(): void
    {
        Assert::assertSame(
            ['password' => self::HASH, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
            UserService::user(['password' => self::HASH, 'language' => 'es']),
        );
    }

    /**
     * @covers ::user
     */
    public function testCredentialRejectsPlainText(): void
    {
        Assert::assertNull(UserService::user('secret'));
        Assert::assertNull(UserService::user(['password' => 'secret', 'language' => 'de']));
        Assert::assertNull(UserService::user(null));
    }

    /**
     * @covers ::user
     */
    public function testCredentialRejectsInvalidRole(): void
    {
        Assert::assertNull(UserService::user([
            'password' => self::HASH,
            'role' => 'author',
        ]));
    }

    /**
     * @covers ::user
     */
    public function testCredentialUsesConfiguredRoles(): void
    {
        $roles = ['reader' => ['permissions' => ['pages.view']]];

        $user = UserService::user([
            'password' => self::HASH,
            'role' => 'reader',
        ], $roles);
        Assert::assertSame('reader', $user['role'] ?? null);
        Assert::assertNull(UserService::user([
            'password' => self::HASH,
            'role' => 'admin',
        ], $roles));
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormUsesConfiguredDefaultRole(): void
    {
        $roles = ['reader' => ['permissions' => ['pages.view']]];
        [, $user] = UserService::fromForm([
            'user' => 'reader',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'language' => 'de',
        ], '', $roles, 'reader');

        Assert::assertSame('reader', $user['role']);
    }

    /**
     * @covers ::validateUsername
     */
    public function testValidateUsernameRejectsInvalidNames(): void
    {
        foreach (['', 'Bad Name', 'user/name'] as $username) {
            try {
                UserService::validateUsername($username);
                $this->fail('Invalid user name was accepted.');
            } catch (InvalidArgumentException $e) {
                Assert::assertSame('Invalid user name.', $e->getMessage());
            }
        }
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormHashesPasswordAndKeepsLanguage(): void
    {
        [$username, $user] = UserService::fromForm([
            'user' => ' editor ',
            'role' => 'admin',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'language' => 'it',
        ]);

        Assert::assertSame('editor', $username);
        Assert::assertSame('admin', $user['role']);
        Assert::assertSame('it', $user['language']);
        Assert::assertTrue(password_verify('secret', $user['password']));
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormKeepsExistingHashForEmptyPassword(): void
    {
        [, $user] = UserService::fromForm([
            'user' => 'admin',
            'password' => '',
            'confirmPassword' => '',
            'language' => 'de',
        ], self::HASH);

        Assert::assertSame(self::HASH, $user['password']);
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormKeepsProfileFields(): void
    {
        [, $user] = UserService::fromForm([
            'user' => 'editor',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'language' => 'de',
            'firstName' => ' Ada ',
            'lastName' => ' Lovelace ',
            'avatar' => 'https://example.org/ada.png',
            'email' => ' ada@example.org ',
        ]);

        Assert::assertSame('Ada', $user['firstName']);
        Assert::assertSame('Lovelace', $user['lastName']);
        Assert::assertSame('https://example.org/ada.png', $user['avatar']);
        Assert::assertSame('ada@example.org', $user['email']);
        Assert::assertSame('editor', $user['role']);
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormRejectsInvalidInput(): void
    {
        $base = ['user' => 'admin', 'password' => 'secret', 'confirmPassword' => 'secret', 'language' => 'de'];

        $cases = [
            [['user' => 'Bad Name'], 'Invalid user name.'],
            [['language' => 'es'], 'Unsupported language.'],
            [['password' => '', 'confirmPassword' => ''], 'The new password must not be empty.'],
            [['confirmPassword' => 'other'], 'The new passwords do not match.'],
            [['avatar' => 'x);background:red'], 'Invalid avatar.'],
            [['email' => 'not-an-email'], 'Invalid email address.'],
            [['role' => 'author'], 'Invalid role.'],
        ];
        foreach ($cases as [$override, $message]) {
            try {
                UserService::fromForm(array_replace($base, $override));
                $this->fail('Invalid form input was accepted.');
            } catch (InvalidArgumentException $e) {
                Assert::assertSame($message, $e->getMessage());
            }
        }
    }

    /**
     * @covers ::isValidPasswordHash
     */
    public function testIsValidPasswordHashAcceptsArgon2AndRejectsPrefixedBcrypt(): void
    {
        if (!defined('PASSWORD_ARGON2ID')) {
            $this->markTestSkipped('PASSWORD_ARGON2ID is not available.');
        }

        Assert::assertTrue(UserService::isValidPasswordHash(password_hash('secret', PASSWORD_ARGON2ID)));
        Assert::assertFalse(UserService::isValidPasswordHash('x' . self::HASH));
    }

    /**
     * @covers ::normalizeRole
     */
    public function testNormalizeRoleTrimsAndFallsBackToLegacyOrFirstRole(): void
    {
        Assert::assertSame('editor', UserService::normalizeRole(' editor '));

        $withoutLegacy = [
            'editor' => ['permissions' => ['pages.view']],
            'reader' => ['permissions' => ['pages.view']],
        ];
        Assert::assertSame('editor', UserService::normalizeRole('', $withoutLegacy));

        $withLegacy = [
            'reader' => ['permissions' => ['pages.view']],
            'admin' => ['permissions' => ['pages.view']],
        ];
        Assert::assertSame('admin', UserService::normalizeRole('', $withLegacy));
        Assert::assertSame('admin', UserService::normalizeRole(null, $withLegacy));
    }

    /**
     * @covers ::user
     */
    public function testUserTrimsLanguageBeforeCheckingSupport(): void
    {
        $user = UserService::user(['password' => self::HASH, 'language' => ' de ']);
        Assert::assertSame('de', $user['language'] ?? null);
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormTrimsLanguageAndUsesDefaultForBlankRole(): void
    {
        $roles = [
            'reader' => ['permissions' => ['pages.view']],
            'editor' => ['permissions' => ['pages.view']],
        ];
        [, $user] = UserService::fromForm([
            'user' => 'editor',
            'role' => '   ',
            'password' => 'secret',
            'confirmPassword' => 'secret',
            'language' => ' de ',
        ], '', $roles, 'editor');

        Assert::assertSame('editor', $user['role']);
        Assert::assertSame('de', $user['language']);
    }

    /**
     * @covers ::fromForm
     */
    public function testFromFormCastsScalarPasswordFields(): void
    {
        [, $user] = UserService::fromForm([
            'user' => 'admin',
            'password' => 12345,
            'confirmPassword' => 12345,
            'language' => 'de',
        ]);

        Assert::assertTrue(password_verify('12345', $user['password']));
    }

    /**
     * @covers ::validateAvatar
     */
    public function testValidateAvatarAcceptsUppercaseSchemeAndRejectsBrokenPaths(): void
    {
        Assert::assertSame('HTTPS://example.org/ada.png', UserService::validateAvatar('HTTPS://example.org/ada.png'));
        Assert::assertSame('avatars/ada.png', UserService::validateAvatar('avatars/ada.png'));
        Assert::assertSame('', UserService::validateAvatar('   '));

        foreach (['../evil.png', 'a/../../evil.png', 'a//b.png', 'a/./b.png', 'https://'] as $avatar) {
            try {
                UserService::validateAvatar($avatar);
                $this->fail('Invalid avatar was accepted: ' . $avatar);
            } catch (InvalidArgumentException $e) {
                Assert::assertSame('Invalid avatar.', $e->getMessage());
            }
        }
    }
}
