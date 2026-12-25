<?php

declare(strict_types=1);

namespace Tests\Support\Tasks;

use DateTimeImmutable;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;
use RuntimeException;

/**
 * Test-only: logs that it ran, then throws a message with a line break and Symfony formatting in it.
 */
final class FailingTask implements Task
{
    public function __construct(private readonly TaskLog $log)
    {
    }

    public static function name(): string
    {
        return 'test:failing';
    }

    public static function schedule(): Schedule
    {
        return Schedule::everyMinutes(15);
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->log->record(self::name(), $now);

        throw new RuntimeException("bad <info>input</info>\nsecond line");
    }
}
