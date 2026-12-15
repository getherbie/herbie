<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use InvalidArgumentException;

use function array_key_first;
use function array_keys;
use function in_array;
use function is_array;
use function is_string;
use function preg_match;
use function str_ends_with;
use function str_replace;
use function str_starts_with;
use function substr;
use function trim;
use function ucfirst;

/**
 * Normalizes configured roles and resolves permission keys.
 */
final class RoleService
{
    /** Role used for users without an explicit role (2.x compatibility). */
    public const string LEGACY_ROLE = 'admin';

    /**
     * Single source of truth: maps admin routes to the permission key they require.
     * The set of valid permission keys is derived from these values.
     *
     * @var array<string, array<string, string>>
     */
    public const array ROUTE_PERMISSIONS = [
        'pages' => [
            'index' => 'pages.view',
            'new' => 'pages.create',
            'edit' => 'pages.update',
            'move' => 'pages.update',
            'clipboard' => 'pages.update',
            'paste' => 'pages.update',
            'reorder' => 'pages.update',
            'delete' => 'pages.delete',
            'restore_backup' => 'pages.update',
            'preview' => 'pages.update',
        ],
        'pagefields' => [
            'index' => 'pagefields.view',
            'new' => 'pagefields.create',
            'edit' => 'pagefields.update',
            'delete' => 'pagefields.delete',
        ],
        'fieldtypes' => [
            'index' => 'fieldtypes.view',
        ],
        'layouts' => [
            'index' => 'layouts.view',
            'new' => 'layouts.create',
            'edit' => 'layouts.update',
            'delete' => 'layouts.delete',
        ],
        'pagetypes' => [
            'index' => 'pagetypes.view',
            'new' => 'pagetypes.create',
            'edit' => 'pagetypes.update',
            'delete' => 'pagetypes.delete',
        ],
        'contenttypes' => [
            'index' => 'contenttypes.view',
            'new' => 'contenttypes.create',
            'edit' => 'contenttypes.update',
            'delete' => 'contenttypes.delete',
        ],
        'users' => [
            'index' => 'users.view',
            'new' => 'users.create',
            'edit' => 'users.update',
            'delete' => 'users.delete',
        ],
        'dataschemas' => [
            'index' => 'dataschemas.view',
            'new' => 'dataschemas.create',
            'edit' => 'dataschemas.update',
            'delete' => 'dataschemas.delete',
        ],
        'data' => [
            'index' => 'data.view',
            'create_file' => 'data.record.create',
            'edit' => 'data.record.update',
            'reformat' => 'data.record.update',
            'delete' => 'data.record.delete',
            'record_new' => 'data.record.create',
            'record_edit' => 'data.record.update',
            'record_delete' => 'data.record.delete',
            'restore_backup' => 'data.record.update',
        ],
        'media' => [
            'index' => 'media.view',
            'references' => 'media.view',
            'folder' => 'media.create',
            'upload' => 'media.upload',
            'delete' => 'media.delete',
            'rename' => 'media.move',
            'clipboard' => 'media.move',
            'paste' => 'media.move',
        ],
        'tools' => [
            'index' => 'tools.view',
            'clear' => 'tools.cache',
            'cache' => 'tools.cache',
            'twig_cache' => 'tools.cache',
        ],
        'trash' => [
            'index' => 'trash.view',
            'restore' => 'trash.update',
            'purge' => 'trash.delete',
            'purge_expired' => 'trash.delete',
            'purge_all' => 'trash.delete',
        ],
    ];

    /**
     * Built-in roles. Defined in code (not in the plugin `config.php`) so
     * permission updates apply immediately: the plugin defaults are cached
     * by the plugin discovery and would otherwise go stale.
     *
     * @var array<string, array<string, mixed>>
     */
    private const array DEFAULT_ROLES = [
        'admin' => [
            'labelKey' => 'roleAdmin',
            'permissions' => ['*'],
        ],
        'editor' => [
            'labelKey' => 'roleEditor',
            'permissions' => [
                'pages.*',
                'media.*',
                'data.view',
                'data.record.*',
                'trash.view',
                'trash.update',
            ],
        ],
    ];

    private const string DEFAULT_ROLE = 'editor';

    /**
     * @return array{roles: array<string, array<string, mixed>>, defaultRole: string}
     */
    public static function defaults(): array
    {
        $roles = self::normalize(self::DEFAULT_ROLES);
        return [
            'roles' => $roles,
            'defaultRole' => self::defaultRole($roles, self::DEFAULT_ROLE),
        ];
    }

    /**
     * Site-configured roles merged over the built-in defaults: a configured
     * role inherits the label of the default role with the same name, and
     * its permissions replace the default list when given.
     *
     * @param array<mixed> $configuredRoles
     * @return array<string, array<string, mixed>>
     */
    public static function withDefaults(array $configuredRoles): array
    {
        $roles = [];
        foreach (self::DEFAULT_ROLES as $name => $definition) {
            $roles[$name] = $definition;
        }
        foreach ($configuredRoles as $name => $definition) {
            if (!is_array($definition)) {
                $roles[$name] = $definition;
                continue;
            }
            $merged = is_array($roles[$name] ?? null) ? $roles[$name] : [];
            foreach (['label', 'labelKey', 'permissions'] as $key) {
                if (array_key_exists($key, $definition)) {
                    $merged[$key] = $definition[$key];
                }
            }
            $roles[$name] = $merged;
        }
        return self::normalize($roles);
    }

    /**
     * @param array<mixed> $roles
     * @return array<string, array<string, mixed>>
     */
    public static function normalize(array $roles): array
    {
        if ($roles === []) {
            throw new InvalidArgumentException('No roles configured.');
        }
        $normalized = [];
        foreach ($roles as $name => $definition) {
            $role = is_string($name) ? trim($name) : '';
            if ($role === '' || preg_match('/^[A-Za-z0-9_.-]+$/', $role) !== 1) {
                throw new InvalidArgumentException('Invalid role.');
            }
            if (!is_array($definition) || !is_array($definition['permissions'] ?? null)) {
                throw new InvalidArgumentException('Invalid role.');
            }
            $permissions = [];
            foreach ($definition['permissions'] as $permission) {
                if (!is_string($permission)) {
                    throw new InvalidArgumentException('Invalid permission.');
                }
                $permission = trim($permission);
                self::validatePermission($permission);
                $permissions[$permission] = true;
            }
            $entry = ['permissions' => array_keys($permissions)];
            foreach (['label', 'labelKey'] as $key) {
                if (isset($definition[$key]) && is_string($definition[$key]) && trim($definition[$key]) !== '') {
                    $entry[$key] = trim($definition[$key]);
                }
            }
            $normalized[$role] = $entry;
        }
        return $normalized;
    }

    /**
     * @param array<string, array<string, mixed>> $roles
     */
    public static function defaultRole(array $roles, string $configured = ''): string
    {
        $configured = trim($configured);
        if ($configured !== '' && isset($roles[$configured])) {
            return $configured;
        }
        if (isset($roles['editor'])) {
            return 'editor';
        }
        return (string)array_key_first($roles);
    }

    /**
     * @param array<string, array<string, mixed>> $roles
     */
    public static function can(array $roles, string $role, string $permission): bool
    {
        foreach ($roles[$role]['permissions'] ?? [] as $grant) {
            if ($grant === '*' || $grant === $permission) {
                return true;
            }
            if (str_ends_with($grant, '.*') && str_starts_with($permission, substr($grant, 0, -1))) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param array<string, mixed> $definition
     */
    public static function label(string $role, array $definition): string
    {
        $label = $definition['label'] ?? '';
        if (is_string($label) && trim($label) !== '') {
            return trim($label);
        }
        return ucfirst(str_replace(['_', '-', '.'], ' ', $role));
    }

    private static function validatePermission(string $permission): void
    {
        $known = self::permissionKeys();
        if ($permission === '*' || in_array($permission, $known, true)) {
            return;
        }
        if (str_ends_with($permission, '.*')) {
            $prefix = substr($permission, 0, -1);
            foreach ($known as $key) {
                if (str_starts_with($key, $prefix)) {
                    return;
                }
            }
        }
        throw new InvalidArgumentException('Invalid permission.');
    }

    /** @return string[] */
    private static function permissionKeys(): array
    {
        $keys = [];
        foreach (self::ROUTE_PERMISSIONS as $actions) {
            foreach ($actions as $permission) {
                $keys[$permission] = true;
            }
        }
        return array_keys($keys);
    }
}
