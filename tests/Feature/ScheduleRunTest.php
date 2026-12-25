<?php

declare(strict_types=1);

use Den\Scheduler\Lease;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Tests\Support\Tasks\FailingTask;
use Tests\Support\Tasks\HourlyTask;
use Tests\Support\Tasks\QuarterHourlyTask;
use Tests\Support\Tasks\TaskLog;
use Tests\Support\Tasks\UnbuildableTask;

const QUIET_SUCCESS = ['code' => Command::SUCCESS, 'out' => '', 'err' => ''];

beforeEach(function () {
    $this->log = $this->app->container()->get(TaskLog::class);
    $this->lease = $this->app->container()->get(Lease::class);
    $this->start = $this->clock->now()->getTimestamp();
    $this->errors = new TestHandler();
    $this->app->container()->get(LoggerInterface::class)->setHandlers([$this->errors]);

    // Runs schedule:run as cron would, with these tasks registered. Call it once with tasks, then
    // without to run the same list again.
    $this->scheduleRun = function (string ...$tasks): array {
        if ($tasks !== []) {
            $this->app->container()->set('den.tasks', $tasks);
        }
        $application = $this->app->container()->get(Application::class);
        $application->setAutoExit(false);

        $tester = new ApplicationTester($application);
        $code = $tester->run(['command' => 'schedule:run'], ['capture_stderr_separately' => true]);

        return ['code' => $code, 'out' => $tester->getDisplay(true), 'err' => $tester->getErrorOutput(true)];
    };

    $this->advance = fn (int $seconds) => $this->clock->advance(new DateInterval("PT{$seconds}S"));

    $this->taskRun = function (string $name): array|false {
        $statement = $this->database()->prepare(
            'SELECT last_started_at, last_finished_at, last_error FROM task_runs WHERE name = ?'
        );
        $statement->execute([$name]);

        return $statement->fetch();
    };

    $this->leaseHolder = fn (): string|false => $this->database()
        ->query('SELECT holder FROM scheduler_lease')
        ->fetchColumn();
});

describe('running due tasks', function () {
    it('succeeds quietly when no tasks are registered', function () {
        expect(($this->scheduleRun)())->toBe(QUIET_SUCCESS);
    });

    it('runs every due task in registration order, prints nothing and records each run', function () {
        $result = ($this->scheduleRun)(HourlyTask::class, QuarterHourlyTask::class);

        $row = ['last_started_at' => $this->start, 'last_finished_at' => $this->start, 'last_error' => null];
        expect($result)->toBe(QUIET_SUCCESS)
            ->and($this->log->ran)->toBe(['test:hourly', 'test:quarter-hourly'])
            ->and(($this->taskRun)('test:hourly'))->toBe($row)
            ->and(($this->taskRun)('test:quarter-hourly'))->toBe($row);
    });

    it('runs only what is due on later runs', function () {
        ($this->scheduleRun)(HourlyTask::class, QuarterHourlyTask::class);
        $this->log->ran = [];

        ($this->advance)(14 * 60);
        expect(($this->scheduleRun)())->toBe(QUIET_SUCCESS)
            ->and($this->log->ran)->toBe([]);

        ($this->advance)(60);
        expect(($this->scheduleRun)())->toBe(QUIET_SUCCESS)
            ->and($this->log->ran)->toBe(['test:quarter-hourly'])
            ->and(($this->taskRun)('test:hourly')['last_started_at'])->toBe($this->start);
    });

    it('does not build a task that is not due', function () {
        // The first run fails to build it, which still counts as a start.
        ($this->scheduleRun)(UnbuildableTask::class);
        $before = ($this->taskRun)('test:unbuildable');
        ($this->advance)(60);

        expect(($this->scheduleRun)())->toBe(QUIET_SUCCESS)
            ->and(($this->taskRun)('test:unbuildable'))->toBe($before);
    });

    it('records the start before the task runs, in case it never returns', function () {
        $during = null;
        $this->log->during = function (string $name) use (&$during) {
            $during = ($this->taskRun)($name);
        };

        ($this->scheduleRun)(QuarterHourlyTask::class);

        expect($during)->toBe(['last_started_at' => $this->start, 'last_finished_at' => null, 'last_error' => null]);
    });

    it('uses one time for the whole run, so a slow task does not push later ones back', function () {
        $this->log->during = fn () => ($this->advance)(120);

        ($this->scheduleRun)(HourlyTask::class, QuarterHourlyTask::class);

        expect(array_map(fn ($time) => $time->getTimestamp(), $this->log->times))->toBe([$this->start, $this->start])
            ->and(($this->taskRun)('test:quarter-hourly')['last_started_at'])->toBe($this->start)
            ->and(($this->taskRun)('test:quarter-hourly')['last_finished_at'])->toBe($this->start + 240);
    });
});

describe('failing tasks', function () {
    it('records and prints a failure on one line, runs the other tasks, and fails', function () {
        $result = ($this->scheduleRun)(FailingTask::class, QuarterHourlyTask::class);

        expect($result)->toBe([
            'code' => Command::FAILURE,
            'out' => '',
            'err' => "test:failing failed: RuntimeException: bad <info>input</info> second line\n",
        ])
            ->and($this->log->ran)->toBe(['test:failing', 'test:quarter-hourly'])
            ->and(($this->taskRun)('test:failing'))->toBe([
                'last_started_at' => $this->start,
                'last_finished_at' => $this->start,
                'last_error' => "RuntimeException: bad <info>input</info>\nsecond line",
            ])
            ->and(($this->taskRun)('test:quarter-hourly')['last_error'])->toBeNull();
    });

    it('logs each failure with its exception, and nothing for a task that works', function () {
        ($this->scheduleRun)(FailingTask::class, QuarterHourlyTask::class, UnbuildableTask::class);

        $records = $this->errors->getRecords();
        expect($records)->toHaveCount(2)
            ->and($records[0]->level)->toBe(Level::Error)
            ->and($records[0]->message)->toBe('Scheduled task failed')
            ->and($records[0]->context['task'])->toBe('test:failing')
            ->and($records[0]->context['exception'])->toBeInstanceOf(RuntimeException::class)
            ->and($records[1]->context['task'])->toBe('test:unbuildable')
            ->and($records[1]->context['exception'])->toBeInstanceOf(LogicException::class);
    });

    it('treats a task that cannot be built as a failed run', function () {
        $result = ($this->scheduleRun)(UnbuildableTask::class, QuarterHourlyTask::class);

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['err'])->toBe("test:unbuildable failed: LogicException: UnbuildableTask was built\n")
            ->and($this->log->ran)->toBe(['test:quarter-hourly'])
            ->and(($this->taskRun)('test:unbuildable')['last_error'])
            ->toBe('LogicException: UnbuildableTask was built');
    });

    it('waits the normal interval before trying a failed task again', function () {
        ($this->scheduleRun)(FailingTask::class);

        ($this->advance)(60);
        expect(($this->scheduleRun)())->toBe(QUIET_SUCCESS);

        ($this->advance)(14 * 60);
        expect(($this->scheduleRun)()['code'])->toBe(Command::FAILURE)
            ->and($this->log->ran)->toBe(['test:failing', 'test:failing']);
    });
});

describe('the lease', function () {
    it('holds the lease while tasks run and releases it afterwards, even when one fails', function () {
        $during = null;
        $this->log->during = function () use (&$during) {
            $during = ($this->leaseHolder)();
        };

        ($this->scheduleRun)(FailingTask::class);

        expect($during)->toBeString()
            ->and(($this->leaseHolder)())->toBeFalse();
    });

    it('does nothing, quietly, while another run holds it, and takes over once it expires', function () {
        $this->lease->acquire('other', $this->start, 300);

        expect(($this->scheduleRun)(QuarterHourlyTask::class))->toBe(QUIET_SUCCESS)
            ->and($this->log->ran)->toBe([])
            ->and(($this->leaseHolder)())->toBe('other');

        ($this->advance)(300);
        expect(($this->scheduleRun)())->toBe(QUIET_SUCCESS)
            ->and($this->log->ran)->toBe(['test:quarter-hourly']);
    });

    it('renews after each task, so only a single task has to fit in the lease', function () {
        // Two tasks of 200 seconds each. Without a renewal, the 300-second lease would have run out
        // by the end of the second, and another run could take it.
        $taken = [];
        $this->log->during = function () use (&$taken) {
            ($this->advance)(200);
            $taken[] = $this->lease->acquire('other', $this->clock->now()->getTimestamp(), 300);
        };

        expect(($this->scheduleRun)(HourlyTask::class, QuarterHourlyTask::class))->toBe(QUIET_SUCCESS)
            ->and($taken)->toBe([false, false]);
    });

    it('stops and fails when another run took the lease, and leaves that lease alone', function () {
        $this->log->during = function () {
            ($this->advance)(301);
            $this->lease->acquire('other', $this->clock->now()->getTimestamp(), 300);
        };

        $result = ($this->scheduleRun)(HourlyTask::class, QuarterHourlyTask::class);

        expect($result)->toBe([
            'code' => Command::FAILURE,
            'out' => '',
            'err' => "Stopped after test:hourly: another run took over the lease\n",
        ])
            ->and($this->log->ran)->toBe(['test:hourly'])
            ->and(($this->taskRun)('test:hourly')['last_error'])->toBeNull()
            ->and(($this->leaseHolder)())->toBe('other');
    });
});
