<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use SweetnLeo\Den\Console\Command;
use SweetnLeo\Den\Console\Output;

/**
 * Test-only: returns the exit code given as its first argument.
 */
final class ExitCodeCommand implements Command
{
    public static function name(): string
    {
        return 'exit';
    }

    public static function description(): string
    {
        return 'Exits with the given code';
    }

    public function run(array $args, Output $output): int
    {
        return (int) ($args[0] ?? 0);
    }
}
