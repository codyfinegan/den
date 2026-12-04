<?php

declare(strict_types=1);

use SweetnLeo\Den\Http\AfterResponse;

beforeEach(function () {
    $this->queue = new AfterResponse();
    $this->ran = [];
});

it('starts empty, and running it does nothing', function () {
    $this->queue->run();

    expect($this->queue->count())->toBe(0);
});

it('runs work in the order it was deferred', function () {
    $this->queue->defer(function () {
        $this->ran[] = 'first';
    });
    $this->queue->defer(function () {
        $this->ran[] = 'second';
    });

    expect($this->queue->count())->toBe(2)
        ->and($this->ran)->toBe([]);

    $this->queue->run();

    expect($this->ran)->toBe(['first', 'second']);
});

it('empties the queue, so a second run repeats nothing', function () {
    $this->queue->defer(function () {
        $this->ran[] = 'once';
    });

    $this->queue->run();
    $this->queue->run();

    expect($this->ran)->toBe(['once'])
        ->and($this->queue->count())->toBe(0);
});

it('runs work deferred while the queue is running', function () {
    $this->queue->defer(function () {
        $this->ran[] = 'outer';
        $this->queue->defer(function () {
            $this->ran[] = 'inner';
        });
    });

    $this->queue->run();

    expect($this->ran)->toBe(['outer', 'inner'])
        ->and($this->queue->count())->toBe(0);
});

it('logs a failing item and carries on with the rest', function () {
    $log = (string) tempnam(sys_get_temp_dir(), 'den-log-');
    $previous = ini_set('error_log', $log);

    try {
        $this->queue->defer(function () {
            throw new RuntimeException('SMTP is down');
        });
        $this->queue->defer(function () {
            $this->ran[] = 'after the failure';
        });

        $this->queue->run();
    } finally {
        ini_set('error_log', (string) $previous);
    }

    $logged = (string) file_get_contents($log);
    unlink($log);

    expect($this->ran)->toBe(['after the failure'])
        ->and($logged)->toContain('RuntimeException: SMTP is down')
        ->and($this->queue->count())->toBe(0);
});
