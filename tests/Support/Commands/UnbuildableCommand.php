<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use LogicException;
use SweetnLeo\Den\Console\Command;
use SweetnLeo\Den\Console\Output;

/**
 * Test-only: building it throws, so it proves the runner only builds the command it runs.
 */
final class UnbuildableCommand implements Command
{
    public function __construct()
    {
        throw new LogicException('UnbuildableCommand was built');
    }

    public static function name(): string
    {
        return 'test:unbuildable';
    }

    public static function description(): string
    {
        return 'Can never be built';
    }

    public function run(array $args, Output $output): int
    {
        return self::SUCCESS;
    }
}
