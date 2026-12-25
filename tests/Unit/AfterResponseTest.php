<?php

declare(strict_types=1);

use Den\Http\AfterResponse;
use Monolog\Handler\TestHandler;
use Monolog\Level;
use Monolog\Logger;
use Psr\Log\NullLogger;

beforeEach(function () {
    $this->queue = new AfterResponse(new NullLogger());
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
    $log = new TestHandler();
    $queue = new AfterResponse(new Logger('test', [$log]));
    $failure = new RuntimeException('SMTP is down');

    $queue->defer(fn () => throw $failure);
    $queue->defer(function () {
        $this->ran[] = 'after the failure';
    });
    $queue->run();

    expect($this->ran)->toBe(['after the failure'])
        ->and($queue->count())->toBe(0)
        ->and($log->getRecords())->toHaveCount(1)
        ->and($log->getRecords()[0]->level)->toBe(Level::Error)
        ->and($log->getRecords()[0]->context)->toBe(['exception' => $failure]);
});
