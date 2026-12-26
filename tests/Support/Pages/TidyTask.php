<?php

declare(strict_types=1);

namespace Tests\Support\Pages;

use DateTimeImmutable;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;
use Tests\Support\Tasks\TaskLog;

/**
 * Test-only: logs that it ran.
 */
final class TidyTask implements Task
{
    public function __construct(private readonly TaskLog $log)
    {
    }

    public static function name(): string
    {
        return 'pages:tidy';
    }

    public static function schedule(): Schedule
    {
        return Schedule::everyMinutes(60);
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->log->record(self::name(), $now);
    }
}
