<?php

declare(strict_types=1);

namespace Tests\Support\Tasks;

use DateTimeImmutable;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;

/**
 * Test-only: logs that it ran, every 15 minutes.
 */
final class QuarterHourlyTask implements Task
{
    public function __construct(private readonly TaskLog $log)
    {
    }

    public static function name(): string
    {
        return 'test:quarter-hourly';
    }

    public static function schedule(): Schedule
    {
        return Schedule::everyMinutes(15);
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->log->record(self::name(), $now);
    }
}
