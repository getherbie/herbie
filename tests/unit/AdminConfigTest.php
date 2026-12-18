<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\SiteConfigDataLoader;
use PHPUnit\Framework\Assert;

final class AdminConfigTest extends Unit
{
    public function testPluginDefaultsContainGenericPageFieldsOnly(): void
    {
        /** @var array<string, mixed> $config */
        $config = require __DIR__ . '/../../plugins/admin/config.php';

        /** @var array<string, mixed> $fields */
        $fields = $config['pageFields'] ?? [];
        Assert::assertArrayHasKey('title', $fields);
        Assert::assertArrayHasKey('menu_title', $fields);
        Assert::assertArrayHasKey('layout', $fields);
        Assert::assertArrayHasKey('format', $fields);
        Assert::assertSame('pageformat', $fields['format']['type'] ?? null);
        Assert::assertArrayNotHasKey('items', $fields['format'] ?? []);
        Assert::assertArrayHasKey('type', $fields);
        Assert::assertSame('pagetype', $fields['type']['type'] ?? null);
        Assert::assertArrayHasKey('page', $config['pageTypes'] ?? []);
        Assert::assertSame([
            'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
            'hidden', 'redirect', 'date', 'created', 'modified',
            'format', 'keep_extension', 'content_type', 'twig', 'cached',
            'tags', 'categories', 'authors',
        ], $config['pageTypes']['page']['fields'] ?? null);
        Assert::assertArrayNotHasKey('items', $fields['type'] ?? []);
        Assert::assertSame('contenttype', $fields['content_type']['type'] ?? null);
        Assert::assertArrayHasKey('text/html', $config['contentTypes'] ?? []);
        Assert::assertArrayNotHasKey('items', $fields['content_type'] ?? []);
        Assert::assertArrayNotHasKey('image', $fields);
        Assert::assertSame([], $config['dataSchemas'] ?? null);
    }

    public function testPluginDefaultsAllowVideoAndOfficeUploads(): void
    {
        /** @var array<string, mixed> $config */
        $config = require __DIR__ . '/../../plugins/admin/config.php';

        Assert::assertSame(
            'png,jpg,jpeg,gif,webp,avif,svg,pdf,txt,md,csv,zip,mp4,webm,mov,docx,xlsx,pptx,odt,ods',
            $config['mediaExtensions'] ?? null,
        );

        $extensions = explode(',', (string)($config['mediaExtensions'] ?? ''));
        foreach (['php', 'phtml', 'phar', 'html', 'htm', 'js', 'exe', 'sh'] as $blocked) {
            Assert::assertNotContains($blocked, $extensions);
        }
    }

    public function testPluginDefaultsLoginThrottleValues(): void
    {
        /** @var array<string, mixed> $config */
        $config = require __DIR__ . '/../../plugins/admin/config.php';

        Assert::assertSame(5, $config['loginMaxAttempts'] ?? null);
        Assert::assertSame(900, $config['loginLockoutSeconds'] ?? null);
        Assert::assertSame(30, $config['loginIpMaxAttempts'] ?? null);
    }

    public function testSiteConfigContainsSiteSpecificSchemasOnly(): void
    {
        /** @var array<string, mixed> $dist */
        $dist = require __DIR__ . '/../../website/site/config/main.dist.php';

        // The dist template is the slim bootstrap config: the managed
        // sections live in site/config/data/*.json and are assembled by
        // the loader. The users template is users.dist.json.
        Assert::assertArrayNotHasKey('admin', $dist['plugins'] ?? []);
        $usersDist = json_decode((string)file_get_contents(dirname(__DIR__, 2) . '/website/site/config/data/users.dist.json'), true);
        // Same shape as users.json: full profile fields, placeholder hash.
        Assert::assertSame('<plugin_admin_password_hash>', $usersDist['admin']['password'] ?? null);
        foreach (['language', 'firstName', 'lastName', 'avatar', 'email', 'role', 'readOnly'] as $key) {
            Assert::assertArrayHasKey($key, $usersDist['admin'] ?? []);
        }
        $sitePath = dirname(__DIR__, 2) . '/website/site';
        /** @var array<string, mixed> $config */
        $config = (new SiteConfigDataLoader($sitePath, null, true))->apply($dist);

        /** @var array<string, mixed> $admin */
        $admin = $config['plugins']['admin'] ?? [];
        Assert::assertArrayNotHasKey('title', $admin['pageFields'] ?? []);
        Assert::assertSame('mediaimage', $admin['pageFields']['image']['type'] ?? null);
        Assert::assertArrayHasKey('doc.twig', $admin['layouts'] ?? []);
        Assert::assertSame(['page' => ['label' => 'Page', 'fields' => [
            'menu_title', 'excerpt', 'status', 'publish_at', 'unpublish_at',
            'hidden', 'redirect', 'date', 'created', 'modified',
            'format', 'keep_extension', 'content_type', 'twig', 'cached',
            'tags', 'categories', 'authors', 'image',
        ]]], $admin['pageTypes'] ?? null);
        Assert::assertArrayNotHasKey('contentTypes', $admin);
        Assert::assertArrayHasKey('status', $admin['dataSchemas']['plugins']['config'] ?? []);
    }
}
