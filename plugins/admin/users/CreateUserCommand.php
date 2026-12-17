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

#[AsCommand(name: 'admin:create-user', description: 'Creates a new admin panel user')]
final class CreateUserCommand extends Command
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
            ->setHelp('Adds a user with a password hash to plugins.admin.users in site/config/main.php.')
            ->addArgument('username', InputArgument::REQUIRED, 'User name')
            ->addOption('password', null, InputOption::VALUE_REQUIRED, 'Password (prompted when omitted)')
            ->addOption('password-hash', null, InputOption::VALUE_REQUIRED, 'Existing password_hash() value (used as-is, for CI/provisioning)')
            ->addOption('role', null, InputOption::VALUE_REQUIRED, 'Role from plugins.admin.roles', 'admin')
            ->addOption('language', null, InputOption::VALUE_REQUIRED, 'UI language (de, en, it or fr)')
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'Email address (for password reset mails)')
            ->addOption('read-only', null, InputOption::VALUE_NONE, 'Create a read-only account (demo/onboarding): forms can be opened, POST/saving is rejected');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $username = trim((string)$input->getArgument('username'));
        $role = trim((string)$input->getOption('role'));
        $language = trim((string)($input->getOption('language') ?? ''));
        $email = trim((string)($input->getOption('email') ?? ''));
        $password = (string)($input->getOption('password') ?? '');
        $passwordHash = trim((string)($input->getOption('password-hash') ?? ''));
        if ($passwordHash !== '') {
            if (!UserService::isValidPasswordHash($passwordHash)) {
                $output->writeln('<error>Invalid password hash.</error>');
                return Command::FAILURE;
            }
        } elseif ($password === '') {
            $password = $this->askPassword($input, $output);
            if ($password === null) {
                return Command::FAILURE;
            }
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        } else {
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        }

        try {
            $service = $this->createDataSchemaService($this->config, $this->alias);
            $service->saveUser($username, [
                'password' => $passwordHash,
                'language' => $language,
                'firstName' => '',
                'lastName' => '',
                'avatar' => '',
                'email' => UserService::validateEmail($email),
                'role' => $role,
                'readOnly' => (bool)$input->getOption('read-only'),
            ]);
        } catch (Throwable $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');
            return Command::FAILURE;
        }

        $output->writeln(sprintf(
            'User "%s" created with role "%s"%s.',
            $username,
            $role,
            $input->getOption('read-only') ? ' (read-only)' : '',
        ));
        return Command::SUCCESS;
    }

}
