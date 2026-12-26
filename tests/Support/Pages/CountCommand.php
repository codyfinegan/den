<?php

declare(strict_types=1);

namespace Tests\Support\Pages;

use Den\Database\Database;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Test-only: a command using one of Den's services and the extension's own table.
 */
#[AsCommand(name: 'pages:count', description: 'Counts the pages')]
final class CountCommand extends Command
{
    public function __construct(private readonly Database $database)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $output->writeln($this->database->query('SELECT COUNT(*) FROM pages')->fetchColumn() . ' pages');

        return self::SUCCESS;
    }
}
