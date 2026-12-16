<?php

declare(strict_types=1);

namespace herbie\plugins\admin\tools;

use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\users\AdminCommandTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'admin:doctor', description: 'Checks the admin panel configuration')]
final class DoctorCommand extends Command
{
    use AdminCommandTrait;

    public function __construct(
        private readonly Config $config,
        private readonly Alias $alias,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $failed = false;
        $report = function (string $level, string $message) use ($output, &$failed): void {
            if ($level === 'ERROR') {
                $failed = true;
            }
            $output->writeln(sprintf('[%s] %s', $level, $message));
        };

        $this->reportUsers($report);

        $configPath = $this->alias->get('@site/config/main.php');
        $report(
            is_writable($configPath) ? 'OK' : 'ERROR',
            is_writable($configPath) ? 'Site config is writable.' : 'Site config is not writable: ' . $configPath,
        );

        foreach (['data' => '@site/data', 'media' => '@site/media'] as $label => $path) {
            $directory = $this->alias->get($path);
            $report(
                is_dir($directory) && is_writable($directory) ? 'OK' : 'ERROR',
                is_dir($directory) && is_writable($directory)
                    ? sprintf('%s directory is writable.', ucfirst($label))
                    : sprintf('%s directory does not exist or is not writable: %s', ucfirst($label), $directory),
            );
        }

        $runtimeDir = $this->alias->get('@site/runtime');
        foreach (['Trash' => 'admin-trash', 'Backups' => 'admin-backups'] as $label => $name) {
            $directory = $runtimeDir . '/' . $name;
            $usable = (is_dir($directory) && is_writable($directory))
                || (is_dir($runtimeDir) && is_writable($runtimeDir));
            $report(
                $usable ? 'OK' : 'ERROR',
                $usable
                    ? sprintf('%s directory is writable or can be created.', $label)
                    : sprintf('%s directory does not exist and cannot be created: %s', $label, $directory),
            );
        }

        $report(
            trim($this->config->getAsString('pages.preview.secret')) !== '' ? 'OK' : 'WARN',
            trim($this->config->getAsString('pages.preview.secret')) !== ''
                ? 'Preview secret is configured.'
                : 'No preview secret configured (preview links in the admin are disabled).',
        );

        $bundle = dirname(__DIR__) . '/assets/vendor/milkdown/milkdown.min.js';
        $report(
            is_file($bundle) ? 'OK' : 'WARN',
            is_file($bundle)
                ? 'Milkdown editor bundle is built.'
                : 'Milkdown editor bundle is not built (page forms use plain textareas). '
                    . 'Build it with npm ci && npm run build in the admin plugin assets-src/milkdown directory.',
        );

        return $failed ? Command::FAILURE : Command::SUCCESS;
    }

    /** @param callable(string, string): void $report */
    private function reportUsers(callable $report): void
    {
        $users = $this->createDataSchemaService($this->config, $this->alias)->users();
        if ($users === []) {
            $report('ERROR', 'No users configured. Create one with admin:create-user.');
        } else {
            $admins = count(array_filter($users, static fn(array $user): bool => ($user['role'] ?? '') === 'admin'));
            $report('OK', sprintf('%d user(s) configured, including %d admin(s).', count($users), $admins));
            if ($admins === 0) {
                $report('WARN', 'No user with the admin role exists.');
            }
        }

        $rawUsers = $this->config->getAsArray('plugins.admin.users');
        if (count($rawUsers) > count($users)) {
            $report('ERROR', sprintf(
                '%d configured user(s) have an invalid password hash or role and are ignored.',
                count($rawUsers) - count($users),
            ));
        }
    }
}
