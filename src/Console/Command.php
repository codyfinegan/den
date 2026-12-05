<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Console;

interface Command
{
    public const int SUCCESS = 0;
    public const int FAILURE = 1;

    /** Lowercase words of letters, digits and dashes, separated by ':'. Task names follow it too. */
    public const string NAME_PATTERN = '/^[a-z][a-z0-9-]*(:[a-z][a-z0-9-]*)*$/';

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
