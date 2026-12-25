<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use LogicException;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;

/**
 * Test-only: building it throws, so it proves the console only builds the command it runs.
 */
#[AsCommand(name: 'test:unbuildable', description: 'Can never be built')]
final class UnbuildableCommand extends Command
{
    public function __construct()
    {
        throw new LogicException('UnbuildableCommand was built');
    }
}
