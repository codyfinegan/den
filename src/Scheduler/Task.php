<?php

declare(strict_types=1);

namespace Den\Scheduler;

use DateTimeImmutable;

/**
 * Work that `schedule:run` starts when it's due. Name and schedule are static, so the scheduler
 * decides what's due from the class alone and only builds the tasks it runs.
 */
interface Task
{
    /**
     * Stored in the database as the task's key, so keep it stable: a renamed task looks never-run.
     * Lowercase words of letters, digits and dashes, separated by ':', e.g. 'den:purge-sessions'.
     */
    public static function name(): string;

    public static function schedule(): Schedule;

    /**
     * Throw to report a failure; the scheduler records it and carries on with the next task.
     */
    public function run(DateTimeImmutable $now): void;
}
