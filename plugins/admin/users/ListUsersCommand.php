<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use herbie\Alias;
use herbie\Config;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'admin:list-users', description: 'Lists admin panel users')]
final class ListUsersCommand extends Command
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
        $users = $this->createDataSchemaService($this->config, $this->alias)->users();
        if ($users === []) {
            $output->writeln('No users configured.');
            return Command::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['Username', 'Role', 'Language', 'Read-only']);
        foreach ($users as $username => $user) {
            $table->addRow([
                (string)$username,
                (string)($user['role'] ?? ''),
                (string)($user['language'] ?? '') !== '' ? (string)$user['language'] : '-',
                ($user['readOnly'] ?? false) ? 'yes' : 'no',
            ]);
        }
        $table->render();

        return Command::SUCCESS;
    }
}
