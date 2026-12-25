<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Test-only: returns the exit code given as its argument.
 */
#[AsCommand(name: 'exit', description: 'Exits with the given code')]
final class ExitCodeCommand extends Command
{
    protected function configure(): void
    {
        $this->addArgument('code', InputArgument::OPTIONAL, default: '0');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        return (int) $input->getArgument('code');
    }
}
