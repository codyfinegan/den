<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use RuntimeException;
use SweetnLeo\Den\Console\Command;
use SweetnLeo\Den\Console\Output;

/**
 * Test-only: throws while running.
 */
final class ExplodingCommand implements Command
{
    public static function name(): string
    {
        return 'test:explode';
    }

    public static function description(): string
    {
        return 'Throws';
    }

    public function run(array $args, Output $output): int
    {
        $output->line('about to fail');

        throw new RuntimeException('boom');
    }
}
