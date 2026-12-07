<?php

declare(strict_types=1);

namespace herbie\plugins\dummy;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'dummy', description: 'Creates a new user.')]
final class DummyCommand extends Command
{
    #[\Override]
    protected function configure(): void
    {
        $this
            ->setHelp('This command allows you to create a user...');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        // outputs multiple lines to the console (adding "\n" at the end of each line)
        $output->writeln([
            'User Creator',
            '============',
            '',
        ]);

        $output->writeln('Whoa!');
        $output->write('You are about to ');
        $output->write('create a user.');

        return Command::SUCCESS;
    }
}
