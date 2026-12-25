<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use RuntimeException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Test-only: throws while running.
 */
#[AsCommand(name: 'test:explode', description: 'Throws')]
final class ExplodingCommand extends Command
{
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln('about to fail');

        throw new RuntimeException('boom');
    }
}
