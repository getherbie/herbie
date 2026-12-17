<?php

declare(strict_types=1);

namespace herbie\tests\unit;

use Codeception\Test\Unit;
use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\tools\DoctorCommand;
use herbie\plugins\admin\users\ListUsersCommand;
use herbie\plugins\admin\users\ResetPasswordCommand;
use herbie\SiteConfigDataLoader;
use Symfony\Component\Console\Tester\CommandTester;

final class AdminCommandsTest extends Unit
{
    private string $root;
    private string $configPath;
    private Alias $alias;

    protected function _before(): void
    {
        $this->root = sys_get_temp_dir() . '/herbie-admin-commands-' . bin2hex(random_bytes(8));
        mkdir($this->root . '/site/config', 0755, true);
        mkdir($this->root . '/site/data', 0755, true);
        mkdir($this->root . '/site/media', 0755, true);
        mkdir($this->root . '/site/runtime', 0755, true);
        $this->configPath = $this->root . '/site/config/main.php';
        $this->alias = new Alias(['@site' => $this->root . '/site']);
        $this->writeConfig([]);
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

    /** @param array<string, array<string, mixed>> $users */
    private function writeConfig(array $users, string $secret = 'test-secret'): array
    {
        $entries = '';
        foreach ($users as $username => $user) {
            $entries .= sprintf(
                "                %s => ['password' => %s, 'role' => %s, 'language' => %s],\n",
                var_export($username, true),
                var_export((string)($user['password'] ?? ''), true),
                var_export((string)($user['role'] ?? ''), true),
                var_export((string)($user['language'] ?? ''), true),
            );
        }
        $content = "<?php\n\nreturn [\n"
            . "    'enabledPlugins' => 'admin',\n"
            . "    'plugins' => [\n"
            . "        'admin' => [\n"
            . "            'users' => [\n"
            . $entries
            . "            ],\n        ],\n    ],\n"
            . "    'pages' => ['preview' => ['secret' => " . var_export($secret, true) . "]],\n"
            . "];\n";
        file_put_contents($this->configPath, $content);
        return [
            'enabledPlugins' => 'admin',
            'plugins' => ['admin' => ['users' => $users]],
            'pages' => ['preview' => ['secret' => $secret]],
        ];
    }

    private function siteConfig(): array
    {
        $config = require $this->configPath;
        return (new SiteConfigDataLoader($this->root . '/site', null, true))->apply($config);
    }

    private function hash(string $password): string
    {
        return password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]);
    }

    public function testResetPasswordUpdatesHash(): void
    {
        $this->writeConfig(['ada' => ['password' => $this->hash('secret'), 'role' => 'admin', 'language' => 'de']]);
        $tester = new CommandTester(new ResetPasswordCommand(new Config(['plugins' => ['admin' => []]]), $this->alias));

        $status = $tester->execute(['username' => 'ada', '--password' => 'new-secret']);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('Password for user "ada" reset.', $tester->getDisplay());
        $config = $this->siteConfig();
        $hash = $config['plugins']['admin']['users']['ada']['password'] ?? null;
        $this->assertTrue(is_string($hash) && password_verify('new-secret', $hash));
        $this->assertFalse(is_string($hash) && password_verify('secret', $hash));
    }

    public function testResetPasswordPromptsInteractively(): void
    {
        $this->writeConfig(['ada' => ['password' => $this->hash('secret'), 'role' => 'admin', 'language' => 'de']]);
        $tester = new CommandTester(new ResetPasswordCommand(new Config(['plugins' => ['admin' => []]]), $this->alias));
        $tester->setInputs(['new-secret', 'new-secret']);

        $status = $tester->execute(['username' => 'ada']);

        $this->assertSame(0, $status);
        $config = $this->siteConfig();
        $hash = $config['plugins']['admin']['users']['ada']['password'] ?? null;
        $this->assertTrue(is_string($hash) && password_verify('new-secret', $hash));
    }

    public function testResetPasswordRejectsUnknownUser(): void
    {
        $this->writeConfig(['ada' => ['password' => $this->hash('secret'), 'role' => 'admin', 'language' => 'de']]);
        $tester = new CommandTester(new ResetPasswordCommand(new Config(['plugins' => ['admin' => []]]), $this->alias));

        $status = $tester->execute(['username' => 'ghost', '--password' => 'secret123']);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('not found', $tester->getDisplay());
    }

    public function testListUsersShowsUsersWithoutHashes(): void
    {
        $this->writeConfig([
            'ada' => ['password' => $this->hash('secret'), 'role' => 'admin', 'language' => 'de'],
            'grace' => ['password' => $this->hash('secret2'), 'role' => 'editor', 'language' => 'en'],
        ]);
        $tester = new CommandTester(new ListUsersCommand(new Config(['plugins' => ['admin' => []]]), $this->alias));

        $status = $tester->execute([]);

        $this->assertSame(0, $status);
        $display = $tester->getDisplay();
        $this->assertStringContainsString('ada', $display);
        $this->assertStringContainsString('admin', $display);
        $this->assertStringContainsString('grace', $display);
        $this->assertStringContainsString('editor', $display);
        $this->assertStringNotContainsString('$2y$', $display);
    }

    public function testDoctorReportsOkForValidSetup(): void
    {
        $users = ['ada' => ['password' => $this->hash('secret'), 'role' => 'admin', 'language' => 'de']];
        $configArray = $this->writeConfig($users);
        $tester = new CommandTester(new DoctorCommand(new Config($configArray), $this->alias));

        $status = $tester->execute([]);

        $this->assertSame(0, $status);
        $this->assertStringContainsString('[OK]', $tester->getDisplay());
        $this->assertStringContainsString('1 user(s) configured, including 1 admin(s).', $tester->getDisplay());
        $this->assertStringContainsString('[OK] Trash directory', $tester->getDisplay());
        $this->assertStringContainsString('[OK] Backups directory', $tester->getDisplay());
        $bundle = dirname(__DIR__, 2) . '/plugins/admin/assets/vendor/milkdown/milkdown.min.js';
        $this->assertStringContainsString(
            is_file($bundle) ? '[OK] Milkdown editor bundle is built.' : '[WARN] Milkdown editor bundle is not built',
            $tester->getDisplay(),
        );
    }

    public function testDoctorReportsErrorWithoutUsers(): void
    {
        $configArray = $this->writeConfig([]);
        $tester = new CommandTester(new DoctorCommand(new Config($configArray), $this->alias));

        $status = $tester->execute([]);

        $this->assertSame(1, $status);
        $this->assertStringContainsString('[ERROR] No users configured.', $tester->getDisplay());
    }
}
