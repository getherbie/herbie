<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\plugins\admin\AdminPlugin;
use herbie\plugins\admin\support\Responder;
use herbie\plugins\admin\users\RoleService;
use PHPUnit\Framework\Assert;
use ReflectionClass;
use ReflectionClassConstant;
use ReflectionMethod;

/**
 * Guards the permission gate in AdminPlugin::handle(): every dispatched route
 * action must have an entry in RoleService::ROUTE_PERMISSIONS, otherwise a
 * logged-in user without the matching role would be allowed through.
 *
 * @coversNothing
 */
final class AdminRoutePermissionTest extends Unit
{
    /** Routes handled for every authenticated user, before the permission gate. */
    private const array UNRESTRICTED_ACTIONS = ['', 'index', 'password'];

    public function testEveryDispatchedSectionHasAPermissionMapping(): void
    {
        $routes = (new ReflectionClass(AdminPlugin::class))
            ->getConstants(ReflectionClassConstant::IS_PRIVATE)['ROUTES'] ?? [];
        $dispatched = array_merge(['', 'index', 'password'], array_keys($routes));
        $restricted = array_values(array_diff($dispatched, self::UNRESTRICTED_ACTIONS));

        Assert::assertEqualsCanonicalizing(
            array_keys(RoleService::ROUTE_PERMISSIONS),
            $restricted,
            'AdminPlugin::ROUTES dispatches a section that is missing in RoleService::ROUTE_PERMISSIONS.',
        );
    }

    public function testEveryHandlerActionHasAPermissionMapping(): void
    {
        $pluginClass = new ReflectionClass(AdminPlugin::class);
        $routes = $pluginClass->getConstants(ReflectionClassConstant::IS_PRIVATE)['ROUTES'] ?? [];

        foreach (RoleService::ROUTE_PERMISSIONS as $section => $permissions) {
            Assert::assertArrayHasKey(
                $section,
                $routes,
                sprintf('Missing route for section %s in AdminPlugin::ROUTES.', $section),
            );
            [$class, $method] = $routes[$section];
            if (!class_exists($class)) {
                self::fail(sprintf('AdminPlugin::ROUTES references unknown class %s.', $class));
            }
            $reflection = new ReflectionClass($class);

            Assert::assertTrue(
                $reflection->hasMethod($method),
                sprintf('Missing handler method %s::%s().', $class, $method),
            );
            $handled = $this->routeActions($reflection->getMethod($method));

            Assert::assertEqualsCanonicalizing(
                array_keys($permissions),
                $handled,
                sprintf(
                    'Actions of %s::%s() and RoleService::ROUTE_PERMISSIONS[%s] differ.',
                    $class,
                    $method,
                    $section,
                ),
            );
        }
    }

    public function testResponderUrlsCoverEveryDispatchedRoute(): void
    {
        $pluginClass = new ReflectionClass(AdminPlugin::class);
        $routes = $pluginClass->getConstants(ReflectionClassConstant::IS_PRIVATE)['ROUTES'] ?? [];
        $source = $this->source((new ReflectionClass(Responder::class))->getMethod('urls'));
        preg_match_all("/'([a-z]+\\/[a-z_]+)'/", $source, $match);
        $urls = array_unique($match[1]);

        foreach (['index', 'login', 'logout', 'language', 'password'] as $special) {
            Assert::assertStringContainsString("'" . $special . "'", $source, sprintf('Missing special route %s in Responder::urls().', $special));
        }
        foreach ($routes as $section => [$class, $method]) {
            Assert::assertContains($section . '/index', $urls, sprintf('Missing %s/index in Responder::urls().', $section));
            $handled = $this->routeActions((new ReflectionClass($class))->getMethod($method));
            foreach ($handled as $action) {
                Assert::assertContains(
                    $section . '/' . $action,
                    $urls,
                    sprintf('Missing %s/%s in Responder::urls().', $section, $action),
                );
            }
        }
    }

    public function testPermissionMappingsUseKnownNamespaces(): void
    {
        $namespaces = ['pages', 'media', 'data', 'dataschemas', 'pagefields', 'fieldtypes', 'layouts', 'pagetypes', 'contenttypes', 'users', 'tools', 'trash'];

        foreach (RoleService::ROUTE_PERMISSIONS as $section => $permissions) {
            foreach ($permissions as $action => $permission) {
                $namespace = explode('.', $permission)[0];
                Assert::assertContains(
                    $namespace,
                    $namespaces,
                    sprintf('Unknown permission namespace in %s/%s: %s', $section, $action, $permission),
                );
            }
        }
    }

    public function testAdminRoleCanUseEveryMappedPermission(): void
    {
        $roles = RoleService::defaults()['roles'];

        foreach (RoleService::ROUTE_PERMISSIONS as $section => $permissions) {
            foreach ($permissions as $action => $permission) {
                Assert::assertTrue(
                    RoleService::can($roles, 'admin', $permission),
                    sprintf('Admin may not access %s/%s (%s).', $section, $action, $permission),
                );
            }
        }
    }

    public function testEditorRoleIsDeniedDesignUserAndToolAreas(): void
    {
        $roles = RoleService::defaults()['roles'];

        foreach (['pagefields', 'fieldtypes', 'layouts', 'pagetypes', 'contenttypes', 'dataschemas', 'users', 'tools'] as $section) {
            foreach (RoleService::ROUTE_PERMISSIONS[$section] as $action => $permission) {
                Assert::assertFalse(
                    RoleService::can($roles, 'editor', $permission),
                    sprintf('Editor may access restricted route %s/%s (%s).', $section, $action, $permission),
                );
            }
        }

        // Editors may restore trash entries for the areas they manage, but
        // purging permanently stays admin-only.
        Assert::assertTrue(RoleService::can($roles, 'editor', 'trash.view'));
        Assert::assertTrue(RoleService::can($roles, 'editor', 'trash.update'));
        Assert::assertFalse(RoleService::can($roles, 'editor', 'trash.delete'));
    }

    public function testEditorRoleCanManageContentAndExistingDataRecords(): void
    {
        $roles = RoleService::defaults()['roles'];

        foreach (RoleService::ROUTE_PERMISSIONS['pages'] as $permission) {
            Assert::assertTrue(RoleService::can($roles, 'editor', $permission));
        }
        foreach (RoleService::ROUTE_PERMISSIONS['media'] as $permission) {
            Assert::assertTrue(RoleService::can($roles, 'editor', $permission));
        }
        foreach (RoleService::ROUTE_PERMISSIONS['data'] as $action => $permission) {
            $allowed = $permission === 'data.view' || str_starts_with($permission, 'data.record.');
            Assert::assertSame(
                $allowed,
                RoleService::can($roles, 'editor', $permission),
                sprintf('Unexpected editor access to data/%s (%s).', $action, $permission),
            );
        }
    }

    /**
     * Extracts route action names from the three dispatch styles used in the
     * admin plugin: match arms, switch cases and "$action === '...'" checks.
     *
     * @return string[]
     */
    private function routeActions(ReflectionMethod $method): array
    {
        $source = $this->source($method);
        preg_match_all('/\'([^\']*)\'\s*=>\s*\$this->[A-Za-z0-9_]+\(/', $source, $match);
        preg_match_all('/\bcase\s+\'([^\']*)\'\s*:/', $source, $cases);
        preg_match_all('/\$action\s*[!=]==?\s*\'([^\']*)\'/', $source, $checks);

        $actions = array_merge($match[1], $cases[1], $checks[1]);

        return array_values(array_unique($actions));
    }

    private function source(ReflectionMethod $method): string
    {
        $file = $method->getFileName();
        Assert::assertIsString($file);
        $lines = file($file);
        Assert::assertIsArray($lines);

        return implode('', array_slice(
            $lines,
            $method->getStartLine() - 1,
            $method->getEndLine() - $method->getStartLine() + 1,
        ));
    }
}
