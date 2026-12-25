<?php

declare(strict_types=1);

use Den\Auth\Tasks\PruneRateLimitsTask;
use Den\Auth\Tasks\PurgePasswordTokensTask;
use Den\Auth\Tasks\PurgeSessionsTask;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;
use Den\Scheduler\TaskList;

// A task class whose name the test sets, so one declaration covers every naming case.
beforeEach(function () {
    $this->namedTask = function (string $name): string {
        $task = new class implements Task {
            public static string $name = '';

            public static function name(): string
            {
                return self::$name;
            }

            public static function schedule(): Schedule
            {
                return Schedule::everyMinutes(1);
            }

            public function run(DateTimeImmutable $now): void
            {
            }
        };
        $task::$name = $name;

        return $task::class;
    };
});

it('comes from den.tasks, which starts with Den\'s housekeeping', function () {
    expect($this->app->container()->get(TaskList::class)->all())->toBe([
        'den:prune-rate-limits' => PruneRateLimitsTask::class,
        'den:purge-password-tokens' => PurgePasswordTokensTask::class,
        'den:purge-sessions' => PurgeSessionsTask::class,
    ]);
});

it('keeps tasks in registration order, keyed by name', function () {
    $first = new class implements Task {
        public static function name(): string
        {
            return 'test:zebra';
        }

        public static function schedule(): Schedule
        {
            return Schedule::everyMinutes(5);
        }

        public function run(DateTimeImmutable $now): void
        {
        }
    };
    $second = ($this->namedTask)('test:aardvark');

    expect(new TaskList([$first::class, $second])->all())
        ->toBe(['test:zebra' => $first::class, 'test:aardvark' => $second]);
});

it('refuses a class that is not a task', function () {
    new TaskList([stdClass::class]);
})->throws(LogicException::class, 'stdClass does not implement Den\Scheduler\Task');

it('refuses two tasks with the same name', function () {
    $one = ($this->namedTask)('den:purge-sessions');
    $two = new class implements Task {
        public static function name(): string
        {
            return 'den:purge-sessions';
        }

        public static function schedule(): Schedule
        {
            return Schedule::everyMinutes(60);
        }

        public function run(DateTimeImmutable $now): void
        {
        }
    };

    new TaskList([$one, $two::class]);
})->throws(LogicException::class, 'are both named "den:purge-sessions"');

it('refuses a name that breaks the naming rule', function (string $name) {
    new TaskList([($this->namedTask)($name)]);
})->with(['', 'Den:purge', 'den purge', 'den::purge', 'den:', '1purge'])
    ->throws(LogicException::class, 'has an invalid task name');
