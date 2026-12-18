<?php

declare(strict_types=1);

namespace herbie\plugins\admin\tools;

use herbie\Alias;
use herbie\Config;
use herbie\JsonConfigFile;
use herbie\plugins\admin\users\AdminCommandTrait;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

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

        $configDataDir = $this->alias->get('@site/config/data');
        $configDir = $this->alias->get('@site/config');
        $configDataUsable = (is_dir($configDataDir) && is_writable($configDataDir))
            || (is_dir($configDir) && is_writable($configDir));
        $report(
            $configDataUsable ? 'OK' : 'ERROR',
            $configDataUsable
                ? 'Site config data directory is writable.'
                : 'Site config data directory does not exist or is not writable: ' . $configDataDir,
        );
        $this->reportInvalidConfigDataFiles($report, $configDataDir);
        $this->reportIgnoredLegacySections($report);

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

        $report(
            trim($this->config->getAsString('urls.origin')) !== '' ? 'OK' : 'WARN',
            trim($this->config->getAsString('urls.origin')) !== ''
                ? 'urls.origin is configured (password reset links use it).'
                : 'No urls.origin configured (password reset links use the request host).',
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
    private function reportInvalidConfigDataFiles(callable $report, string $configDataDir): void
    {
        if (!is_dir($configDataDir)) {
            return;
        }
        $invalid = 0;
        $iterator = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($configDataDir, RecursiveDirectoryIterator::SKIP_DOTS),
        );
        foreach ($iterator as $file) {
            if (!$file->isFile() || strtolower($file->getExtension()) !== 'json') {
                continue;
            }
            $path = $file->getPathname();
            try {
                $data = JsonConfigFile::decode((string)file_get_contents($path));
                if (!is_array($data)) {
                    throw new JsonException('Top level must be a JSON object.');
                }
            } catch (Throwable $e) {
                $invalid++;
                $report('ERROR', sprintf('Invalid config data file "%s": %s', $path, $e->getMessage()));
            }
        }
        if ($invalid === 0) {
            $report('OK', 'All site config data files are valid JSON.');
        }
    }

    /** @param callable(string, string): void $report */
    private function reportIgnoredLegacySections(callable $report): void
    {
        $configPath = $this->alias->get('@site/config/main.php');
        if (!is_file($configPath)) {
            return;
        }
        try {
            $main = require $configPath;
        } catch (Throwable) {
            return;
        }
        if (!is_array($main)) {
            return;
        }
        $admin = is_array($main['plugins']['admin'] ?? null) ? $main['plugins']['admin'] : [];
        // Managed sections in main.php are ignored: the JSON files under
        // site/config/data/ are their only source.
        $sections = ['users', 'roles', 'layouts', 'contentTypes', 'pageFields', 'pageTypes', 'dataSchemas'];
        foreach ($sections as $section) {
            if (isset($admin[$section])) {
                $report('WARN', sprintf(
                    'Section "plugins.admin.%s" in site/config/main.php is ignored; it lives in site/config/data/.',
                    $section,
                ));
            }
        }
        if (isset($main['redirects'])) {
            $report('WARN', 'Section "redirects" in site/config/main.php is ignored; it lives in site/config/data/redirects.json.');
        }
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
