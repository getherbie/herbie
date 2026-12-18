<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use herbie\Alias;
use herbie\Config;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Throwable;

#[AsCommand(name: 'admin:reset-password', description: 'Resets the password of an admin panel user')]
final class ResetPasswordCommand extends Command
{
    use AdminCommandTrait;

    public function __construct(
        private readonly Config $config,
        private readonly Alias $alias,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->setHelp('Replaces the password hash of an existing user in site/config/data/users.json.')
            ->addArgument('username', InputArgument::REQUIRED, 'User name')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'New password (prompted when omitted)');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $username = trim((string)$input->getArgument('username'));
        $password = (string)($input->getOption('password') ?? '');
        if ($password === '') {
            $password = $this->askPassword($input, $output);
            if ($password === null) {
                return Command::FAILURE;
            }
        }

        try {
            $service = $this->createDataSchemaService($this->config, $this->alias);
            $service->savePasswordHash($username, password_hash($password, PASSWORD_DEFAULT));
        } catch (Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf('Password for user "%s" reset.', $username));
        return Command::SUCCESS;
    }
}
