<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Test-only: writes each argument on its own line, and `--error=x` to stderr.
 */
#[AsCommand(name: 'test:echo', description: 'Writes its arguments back')]
final class EchoCommand extends Command
{
    protected function configure(): void
    {
        $this
            ->addArgument('args', InputArgument::IS_ARRAY)
            ->addOption('error', null, InputOption::VALUE_REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        foreach ($input->getArgument('args') as $arg) {
            $output->writeln($arg);
        }

        $error = $input->getOption('error');
        if ($error !== null) {
            $stderr = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
            $stderr->writeln($error);
        }

        return self::SUCCESS;
    }
}
