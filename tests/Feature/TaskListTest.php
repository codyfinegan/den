<?php

declare(strict_types=1);

use SweetnLeo\Den\Scheduler\Schedule;
use SweetnLeo\Den\Scheduler\Task;
use SweetnLeo\Den\Scheduler\TaskList;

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

it('comes from den.tasks, which is empty until something registers a task', function () {
    expect($this->app->container()->get('den.tasks'))->toBe([])
        ->and($this->app->container()->get(TaskList::class)->all())->toBe([]);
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
})->throws(LogicException::class, 'stdClass does not implement SweetnLeo\Den\Scheduler\Task');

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
})->with(['', 'Den:purge', 'den purge', 'den::purge', 'den:'])
    ->throws(LogicException::class, 'has an invalid task name');
