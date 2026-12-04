<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Console;

interface Command
{
    public const int SUCCESS = 0;
    public const int FAILURE = 1;

    /**
     * What to type after `bin/console.php`: lowercase, words separated by ':', e.g. 'schedule:run'.
     * Static so the runner can list commands without building them.
     */
    public static function name(): string;

    /**
     * One line, shown in the command list.
     */
    public static function description(): string;

    /**
     * @param list<string> $args the arguments after the command name
     */
    public function run(array $args, Output $output): int;
}
