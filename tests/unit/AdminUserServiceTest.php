<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\UserService;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * @coversDefaultClass \herbie\plugins\admin\UserService
 */
final class AdminUserServiceTest extends Unit
{
    private const string HASH = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';

    /**
     * @covers ::credential
     */
    public function testCredentialAcceptsLegacyHash(): void
    {
        Assert::assertSame(
            ['password' => self::HASH, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'role' => 'admin'],
            UserService::credential(self::HASH),
        );
    }

    /**
     * @covers ::credential
     */
    public function testCredentialAcceptsPasswordAndLanguage(): void
    {
        Assert::assertSame(
            ['password' => self::HASH, 'language' => 'fr', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'role' => 'admin'],
            UserService::credential(['password' => self::HASH, 'language' => 'fr']),
        );
    }

    /**
     * @covers ::credential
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
                'role' => 'editor',
            ],
            UserService::credential([
                'password' => self::HASH,
                'language' => 'de',
                'firstName' => ' Ada ',
                'lastName' => ' Lovelace ',
                'avatar' => ' avatars/ada.png ',
                'role' => 'editor',
            ]),
        );
    }

    /**
     * @covers ::credential
     */
    public function testCredentialDropsInvalidAvatar(): void
    {
        $user = UserService::credential([
            'password' => self::HASH,
            'language' => 'de',
            'avatar' => 'javascript:alert(1)',
        ]);
        Assert::assertSame('', $user['avatar'] ?? null);
    }

    /**
     * @covers ::credential
     */
    public function testCredentialFallsBackForInvalidLanguage(): void
    {
        Assert::assertSame(
            ['password' => self::HASH, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'role' => 'admin'],
            UserService::credential(['password' => self::HASH, 'language' => 'es']),
        );
    }

    /**
     * @covers ::credential
     */
    public function testCredentialRejectsPlainText(): void
    {
        Assert::assertNull(UserService::credential('secret'));
        Assert::assertNull(UserService::credential(['password' => 'secret', 'language' => 'de']));
        Assert::assertNull(UserService::credential(null));
    }

    /**
     * @covers ::credential
     */
    public function testCredentialRejectsInvalidRole(): void
    {
        Assert::assertNull(UserService::credential([
            'password' => self::HASH,
            'role' => 'author',
        ]));
    }

    /**
     * @covers ::credential
     */
    public function testCredentialUsesConfiguredRoles(): void
    {
        $roles = ['reader' => ['permissions' => ['pages.view']]];

        $credential = UserService::credential([
            'password' => self::HASH,
            'role' => 'reader',
        ], $roles);
        Assert::assertSame('reader', $credential['role'] ?? null);
        Assert::assertNull(UserService::credential([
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
        ]);

        Assert::assertSame('Ada', $user['firstName']);
        Assert::assertSame('Lovelace', $user['lastName']);
        Assert::assertSame('https://example.org/ada.png', $user['avatar']);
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
}
