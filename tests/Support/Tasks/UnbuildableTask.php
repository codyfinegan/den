<?php

declare(strict_types=1);

namespace Tests\Support\Tasks;

use DateTimeImmutable;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;
use LogicException;

/**
 * Test-only: building it throws, so it proves a task that isn't due is never built.
 */
final class UnbuildableTask implements Task
{
    public function __construct()
    {
        throw new LogicException('UnbuildableTask was built');
    }

    public static function name(): string
    {
        return 'test:unbuildable';
    }

    public static function schedule(): Schedule
    {
        return Schedule::everyMinutes(15);
    }

    public function run(DateTimeImmutable $now): void
    {
    }
}
