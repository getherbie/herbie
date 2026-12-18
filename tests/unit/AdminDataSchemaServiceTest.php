<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\trash\TrashService;
use herbie\SiteConfigDataLoader;
use InvalidArgumentException;
use PHPUnit\Framework\Assert;
use RuntimeException;

/**
 * @coversDefaultClass \herbie\plugins\admin\data\DataSchemaService
 */
final class AdminDataSchemaServiceTest extends Unit
{
    private string $root;
    private string $configPath;
    private DataSchemaService $service;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-admin-schema-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/config', 0755, true);
        $this->configPath = $this->root . '/config/main.php';
        file_put_contents($this->configPath, <<<'PHP'
<?php

$isProduction = false;

return [
    'language' => 'de',
    'plugins' => [
        'admin' => [],
    ],
];
PHP);
        mkdir($this->root . '/config/data', 0755, true);
        file_put_contents(
            $this->root . '/config/data/users.json',
            '{"admin":"$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy"}' . "\n",
        );
        mkdir($this->root . '/config/data/schemas', 0755, true);
        file_put_contents(
            $this->root . '/config/data/schemas/menu.json',
            '{"route":{"label":"Route","type":"text"}}' . "\n",
        );
        $alias = new Alias(['@site' => $this->root]);
        $this->service = new DataSchemaService($alias, [], new TrashService($alias));
    }

    protected function _after(): void
    {
        $remove = function (string $dir) use (&$remove): void {
            foreach (scandir($dir) ?: [] as $entry) {
                if ($entry === '.' || $entry === '..') {
                    continue;
                }
                $path = $dir . '/' . $entry;
                if (is_dir($path) && !is_link($path)) {
                    $remove($path);
                } else {
                    unlink($path);
                }
            }
            rmdir($dir);
        };
        $remove($this->root);
    }

    /** Assembled site config: slim main.php with JSON sections applied. */
    private function siteConfig(): array
    {
        $config = require $this->configPath;
        return (new SiteConfigDataLoader($this->root, null, true))->apply($config);
    }

    /**
     * @covers ::schema
     */
    public function testSchemaBuildsTypedFields(): void
    {
        $schema = $this->service->schema([
            [
                'key' => 'title',
                'label' => 'Title',
                'type' => 'text',
                'group' => 'General',
            ],
            [
                'key' => 'format',
                'label' => 'Format',
                'type' => 'dropdownlist',
                'items' => "markdown: Markdown\nraw: Raw",
            ],
            [
                'key' => 'params',
                'label' => 'Parameters',
                'type' => 'matrix',
                'config' => "name: text\nvalue: text",
            ],
        ]);

        $this->assertSame([
            'title' => ['label' => 'Title', 'type' => 'text', 'group' => 'General'],
            'format' => [
                'label' => 'Format',
                'type' => 'dropdownlist',
                'items' => ['markdown' => 'Markdown', 'raw' => 'Raw'],
            ],
            'params' => [
                'label' => 'Parameters',
                'type' => 'matrix',
                'config' => [
                    'name' => ['type' => 'text'],
                    'value' => ['type' => 'text'],
                ],
            ],
        ], $schema);
    }

    /**
     * Matrix columns of a selection type could never hold a value (they
     * carry no items list), and a nested matrix has no column config.
     *
     * @covers ::schema
     */
    public function testSchemaRejectsSelectionAndNestedMatrixColumns(): void
    {
        foreach (['dropdownlist', 'radiolist', 'checkboxlist', 'togglegroup', 'matrix'] as $columnType) {
            try {
                $this->service->schema([
                    ['key' => 'params', 'type' => 'matrix', 'config' => 'choice: ' . $columnType],
                ]);
                Assert::fail('Matrix column type "' . $columnType . '" was accepted.');
            } catch (InvalidArgumentException $e) {
                Assert::assertSame('Invalid matrix fields.', $e->getMessage(), $columnType);
            }
        }
    }

    /**
     * @covers ::dataFieldTypes
     * @covers ::schema
     */
    public function testPackageOneTypesAreAvailableWithConstraints(): void
    {
        foreach (['number', 'email', 'url', 'tel', 'password', 'color', 'range', 'togglegroup'] as $type) {
            $this->assertArrayHasKey($type, $this->service->dataFieldTypes());
        }

        $schema = $this->service->schema([
            ['key' => 'price', 'type' => 'number', 'min' => '1', 'max' => '10', 'step' => '0.5'],
            ['key' => 'code', 'type' => 'text', 'pattern' => '[A-Z]+'],
            ['key' => 'mode', 'type' => 'togglegroup', 'items' => "on: On\noff: Off"],
        ]);

        $this->assertSame(
            ['label' => 'price', 'type' => 'number', 'min' => 1, 'max' => 10, 'step' => 0.5],
            $schema['price'],
        );
        $this->assertSame(
            ['label' => 'code', 'type' => 'text', 'pattern' => '[A-Z]+'],
            $schema['code'],
        );
        $this->assertSame(
            ['label' => 'mode', 'type' => 'togglegroup', 'items' => ['on' => 'On', 'off' => 'Off']],
            $schema['mode'],
        );

        $this->expectSchemaInvalid([
            ['key' => 'price', 'type' => 'range', 'min' => '10', 'max' => '1'],
        ], 'Invalid field constraints.');
    }

    /**
     * @covers ::dataFieldTypes
     * @covers ::schema
     */
    public function testDateTypeIsAvailable(): void
    {
        $this->assertArrayHasKey('date', $this->service->dataFieldTypes());
        $this->assertArrayHasKey('datetime', $this->service->dataFieldTypes());
        $this->assertSame(
            ['published' => ['label' => 'Published', 'type' => 'date']],
            $this->service->schema([['key' => 'published', 'label' => 'Published', 'type' => 'date']]),
        );
    }

    /**
     * @covers ::schema
     */
    public function testSchemaRejectsInvalidKeys(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->schema([['key' => 'Bad-Key', 'type' => 'text']]);
    }

    /**
     * @covers ::schema
     */
    public function testSchemaRequiresAtLeastOneField(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->service->schema([]);
    }

    /**
     * @covers ::save
     */
    public function testSaveAddsSchemaAndKeepsSiteConfig(): void
    {
        $schema = $this->service->schema([
            ['key' => 'name', 'label' => 'Name', 'type' => 'text'],
            ['key' => 'enabled', 'label' => 'Enabled', 'type' => 'checkbox'],
        ]);

        $this->service->save('events.yml', $schema);

        $source = (string)file_get_contents($this->configPath);
        $this->assertStringContainsString('$isProduction = false;', $source);
        $this->assertStringNotContainsString("'dataSchemas' =>", $source);
        $this->assertFileExists($this->root . '/config/data/schemas/menu.json');
        $config = $this->siteConfig();
        $this->assertSame($schema, $config['plugins']['admin']['dataSchemas']['events']['config']);
        $this->assertSame('text', $config['plugins']['admin']['dataSchemas']['menu']['config']['route']['type']);
    }

    /**
     * @covers ::save
     */
    public function testSaveCreatesMissingDataSection(): void
    {
        file_put_contents($this->configPath, <<<'PHP'
<?php

return [
    'plugins' => [
        'admin' => [
            'users' => ['admin' => '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy'],
        ],
    ],
];
PHP);
        $schema = $this->service->schema([['key' => 'name', 'type' => 'text']]);

        $this->service->save('events.yml', $schema);

        $config = $this->siteConfig();
        $this->assertSame($schema, $config['plugins']['admin']['dataSchemas']['events']['config'] ?? null);
    }

    /**
     * @covers ::save
     */
    public function testSaveCreatesMissingPluginSection(): void
    {
        file_put_contents($this->configPath, <<<'PHP'
<?php

return [
    'plugins' => [
        'imagine' => [],
    ],
];
PHP);
        $schema = $this->service->schema([['key' => 'name', 'type' => 'text']]);

        $this->service->save('events.yml', $schema);

        $config = $this->siteConfig();
        $this->assertSame([], $config['plugins']['imagine']);
        $this->assertSame($schema, $config['plugins']['admin']['dataSchemas']['events']['config'] ?? null);
    }

    /**
     * @covers ::save
     */
    public function testSaveRejectsDuplicateSchema(): void
    {
        $schema = $this->service->schema([['key' => 'name', 'type' => 'text']]);
        $this->service->save('events.yml', $schema);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Data schema already exists.');
        $this->service->save('events.yml', $schema);
    }

    /**
     * @covers ::remove
     */
    public function testRemoveDeletesStaleSchemaAndKeepsOtherEntries(): void
    {
        $schema = $this->service->schema([['key' => 'name', 'type' => 'text']]);
        $this->service->save('events.yml', $schema);

        $this->assertTrue($this->service->remove('events.yml'));
        $config = $this->siteConfig();
        $this->assertArrayNotHasKey('events', $config['plugins']['admin']['dataSchemas']);
        $this->assertArrayHasKey('menu', $config['plugins']['admin']['dataSchemas']);
        $this->assertFalse($this->service->remove('events.yml'));
    }

    /**
     * @covers ::renameSchema
     * @covers ::schemaFor
     */
    public function testRenameSchemaMovesEntryToNewKey(): void
    {
        $this->assertTrue($this->service->renameSchema('menu.yml', 'nav.yml'));

        $this->assertSame(
            ['route' => ['label' => 'Route', 'type' => 'text']],
            $this->service->schemaFor('nav.yml'),
        );
        $this->assertNull($this->service->schemaFor('menu.yml'));
        $config = $this->siteConfig();
        $this->assertArrayHasKey('nav', $config['plugins']['admin']['dataSchemas']);
        $this->assertArrayNotHasKey('menu', $config['plugins']['admin']['dataSchemas']);
    }

    /**
     * @covers ::renameSchema
     */
    public function testRenameSchemaReturnsFalseWithoutEntry(): void
    {
        $before = (string)file_get_contents($this->configPath);

        $this->assertFalse($this->service->renameSchema('missing.yml', 'nav.yml'));
        $this->assertSame($before, (string)file_get_contents($this->configPath));
    }

    /**
     * @covers ::schemaFor
     * @covers ::update
     */
    public function testUpdateReplacesSchemaAndKeepsOtherEntries(): void
    {
        $this->assertSame(
            ['route' => ['label' => 'Route', 'type' => 'text']],
            $this->service->schemaFor('menu.yml'),
        );
        $schema = $this->service->schema([['key' => 'title', 'label' => 'Title', 'type' => 'text']]);

        $this->assertTrue($this->service->update('menu.yml', $schema));
        $config = $this->siteConfig();
        $this->assertSame($schema, $config['plugins']['admin']['dataSchemas']['menu']['config']);
        $this->assertNull($this->service->schemaFor('missing.yml'));
        $this->assertFalse($this->service->update('missing.yml', $schema));
    }

    /**
     * @covers ::orphans
     */
    public function testOrphansFindsConfigNamesWithoutDataFiles(): void
    {
        $this->assertSame(['menu'], $this->service->orphans([]));
        $this->assertSame([], $this->service->orphans(['menu.yaml']));
    }

    /**
     * @covers ::savePasswordHash
     */
    public function testSaveCredentialReplacesHashAndKeepsSiteConfig(): void
    {
        $hash = password_hash('newsecret', PASSWORD_DEFAULT);
        $this->service->savePasswordHash('admin', $hash);
        $config = $this->siteConfig();

        $this->assertSame(
            ['password' => $hash, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
            $config['plugins']['admin']['users']['admin'],
        );
        $this->assertSame('de', $config['language']);
        $this->assertArrayHasKey('menu', $config['plugins']['admin']['dataSchemas']);
        $this->assertStringContainsString('$isProduction = false;', (string)file_get_contents($this->configPath));
    }

    /**
     * @covers ::savePasswordHash
     */
    public function testSaveCredentialAcceptsPortableBcryptHash(): void
    {
        $hash = '$2b' . substr(password_hash('newsecret', PASSWORD_DEFAULT), 3);
        $this->service->savePasswordHash('admin', $hash);
        $config = $this->siteConfig();

        $this->assertSame($hash, $config['plugins']['admin']['users']['admin']['password']);
    }

    /**
     * @covers ::savePasswordHash
     */
    public function testSaveCredentialRejectsPlainTextAndUnknownUser(): void
    {
        $before = (string)file_get_contents($this->configPath);

        try {
            $this->service->savePasswordHash('admin', 'secret');
            $this->fail('Plain text password was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid password hash.', $e->getMessage());
        }
        $this->assertSame($before, file_get_contents($this->configPath));

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('User not found.');
        $this->service->savePasswordHash('missing', password_hash('secret', PASSWORD_DEFAULT));
    }

    /**
     * @covers ::users
     * @covers ::saveUser
     */
    public function testUsersNormalizesLegacyHashAndSavesStructuredUser(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        Assert::assertSame([
            'admin' => ['password' => $hash, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
        ], $this->service->users());

        $user = ['password' => $hash, 'language' => 'it', 'role' => 'editor'];
        $this->service->saveUser('editor', $user);

        $config = $this->siteConfig();
        Assert::assertSame($user, $config['plugins']['admin']['users']['editor']);
        Assert::assertSame([
            'admin' => ['password' => $hash, 'language' => '', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => '', 'role' => 'admin', 'readOnly' => false],
            'editor' => [
                'password' => $hash,
                'language' => 'it',
                'firstName' => '',
                'lastName' => '',
                'avatar' => '',
                'email' => '',
                'role' => 'editor',
                'readOnly' => false,
            ],
        ], $this->service->users());
    }

    /**
     * @covers ::saveUser
     * @covers ::updateUser
     * @covers ::removeUser
     */
    public function testUserCanBeUpdatedAndRemoved(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $this->service->saveUser('editor', ['password' => $hash, 'language' => 'de', 'role' => 'editor']);

        $updated = ['password' => $hash, 'language' => 'fr', 'firstName' => '', 'lastName' => '', 'avatar' => '', 'email' => 'editor@example.com', 'role' => 'editor', 'readOnly' => false];
        Assert::assertTrue($this->service->updateUser('editor', $updated));
        Assert::assertSame($updated, $this->service->users()['editor']);
        Assert::assertFalse($this->service->updateUser('missing', $updated));

        Assert::assertTrue($this->service->removeUser('editor'));
        Assert::assertArrayNotHasKey('editor', $this->service->users());
        Assert::assertFalse($this->service->removeUser('editor'));
    }

    /**
     * @covers ::saveUser
     */
    public function testSaveUserRejectsDuplicateAndInvalidInput(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('User already exists.');
        $this->service->saveUser('admin', ['password' => $hash, 'language' => 'de']);
    }

    /**
     * @covers ::saveUser
     */
    public function testSaveUserRejectsInvalidRole(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid role.');
        $this->service->saveUser('author', ['password' => $hash, 'role' => 'author']);
    }

    /**
     * @covers ::saveUser
     * @covers ::updateUser
     * @covers ::assertEmailAvailable
     */
    public function testSaveAndUpdateUserRejectDuplicateEmail(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $this->service->saveUser('editor', [
            'password' => $hash,
            'language' => 'de',
            'role' => 'editor',
            'email' => 'shared@example.com',
        ]);
        $this->service->saveUser('other', [
            'password' => $hash,
            'language' => 'de',
            'role' => 'editor',
            'email' => 'other@example.com',
        ]);

        // A new account must not take over another account's address
        // (comparison is case-insensitive).
        try {
            $this->service->saveUser('third', [
                'password' => $hash,
                'language' => 'de',
                'role' => 'editor',
                'email' => 'Shared@Example.com',
            ]);
            $this->fail('Duplicate email was accepted for a new user.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Email already in use.', $e->getMessage());
        }

        // Changing an existing account to a taken address is rejected too.
        $other = $this->service->users()['other'];
        $other['email'] = 'shared@example.com';
        try {
            $this->service->updateUser('other', $other);
            $this->fail('Duplicate email was accepted on update.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Email already in use.', $e->getMessage());
        }

        // Keeping the account's own address passes, as before.
        $editor = $this->service->users()['editor'];
        $editor['language'] = 'fr';
        Assert::assertTrue($this->service->updateUser('editor', $editor));
        Assert::assertSame('shared@example.com', $this->service->users()['editor']['email']);
    }

    /**
     * @covers ::savePasswordHash
     * @covers ::updateUser
     * @covers ::assertEmailAvailable
     */
    public function testLegacyDuplicateEmailsStaySavable(): void
    {
        // Simulate a pre-existing config in which two accounts already
        // share one address: unrelated saves (password hash, language)
        // must keep working, only taking over the address is rejected.
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        file_put_contents($this->root . '/config/data/users.json', json_encode([
            'admin' => ['password' => $hash, 'email' => 'shared@example.com', 'role' => 'admin'],
            'editor' => ['password' => $hash, 'email' => 'shared@example.com', 'role' => 'editor'],
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) . "\n");

        $newHash = password_hash('newsecret', PASSWORD_DEFAULT);
        $this->service->savePasswordHash('editor', $newHash);
        Assert::assertTrue(password_verify('newsecret', $this->service->users()['editor']['password']));
        Assert::assertSame('shared@example.com', $this->service->users()['editor']['email']);
    }

    /**
     * @covers ::saveUser
     * @covers ::updateUser
     */
    public function testConfigWritesKeepBackupOfPreviousVersion(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $usersPath = $this->root . '/config/data/users.json';
        $before = (string)file_get_contents($usersPath);
        $this->service->saveUser('editor', ['password' => $hash, 'language' => 'de', 'role' => 'editor']);

        // The previous users.json version is backed up before the write
        // (last five versions).
        $backupDir = $this->root . '/runtime/admin-backups/config-data/users.json';
        $backups = glob($backupDir . '/*.backup.json') ?: [];
        Assert::assertCount(1, $backups);
        Assert::assertSame($before, (string)file_get_contents($backups[0]));

        // Further writes prune to the last five versions.
        $editor = $this->service->users()['editor'];
        foreach (['fr', 'it', 'en', 'de', 'fr', 'it'] as $language) {
            $editor['language'] = $language;
            $this->service->updateUser('editor', $editor);
            $editor = $this->service->users()['editor'];
        }
        Assert::assertCount(5, glob($backupDir . '/*.backup.json') ?: []);
    }

    /**
     * @covers ::savePasswordHash
     */
    public function testSaveCredentialPreservesUserLanguage(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';
        $this->service->saveUser('editor', ['password' => $hash, 'language' => 'en']);
        $newHash = password_hash('newsecret', PASSWORD_DEFAULT);
        $this->service->savePasswordHash('editor', $newHash);

        Assert::assertSame([
            'password' => $newHash,
            'language' => 'en',
            'firstName' => '',
            'lastName' => '',
            'avatar' => '',
            'email' => '',
            'role' => 'admin',
            'readOnly' => false,
        ], $this->service->users()['editor']);
    }

    /**
     * @covers ::pageFields
     */
    public function testPageFieldsReturnsEmptyListWithoutSection(): void
    {
        $this->assertSame([], $this->service->pageFields());
    }

    /**
     * @covers ::pageFields
     * @covers ::savePageField
     */
    public function testSavePageFieldCreatesSectionAndKeepsSiteConfig(): void
    {
        $field = ['label' => 'Image', 'type' => 'mediaimage', 'group' => 'Media'];
        $this->service->savePageField('image', $field);

        $config = $this->siteConfig();
        $this->assertSame($field, $config['plugins']['admin']['pageFields']['image']);
        $this->assertSame(['image' => $field], $this->service->pageFields());
        $this->assertSame('de', $config['language']);
        $this->assertArrayHasKey('menu', $config['plugins']['admin']['dataSchemas']);
        $this->assertStringContainsString('$isProduction = false;', (string)file_get_contents($this->configPath));
    }

    /**
     * @covers ::savePageField
     */
    public function testSavePageFieldRejectsDuplicateAndInvalidKeys(): void
    {
        $this->service->savePageField('image', ['label' => 'Image', 'type' => 'mediaimage']);

        try {
            $this->service->savePageField('image', ['label' => 'Other', 'type' => 'text']);
            $this->fail('Duplicate field key was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Duplicate field key.', $e->getMessage());
        }

        try {
            $this->service->savePageField('Bad-Key', ['label' => 'Bad', 'type' => 'text']);
            $this->fail('Invalid field key was accepted.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame('Invalid field key.', $e->getMessage());
        }

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Invalid field key.');
        $this->service->savePageField('title!', ['label' => 'Bad', 'type' => 'text']);
    }

    /**
     * @covers ::savePageField
     */
    public function testSavePageFieldIgnoresNestedKeys(): void
    {
        $this->service->savePageField('image', ['label' => 'Image', 'type' => 'mediaimage']);
        $this->service->savePageField('label', ['label' => 'Label', 'type' => 'text']);

        $this->assertSame(['image', 'label'], array_keys($this->service->pageFields()));
    }

    /**
     * @covers ::updatePageField
     * @covers ::removePageField
     */
    public function testPageFieldCanBeUpdatedAndRemoved(): void
    {
        $this->service->savePageField('image', ['label' => 'Image', 'type' => 'mediaimage']);
        $updated = ['label' => 'Teaser image', 'type' => 'mediaimage', 'group' => 'Media'];

        $this->assertTrue($this->service->updatePageField('image', $updated));
        $this->assertSame(['image' => $updated], $this->service->pageFields());
        $this->assertFalse($this->service->updatePageField('missing', $updated));

        $this->assertTrue($this->service->removePageField('image'));
        $this->assertSame([], $this->service->pageFields());
        $this->assertFalse($this->service->removePageField('image'));
    }

    /**
     * @covers ::layouts
     */
    public function testLayoutsReturnsEmptyListWithoutSection(): void
    {
        $this->assertSame([], $this->service->layouts());
    }

    /**
     * @covers ::layouts
     * @covers ::saveLayout
     */
    public function testSaveLayoutCreatesSectionAndKeepsSiteConfig(): void
    {
        $layout = ['segments' => ['' => 'Content']];
        $this->service->saveLayout('default.twig', $layout);

        $config = $this->siteConfig();
        $this->assertSame($layout, $config['plugins']['admin']['layouts']['default.twig']);
        $this->assertSame(['default.twig' => $layout], $this->service->layouts());
        $this->assertSame('de', $config['language']);
        $this->assertArrayHasKey('menu', $config['plugins']['admin']['dataSchemas']);
        $this->assertStringContainsString('$isProduction = false;', (string)file_get_contents($this->configPath));
    }

    /**
     * @covers ::saveLayout
     */
    public function testSaveLayoutRejectsDuplicateKey(): void
    {
        $layout = ['segments' => ['' => 'Content']];
        $this->service->saveLayout('default.twig', $layout);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Layout already exists.');
        $this->service->saveLayout('default.twig', $layout);
    }

    /**
     * @covers ::updateLayout
     * @covers ::removeLayout
     */
    public function testLayoutCanBeUpdatedAndRemoved(): void
    {
        $this->service->saveLayout('default.twig', ['segments' => ['' => 'Content']]);
        $updated = ['segments' => ['' => 'Content', 'sidebar' => 'Sidebar']];

        $this->assertTrue($this->service->updateLayout('default.twig', $updated));
        $this->assertSame(['default.twig' => $updated], $this->service->layouts());
        $this->assertFalse($this->service->updateLayout('missing.twig', $updated));

        $this->assertTrue($this->service->removeLayout('default.twig'));
        $this->assertSame([], $this->service->layouts());
        $this->assertFalse($this->service->removeLayout('default.twig'));
    }

    /**
     * @covers ::pageTypes
     */
    public function testPageTypesReturnsEmptyListWithoutSection(): void
    {
        $this->assertSame([], $this->service->pageTypes());
    }

    /**
     * @covers ::pageTypes
     * @covers ::savePageType
     */
    public function testSavePageTypeCreatesSectionAndKeepsSiteConfig(): void
    {
        $type = ['label' => 'Recipe'];
        $this->service->savePageType('recipe', $type);

        $config = $this->siteConfig();
        $this->assertSame($type, $config['plugins']['admin']['pageTypes']['recipe']);
        $this->assertSame(['recipe' => $type], $this->service->pageTypes());
        $this->assertSame('de', $config['language']);
        $this->assertArrayHasKey('menu', $config['plugins']['admin']['dataSchemas']);
        $this->assertStringContainsString('$isProduction = false;', (string)file_get_contents($this->configPath));
    }

    /**
     * @covers ::removePageField
     */
    public function testRemovePageFieldDropsPageTypeReferences(): void
    {
        $this->service->savePageField('price', ['label' => 'Price', 'type' => 'number']);
        $this->service->savePageField('teaser', ['label' => 'Teaser', 'type' => 'textarea']);
        $this->service->savePageType('event', ['label' => 'Event', 'fields' => ['price', 'teaser']]);

        $this->assertTrue($this->service->removePageField('price'));
        $config = $this->siteConfig();
        $this->assertArrayNotHasKey('price', $config['plugins']['admin']['pageFields'] ?? []);
        $this->assertSame(['teaser'], $config['plugins']['admin']['pageTypes']['event']['fields'] ?? null);

        $this->assertTrue($this->service->removePageField('teaser'));
        $config = $this->siteConfig();
        $this->assertSame(['label' => 'Event'], $config['plugins']['admin']['pageTypes']['event'] ?? null);
    }

    /**
     * @covers ::savePageType
     */
    public function testSavePageTypeRejectsDuplicateValue(): void
    {
        $this->service->savePageType('recipe', ['label' => 'Recipe']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Page type already exists.');
        $this->service->savePageType('recipe', ['label' => 'Another recipe']);
    }

    /**
     * @covers ::savePageType
     */
    public function testSavePageTypeAddsEntityFileAndKeepsMainConfig(): void
    {
        mkdir($this->root . '/config/data/page-types', 0755, true);
        file_put_contents($this->root . '/config/data/page-types/xxx.json', '{"label":"XXX"}' . "\n");

        $this->service->savePageType('recipe', ['label' => 'Recipe']);

        $source = (string)file_get_contents($this->configPath);
        $this->assertStringNotContainsString("'pageTypes' =>", $source);
        $config = $this->siteConfig();
        // Entity files assemble in filename order.
        $this->assertSame(
            ['recipe' => ['label' => 'Recipe'], 'xxx' => ['label' => 'XXX']],
            $config['plugins']['admin']['pageTypes'],
        );
    }

    /**
     * @covers ::updatePageType
     * @covers ::removePageType
     */
    public function testPageTypeCanBeUpdatedAndRemoved(): void
    {
        $this->service->savePageType('recipe', ['label' => 'Recipe']);

        $this->assertTrue($this->service->updatePageType('recipe', ['label' => 'Recipes']));
        $this->assertSame(['recipe' => ['label' => 'Recipes']], $this->service->pageTypes());
        $this->assertFalse($this->service->updatePageType('missing', ['label' => 'Missing']));

        $this->assertTrue($this->service->removePageType('recipe'));
        $this->assertSame([], $this->service->pageTypes());
        $this->assertFalse($this->service->removePageType('recipe'));
    }

    /**
     * @covers ::contentTypes
     * @covers ::saveContentType
     * @covers ::updateContentType
     * @covers ::removeContentType
     */
    public function testContentTypeCanBeSavedUpdatedAndRemoved(): void
    {
        $this->assertSame([], $this->service->contentTypes());

        $this->service->saveContentType('text/html', ['label' => 'HTML']);
        $config = $this->siteConfig();
        $this->assertSame(['label' => 'HTML'], $config['plugins']['admin']['contentTypes']['text/html'] ?? null);
        $this->assertSame(['text/html' => ['label' => 'HTML']], $this->service->contentTypes());

        $this->assertTrue($this->service->updateContentType('text/html', ['label' => 'Web page']));
        $this->assertSame(['text/html' => ['label' => 'Web page']], $this->service->contentTypes());
        $this->assertFalse($this->service->updateContentType('missing', ['label' => 'Missing']));

        $this->assertTrue($this->service->removeContentType('text/html'));
        $this->assertSame([], $this->service->contentTypes());
        $this->assertFalse($this->service->removeContentType('text/html'));
    }

    /**
     * @covers ::saveContentType
     */
    public function testSaveContentTypeRejectsDuplicate(): void
    {
        $this->service->saveContentType('text/html', ['label' => 'HTML']);

        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Content type already exists.');
        $this->service->saveContentType('text/html', ['label' => 'Duplicate']);
    }

    /**
     * @covers ::schema
     */
    public function testSchemaTrimsValuesAndDefaultsLabelAndType(): void
    {
        $schema = $this->service->schema([
            'not-a-row',
            ['key' => '   ', 'type' => 'text'],
            [
                'key' => ' title ',
                'label' => '  Title  ',
                'type' => 'text',
                'group' => ' General ',
                'placeholder' => '   ',
                'hint' => ' Hint ',
            ],
            ['key' => 'enabled', 'label' => '   '],
        ]);

        $this->assertSame([
            'title' => ['label' => 'Title', 'type' => 'text', 'group' => 'General', 'hint' => 'Hint'],
            'enabled' => ['label' => 'enabled', 'type' => 'text'],
        ], $schema);
    }

    /**
     * @covers ::schema
     */
    public function testSchemaRejectsTrailingKeyCharactersDuplicatesAndBadTypes(): void
    {
        $this->expectSchemaInvalid([['key' => 'title!', 'type' => 'text']], 'Invalid field key.');
        $this->expectSchemaInvalid([['key' => 'title-x', 'type' => 'text']], 'Invalid field key.');
        $this->expectSchemaInvalid([['key' => 'title', 'type' => 'bogus']], 'Invalid field type.');
        $this->expectSchemaInvalid([
            ['key' => 'title', 'type' => 'text'],
            ['key' => ' title ', 'type' => 'text'],
        ], 'Duplicate field key.');
        $this->expectSchemaInvalid([
            ['key' => 'params', 'type' => 'matrix', 'config' => "name: bogus"],
        ], 'Invalid matrix fields.');
    }

    /**
     * @covers ::schema
     */
    public function testSchemaMapTrimsPartsAndKeepsColonsInLabels(): void
    {
        $schema = $this->service->schema([[
            'key' => 'format',
            'type' => 'dropdownlist',
            'items' => " markdown : Markdown: Raw \n\n   \n html: HTML ",
        ]]);

        $this->assertSame(['markdown' => 'Markdown: Raw', 'html' => 'HTML'], $schema['format']['items']);

        $this->expectSchemaInvalid([
            ['key' => 'format', 'type' => 'dropdownlist', 'items' => "markdown"],
        ], 'Invalid field options.');
        $this->expectSchemaInvalid([
            ['key' => 'format', 'type' => 'dropdownlist', 'items' => "a: A\n a : Again"],
        ], 'Invalid field options.');
        $this->expectSchemaInvalid([
            ['key' => 'format', 'type' => 'dropdownlist', 'items' => "a:   "],
        ], 'Invalid field options.');
        $this->expectSchemaInvalid([
            ['key' => 'format', 'type' => 'dropdownlist', 'items' => ""],
        ], 'Invalid field options.');
    }

    /**
     * @covers ::saveUser
     * @covers ::updateUser
     * @covers ::savePasswordHash
     */
    public function testUserWritesRejectInvalidUsernameLanguageAndHash(): void
    {
        $hash = '$2y$12$8/h6.adtyw3RmSUYBSd2POBH1vmx0KZJFa2clwKemiVyWVKDsuTQy';

        $this->expectUserInvalid(
            fn() => $this->service->saveUser('bad name', ['password' => $hash, 'language' => 'de']),
            'Invalid user name.',
        );
        $this->expectUserInvalid(
            fn() => $this->service->saveUser('editor', ['password' => $hash, 'language' => 'es']),
            'Unsupported language.',
        );

        $this->service->saveUser('editor', ['password' => $hash, 'language' => 'de']);
        $before = (string)file_get_contents($this->configPath);

        $this->expectUserInvalid(
            fn() => $this->service->updateUser('bad name', ['password' => $hash, 'language' => 'de']),
            'Invalid user name.',
        );
        $this->expectUserInvalid(
            fn() => $this->service->updateUser('editor', ['password' => $hash, 'language' => 'es']),
            'Unsupported language.',
        );
        $this->expectUserInvalid(
            fn() => $this->service->updateUser('editor', ['password' => 'secret', 'language' => 'de']),
            'Invalid password hash.',
        );
        $this->expectUserInvalid(
            fn() => $this->service->savePasswordHash('bad name', $hash),
            'Invalid user name.',
        );
        $this->assertSame($before, (string)file_get_contents($this->configPath));
    }

    /**
     * @covers ::schemaFor
     * @covers ::save
     */
    public function testSchemaNamesWithRegexCharactersAreMatchedLiterally(): void
    {
        file_put_contents(
            $this->root . '/config/data/schemas/menuXtest.json',
            '{"route":{"label":"Route","type":"text"}}' . "\n",
        );
        file_put_contents(
            $this->root . '/config/data/schemas/menu-test.json',
            '{"path":{"label":"Path","type":"text"}}' . "\n",
        );

        $this->assertNull($this->service->schemaFor('menu.test.yml'));
        $this->assertSame(
            ['path' => ['label' => 'Path', 'type' => 'text']],
            $this->service->schemaFor('menu-test.yml'),
        );
        // Names outside the data file pattern are not addressable as
        // schema files (the controller rejects them before this point).
        $this->assertNull($this->service->schemaFor('menu+test.yml'));

        $schema = $this->service->schema([['key' => 'title', 'label' => 'Title', 'type' => 'text']]);
        $this->service->save('new-schema.yml', $schema);

        $config = $this->siteConfig();
        $this->assertSame($schema, $config['plugins']['admin']['dataSchemas']['new-schema']['config']);
        $this->assertArrayHasKey('menu-test', $config['plugins']['admin']['dataSchemas']);
    }

    /**
     * @covers ::orphans
     */
    public function testOrphansReturnsEveryValidStaleTopLevelNameOnly(): void
    {
        // Valid schema files, plus files whose names fall outside the
        // schema name pattern (they are ignored by the store/loader).
        $schemas = [
            'menu' => '{"route":{"label":"Route","type":"text"}}',
            'note' => '{"title":{"label":"]]]","type":"text"}}',
            'events' => '{}',
            'Bad Name' => '{}',
            '_hidden' => '{}',
            '!stale' => '{}',
            'stale!' => '{}',
            'menu.test' => '{}',
            'stale-one' => '{}',
            'nested' => '{"title":{"label":"Title","type":"text"}}',
            'stale-tight' => '{}',
            'stale_two' => '{}',
        ];
        foreach ($schemas as $name => $content) {
            file_put_contents($this->root . '/config/data/schemas/' . $name . '.json', $content . "\n");
        }

        $this->assertSame(
            ['events', 'stale-one', 'stale-tight', 'stale_two'],
            $this->service->orphans(['menu.yaml', 'nested.yml', 'note.yml']),
        );
    }

    /**
     * @covers ::pageFields
     * @covers ::updatePageField
     */
    public function testSectionParsingIgnoresDecoysInCommentsStringsAndNestedArrays(): void
    {
        file_put_contents($this->configPath, <<<'PHP'
<?php

return [
    'plugins' => [
        'decoys' => [
            'note' => 'before',
            'admin' => [
                'fields' => ['decoy' => ['label' => 'Decoy', 'type' => 'text']],
            ],
        ],
        // [[[
        /*
        [[[
        */
        # [[[
        /* / [[[ */
        'note' => 'It\'s [[[ ready',
        'note2' => "[[[",
        'admin' => [
            'pageFields' => [
                // 'image' => ['label' => 'Decoy comment', 'type' => 'text'],
                /* 'label' => ['label' => 'Decoy block'], */
                # 'ghost' => ['label' => 'Decoy hash'],
                'image' => [
                    'label' => 'It\'s [ready] // fine',
                    'type' => 'mediaimage',
                    'note' => "'label' => ['label' => 'Decoy string']",
                ],
                'label' => ['label' => 'Label', 'type' => 'text'],
            ],
        ],
    ],
];
PHP);

        // The decoy pageFields in main.php are ignored; the JSON entity
        // files are the only source.
        mkdir($this->root . '/config/data/page-fields', 0755, true);
        file_put_contents(
            $this->root . '/config/data/page-fields/image.json',
            '{"label":"It\'s [ready] // fine","type":"mediaimage","note":"\'label\' => [\'label\' => \'Decoy string\']"}' . "\n",
        );
        file_put_contents(
            $this->root . '/config/data/page-fields/label.json',
            '{"label":"Label","type":"text"}' . "\n",
        );

        $this->assertSame([
            'image' => [
                'label' => 'It\'s [ready] // fine',
                'type' => 'mediaimage',
                'note' => "'label' => ['label' => 'Decoy string']",
            ],
            'label' => ['label' => 'Label', 'type' => 'text'],
        ], $this->service->pageFields());

        $this->assertTrue($this->service->updatePageField('label', ['label' => 'Updated label', 'type' => 'text']));

        $fields = $this->service->pageFields();
        $this->assertSame('Updated label', $fields['label']['label']);
        $this->assertSame("'label' => ['label' => 'Decoy string']", $fields['image']['note']);
        $source = (string)file_get_contents($this->configPath);
        $this->assertStringContainsString("Decoy comment", $source);
        $this->assertStringContainsString("Decoy block", $source);
    }

    /**
     * @covers ::updatePageField
     * @covers ::removePageField
     */
    public function testUpdateAndRemoveEntriesWithNestedCommasAndComments(): void
    {
        mkdir($this->root . '/config/data/page-fields', 0755, true);
        file_put_contents(
            $this->root . '/config/data/page-fields/image.json',
            '{"label":"Before, after","type":"mediaimage","options":["a,b","c"]}' . "\n",
        );
        file_put_contents(
            $this->root . '/config/data/page-fields/label.json',
            '{"label":"Label","type":"text"}' . "\n",
        );
        file_put_contents(
            $this->root . '/config/data/page-fields/extra.json',
            '{"label":"Extra","type":"text"}' . "\n",
        );

        $updated = [
            'label' => 'After, still',
            'type' => 'mediaimage',
            'options' => ['x,y', 'z'],
        ];
        $this->assertTrue($this->service->updatePageField('image', $updated));
        $this->assertSame($updated, $this->service->pageFields()['image']);

        $this->assertTrue($this->service->removePageField('label'));

        $fields = $this->service->pageFields();
        // Entity files assemble in filename order.
        $this->assertSame(['extra', 'image'], array_keys($fields));
        $this->assertSame('Extra', $fields['extra']['label']);
    }

    /**
     * @covers ::pageFields
     * @covers ::schemaFor
     * @covers ::update
     * @covers ::remove
     * @covers ::renameSchema
     * @covers ::orphans
     */
    public function testMissingAndMalformedConfigSectionsFailSoftly(): void
    {
        $missingAlias = new Alias(['@site' => $this->root . '/missing']);
        $missing = new DataSchemaService($missingAlias, [], new TrashService($missingAlias));

        $this->assertSame([], $missing->pageFields());
        $this->assertSame([], $missing->users());
        $this->assertNull($missing->schemaFor('menu.yml'));
        $this->assertFalse($missing->update('menu.yml', []));
        $this->assertFalse($missing->remove('menu.yml'));
        $this->assertFalse($missing->renameSchema('menu.yml', 'nav.yml'));
        $this->assertSame([], $missing->orphans([]));

        // Malformed JSON files are skipped on reads; a targeted update
        // repairs the file by rewriting it.
        mkdir($this->root . '/config/data/page-fields', 0755, true);
        file_put_contents($this->root . '/config/data/schemas/menu.json', '{invalid' . "\n");
        file_put_contents($this->root . '/config/data/page-fields/image.json', '{invalid' . "\n");

        $this->assertSame([], $this->service->pageFields());
        $this->assertNull($this->service->schemaFor('menu.yml'));
        $this->assertTrue($this->service->updatePageField('image', ['label' => 'New']));
        $this->assertSame('New', $this->service->pageFields()['image']['label'] ?? null);
        $this->assertTrue($this->service->removePageField('image'));
        $this->assertSame([], $this->service->pageFields());
    }

    /**
     * @covers ::save
     */
    public function testSavePreservesConfigFilePermissions(): void
    {
        chmod($this->configPath, 0640);

        $schema = $this->service->schema([['key' => 'name', 'type' => 'text']]);
        $this->service->save('events.yml', $schema);

        clearstatcache(true, $this->configPath);
        $this->assertSame(0640, (int)(fileperms($this->configPath) & 0777));
    }

    /**
     * @covers ::save
     */
    public function testSaveOnlyChecksDuplicatesInsideTheDataSection(): void
    {
        // A page type named "events" does not block a data schema of the
        // same name: the duplicate check is per section.
        mkdir($this->root . '/config/data/page-types', 0755, true);
        file_put_contents(
            $this->root . '/config/data/page-types/events.json',
            '{"label":"Event type"}' . "\n",
        );

        $schema = $this->service->schema([['key' => 'title', 'label' => 'Title', 'type' => 'text']]);
        $this->service->save('events.yml', $schema);

        $config = $this->siteConfig();
        $this->assertSame($schema, $config['plugins']['admin']['dataSchemas']['events']['config']);
        $this->assertSame(['label' => 'Event type'], $config['plugins']['admin']['pageTypes']['events']);
    }

    /**
     * @covers ::pageFields
     * @covers ::savePageField
     * @covers ::updatePageField
     * @covers ::removePageField
     */
    public function testPageFieldCrudWithSpecialCharactersInValues(): void
    {
        mkdir($this->root . '/config/data/page-fields', 0755, true);
        $fields = [
            'note' => '{"label":"]]]","type":"text"}',
            'merged' => '{"label":"Merged","type":"mediaimage","options":["x,y"]}',
            'image' => '{"label":"It\'s ] ready","type":"mediaimage","options":["]","x"]}',
            'tight' => '{"label":"Tight","type":"text"}',
            'label' => '{"label":"Label","type":"text"}',
        ];
        foreach ($fields as $key => $json) {
            file_put_contents($this->root . '/config/data/page-fields/' . $key . '.json', $json . "\n");
        }

        $fields = $this->service->pageFields();
        $this->assertSame(['label' => ']]]', 'type' => 'text'], $fields['note']);
        $this->assertSame(
            ['label' => 'Merged', 'type' => 'mediaimage', 'options' => ['x,y']],
            $fields['merged'],
        );
        $this->assertSame('It\'s ] ready', $fields['image']['label']);
        $this->assertSame(['label' => 'Tight', 'type' => 'text'], $fields['tight']);

        $this->service->savePageField('a', ['label' => 'A', 'type' => 'text']);
        $this->assertSame(['label' => 'A', 'type' => 'text'], $this->service->pageFields()['a']);

        $updatedImage = ['label' => 'Updated ]', 'type' => 'mediaimage', 'options' => ['y']];
        $this->assertTrue($this->service->updatePageField('image', $updatedImage));
        $fields = $this->service->pageFields();
        $this->assertSame($updatedImage, $fields['image']);
        $this->assertSame('Merged', $fields['merged']['label']);
        $this->assertSame('Tight', $fields['tight']['label']);

        $updatedMerged = ['label' => 'Merged updated', 'type' => 'text'];
        $this->assertTrue($this->service->updatePageField('merged', $updatedMerged));
        $fields = $this->service->pageFields();
        $this->assertSame($updatedMerged, $fields['merged']);
        $this->assertSame($updatedImage, $fields['image']);
        $this->assertSame('Label', $fields['label']['label']);

        $this->assertTrue($this->service->removePageField('tight'));
        $fields = $this->service->pageFields();
        $this->assertArrayNotHasKey('tight', $fields);
        $this->assertSame('Label', $fields['label']['label']);
    }

    /**
     * @covers ::dataFieldTypeCatalog
     */
    public function testTypeCatalog(): void
    {
        $catalog = $this->service->dataFieldTypeCatalog();

        $this->assertSame(array_keys($this->service->dataFieldTypes()), array_keys($catalog));
        $this->assertSame(['label' => 'Text', 'constraints' => ['fieldConstraintPattern']], $catalog['text']);
        $this->assertSame(['fieldConstraintRange'], $catalog['number']['constraints']);
        $this->assertSame(['fieldConstraintOptions'], $catalog['dropdownlist']['constraints']);
        $this->assertSame(['fieldConstraintOptions'], $catalog['checkboxlist']['constraints']);
        $this->assertSame(['fieldConstraintOptions'], $catalog['togglegroup']['constraints']);
        $this->assertSame(['fieldConstraintMatrix'], $catalog['matrix']['constraints']);
        $this->assertSame([], $catalog['checkbox']['constraints']);
        $this->assertArrayNotHasKey('mediaimage', $catalog);
    }

    /**
     * @param array<int, mixed> $rows
     */
    private function expectSchemaInvalid(array $rows, string $message): void
    {
        try {
            $this->service->schema($rows);
            $this->fail('Expected InvalidArgumentException: ' . $message);
        } catch (InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }

    private function expectUserInvalid(callable $callback, string $message): void
    {
        try {
            $callback();
            $this->fail('Expected InvalidArgumentException: ' . $message);
        } catch (InvalidArgumentException $e) {
            $this->assertSame($message, $e->getMessage());
        }
    }


    /**
     * @covers ::schemas
     */
    public function testSchemasListsConfiguredSchemas(): void
    {
        $this->assertArrayHasKey('menu', $this->service->schemas());
        $this->service->save('events.yml', ['title' => ['label' => 'Title', 'type' => 'text']]);
        $this->assertSame(
            ['label' => 'Title', 'type' => 'text'],
            $this->service->schemas()['events']['config']['title'] ?? null,
        );
    }
}
