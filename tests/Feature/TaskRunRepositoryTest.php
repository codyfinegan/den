<?php

declare(strict_types=1);

use Den\Scheduler\TaskRunRepository;

beforeEach(function () {
    $this->runs = $this->app->container()->get(TaskRunRepository::class);
    $this->now = $this->clock->now()->getTimestamp();

    /** A task's row as [last_started_at, last_finished_at, last_error], or null when it has none. */
    $this->row = function (string $name): ?array {
        $statement = $this->database()->prepare(
            'SELECT last_started_at, last_finished_at, last_error FROM task_runs WHERE name = ?'
        );
        $statement->execute([$name]);
        $row = $statement->fetch(PDO::FETCH_NUM);

        return $row === false ? null : $row;
    };
});

describe('lastStartedAt', function () {
    it('is null for a task that has never run, even when others have', function () {
        $this->runs->started('other', $this->now);

        expect($this->runs->lastStartedAt('task'))->toBeNull();
    });

    it('returns the latest start, whether or not that run finished', function () {
        $this->runs->started('task', $this->now);
        $this->runs->finished('task', $this->now + 5);
        expect($this->runs->lastStartedAt('task'))->toBe($this->now);

        $this->runs->started('task', $this->now + 60);
        expect($this->runs->lastStartedAt('task'))->toBe($this->now + 60);
    });
});

describe('started', function () {
    it('records a first run as started and not finished', function () {
        $this->runs->started('task', $this->now);

        expect(($this->row)('task'))->toBe([$this->now, null, null]);
    });

    it('clears the last finish and error, so an unfinished run is visible', function () {
        $this->runs->started('task', $this->now);
        $this->runs->failed('task', $this->now + 5, 'RuntimeException: broken');

        $this->runs->started('task', $this->now + 60);

        expect(($this->row)('task'))->toBe([$this->now + 60, null, null])
            ->and($this->countRows('task_runs'))->toBe(1);
    });
});

describe('finished and failed', function () {
    it('records a finish and keeps the start', function () {
        $this->runs->started('task', $this->now);
        $this->runs->finished('task', $this->now + 5);

        expect(($this->row)('task'))->toBe([$this->now, $this->now + 5, null]);
    });

    it('records a failure with its error and keeps the start', function () {
        $this->runs->started('task', $this->now);
        $this->runs->failed('task', $this->now + 5, "RuntimeException: it's broken");

        expect(($this->row)('task'))->toBe([$this->now, $this->now + 5, "RuntimeException: it's broken"]);
    });

    it('leaves other tasks alone', function () {
        // Each update has a neighbour that is still running, so a missing WHERE would show.
        $this->runs->started('finishes', $this->now);
        $this->runs->started('fails', $this->now);
        $this->runs->started('running', $this->now);

        $this->runs->finished('finishes', $this->now + 5);
        $this->runs->failed('fails', $this->now + 6, 'RuntimeException: broken');

        expect(($this->row)('finishes'))->toBe([$this->now, $this->now + 5, null])
            ->and(($this->row)('fails'))->toBe([$this->now, $this->now + 6, 'RuntimeException: broken'])
            ->and(($this->row)('running'))->toBe([$this->now, null, null]);
    });

    it('refuses a task that was never started, and records nothing', function (string $method, array $extra) {
        $this->runs->started('other', $this->now);

        expect(fn () => $this->runs->{$method}('task', $this->now, ...$extra))
            ->toThrow(LogicException::class, "{$method} did not update the correct number of rows")
            ->and(($this->row)('task'))->toBeNull()
            ->and(($this->row)('other'))->toBe([$this->now, null, null]);
    })->with([
        'finished' => ['finished', []],
        'failed' => ['failed', ['RuntimeException: broken']],
    ]);
});
