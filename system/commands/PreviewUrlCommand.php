<?php

declare(strict_types=1);

namespace herbie\commands;

use herbie\PreviewToken;
use herbie\UrlManager;
use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(name: 'preview-url', description: 'Generates a signed preview URL valid for any non-public page')]
final class PreviewUrlCommand extends Command
{
    public function __construct(
        private readonly PreviewToken $previewToken,
        private readonly UrlManager $urlManager,
    ) {
        parent::__construct();
    }

    #[\Override]
    protected function configure(): void
    {
        $this
            ->setHelp(
                'Creates a time-limited signed preview URL for a draft or scheduled page. '
                . 'The token is not bound to the given route: while it is valid, it grants access '
                . 'to any non-public page of the site.',
            )
            ->addArgument('route', InputArgument::REQUIRED, 'Page route')
            ->addOption('ttl', null, InputOption::VALUE_REQUIRED, 'Token lifetime in seconds', '3600')
            ->addOption('absolute', null, InputOption::VALUE_NONE, 'Generate an absolute URL');
    }

    #[\Override]
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $route = trim((string)$input->getArgument('route'));
        $ttl = (int)$input->getOption('ttl');
        $absolute = (bool)$input->getOption('absolute');

        if ($ttl < 1) {
            throw new RuntimeException('The --ttl option must be at least one second.');
        }

        $token = $this->previewToken->create($ttl);
        $url = $absolute
            ? $this->urlManager->createAbsoluteUrl($route)
            : $this->urlManager->createUrl($route);

        $separator = str_contains($url, '?') ? '&' : '?';
        $output->writeln($url . $separator . 'preview=' . rawurlencode($token));

        return Command::SUCCESS;
    }
}
