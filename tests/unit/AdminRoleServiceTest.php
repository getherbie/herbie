<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\RoleService;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;

/**
 * @coversDefaultClass \herbie\plugins\admin\RoleService
 */
final class AdminRoleServiceTest extends Unit
{
    /**
     * @covers ::defaults
     * @covers ::can
     */
    public function testDefaultsKeepTheExistingAdminAndEditorRoles(): void
    {
        $defaults = RoleService::defaults();

        Assert::assertSame('editor', $defaults['defaultRole']);
        Assert::assertArrayHasKey('admin', $defaults['roles']);
        Assert::assertArrayHasKey('editor', $defaults['roles']);
        Assert::assertTrue(RoleService::can($defaults['roles'], 'admin', 'fields.delete'));
        Assert::assertTrue(RoleService::can($defaults['roles'], 'editor', 'pages.create'));
        Assert::assertFalse(RoleService::can($defaults['roles'], 'editor', 'fields.view'));
    }

    /**
     * @covers ::withDefaults
     */
    public function testWithDefaultsMergesSiteRolesOverBuiltInDefaults(): void
    {
        $roles = RoleService::withDefaults([
            'editor' => ['permissions' => ['pages.view']],
            'reader' => ['label' => 'Reader', 'permissions' => ['data.view']],
        ]);

        // Configured permissions replace the default list for that role.
        Assert::assertTrue(RoleService::can($roles, 'editor', 'pages.view'));
        Assert::assertFalse(RoleService::can($roles, 'editor', 'pages.create'));
        Assert::assertFalse(RoleService::can($roles, 'editor', 'trash.view'));
        // Untouched defaults and new site roles are kept.
        Assert::assertTrue(RoleService::can($roles, 'admin', 'users.delete'));
        Assert::assertTrue(RoleService::can($roles, 'reader', 'data.view'));
        Assert::assertSame('Reader', RoleService::label('reader', $roles['reader']));
    }

    /**
     * @covers ::normalize
     * @covers ::can
     */
    public function testCustomRolesSupportExactKeysAndWildcards(): void
    {
        $roles = RoleService::normalize([
            'reader' => [
                'label' => 'Reader',
                'permissions' => ['pages.view', 'data.view'],
            ],
            'curator' => [
                'permissions' => ['pages.*', 'media.view'],
            ],
        ]);

        Assert::assertTrue(RoleService::can($roles, 'reader', 'pages.view'));
        Assert::assertFalse(RoleService::can($roles, 'reader', 'pages.delete'));
        Assert::assertTrue(RoleService::can($roles, 'curator', 'pages.delete'));
        Assert::assertFalse(RoleService::can($roles, 'curator', 'media.upload'));
    }

    /**
     * @covers ::can
     */
    public function testUnknownRoleHasNoPermissions(): void
    {
        $roles = RoleService::defaults()['roles'];

        Assert::assertFalse(RoleService::can($roles, 'missing', 'pages.view'));
    }

    /**
     * @covers ::defaultRole
     */
    public function testDefaultRoleFallsBackWhenConfiguredRoleIsMissing(): void
    {
        $roles = RoleService::normalize([
            'reader' => ['permissions' => ['pages.view']],
        ]);

        Assert::assertSame('reader', RoleService::defaultRole($roles, 'missing'));
    }

    /**
     * @covers ::label
     */
    public function testLabelUsesConfiguredLiteralOrHumanizedRoleName(): void
    {
        Assert::assertSame('Reader', RoleService::label('reader', ['label' => ' Reader ']));
        Assert::assertSame('Guest author', RoleService::label('guest_author', []));
    }

    /**
     * @covers ::normalize
     */
    public function testNormalizeRejectsUnknownPermissions(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid permission.');
        RoleService::normalize([
            'reader' => ['permissions' => ['pages.invalid']],
        ]);
    }

    /**
     * @covers ::normalize
     */
    public function testNormalizeRejectsInvalidRoleNames(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid role.');
        RoleService::normalize([
            'not valid' => ['permissions' => ['pages.view']],
        ]);
    }
}
