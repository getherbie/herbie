<?php

declare(strict_types=1);

namespace herbie\plugins\admin\users;

use herbie\Alias;
use herbie\Config;
use herbie\plugins\admin\data\DataSchemaService;
use herbie\plugins\admin\trash\TrashService;
use herbie\plugins\admin\users\RoleService;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;

trait AdminCommandTrait
{
    protected function createDataSchemaService(Config $config, Alias $alias): DataSchemaService
    {
        $configuredRoles = $config->getAsArray('plugins.admin.roles');
        $roles = RoleService::withDefaults($configuredRoles);
        return new DataSchemaService($alias, $roles, new TrashService($alias), $config->getAsInt('plugins.admin.backupKeep', 5));
    }

    protected function askPassword(InputInterface $input, OutputInterface $output): ?string
    {
        $helper = new QuestionHelper();

        $question = new Question('Password: ');
        $question->setHidden(true);
        $password = $helper->ask($input, $output, $question);

        $confirmationQuestion = new Question('Confirm password: ');
        $confirmationQuestion->setHidden(true);
        $confirmation = $helper->ask($input, $output, $confirmationQuestion);

        if (!is_string($password) || $password === '' || $password !== $confirmation) {
            $output->writeln('<error>Passwords do not match or are empty.</error>');
            return null;
        }

        return $password;
    }
}
