<?php

declare(strict_types=1);

namespace Tests\Support\Tasks;

use DateTimeImmutable;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;

/**
 * Test-only: logs that it ran, every 60 minutes.
 */
final class HourlyTask implements Task
{
    public function __construct(private readonly TaskLog $log)
    {
    }

    public static function name(): string
    {
        return 'test:hourly';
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
