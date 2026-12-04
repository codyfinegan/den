<?php

declare(strict_types=1);

namespace Tests\Support\Commands;

use SweetnLeo\Den\Console\Command;
use SweetnLeo\Den\Console\Output;

/**
 * Test-only: writes each argument on its own line, and `--error=x` to stderr.
 */
final class EchoCommand implements Command
{
    public static function name(): string
    {
        return 'test:echo';
    }

    public static function description(): string
    {
        return 'Writes its arguments back';
    }

    public function run(array $args, Output $output): int
    {
        foreach ($args as $arg) {
            str_starts_with($arg, '--error=') ? $output->error(substr($arg, 8)) : $output->line($arg);
        }

        return self::SUCCESS;
    }
}
