<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\users\CreateUserCommand;
use herbie\SiteConfigDataLoader;
use Symfony\Component\Console\Tester\CommandTester;

/**
 * @coversDefaultClass \herbie\plugins\admin\users\CreateUserCommand
 */
final class AdminCreateUserCommandTest extends Unit
{
    private string $root;
    private string $configDir;
    private string $configPath;
    private CreateUserCommand $command;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-admin-create-user-' . bin2hex(random_bytes(8));
        $this->configDir = $this->root . '/site/config';
        mkdir($this->configDir, 0755, true);
        $this->configPath = $this->configDir . '/main.php';
        file_put_contents($this->configPath, <<<'PHP'
<?php

return [
    'enabledPlugins' => 'admin',
    'plugins' => [
        'admin' => [
            'users' => [],
        ],
    ],
];
PHP);
        $this->command = new CreateUserCommand(
            new Config(['plugins' => ['admin' => []]]),
            new Alias(['@site' => $this->root . '/site']),
        );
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

    private function siteConfig(): array
    {
        $config = require $this->configPath;
        return (new SiteConfigDataLoader($this->root . '/site', null, true))->apply($config);
    }

    public function testCreatesUserWithPasswordOption(): void
    {
        $tester = new CommandTester($this->command);

        $status = $tester->execute([
            'username' => 'ada',
            '--password' => 'secret123',
            '--language' => 'de',
        ]);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('User "ada" created with role "admin".', $tester->getDisplay());
        $config = $this->siteConfig();
        $user = $config['plugins']['admin']['users']['ada'] ?? null;
        $this->assertIsArray($user);
        $this->assertTrue(is_string($user['password'] ?? null) && password_verify('secret123', $user['password']));
        $this->assertSame('admin', $user['role'] ?? null);
        $this->assertSame('de', $user['language'] ?? null);
    }

    /**
     * @covers ::configure
     * @covers ::execute
     */
    public function testCreatesUserWithEmailOption(): void
    {
        $tester = new CommandTester($this->command);

        $status = $tester->execute([
            'username' => 'ada',
            '--password' => 'secret123',
            '--email' => ' ada@example.org ',
        ]);

        $this->assertSame(0, $status);
        $config = $this->siteConfig();
        $this->assertSame('ada@example.org', $config['plugins']['admin']['users']['ada']['email'] ?? null);
    }

    /**
     * @covers ::configure
     * @covers ::execute
     */
    public function testInvalidEmailOptionIsRejected(): void
    {
        $tester = new CommandTester($this->command);

        $status = $tester->execute([
            'username' => 'ada',
            '--password' => 'secret123',
            '--email' => 'not-an-email',
        ]);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('Invalid email address.', $tester->getDisplay());
        $config = $this->siteConfig();
        $this->assertArrayNotHasKey('ada', $config['plugins']['admin']['users'] ?? []);
    }

    public function testPromptedPasswordIsUsed(): void
    {
        $tester = new CommandTester($this->command);
        $tester->setInputs(['secret123', 'secret123']);

        $status = $tester->execute(['username' => 'grace']);

        $this->assertSame(0, $status);
        $config = $this->siteConfig();
        $hash = $config['plugins']['admin']['users']['grace']['password'] ?? null;
        $this->assertTrue(is_string($hash) && password_verify('secret123', $hash));
    }

    public function testDuplicateUserIsRejected(): void
    {
        $tester = new CommandTester($this->command);
        $tester->execute([
            'username' => 'ada',
            '--password' => 'secret123',
        ]);

        $status = $tester->execute([
            'username' => 'ada',
            '--password' => 'other-secret',
        ]);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('already exists', $tester->getDisplay());
        $config = $this->siteConfig();
        $this->assertCount(1, $config['plugins']['admin']['users']);
    }
}
