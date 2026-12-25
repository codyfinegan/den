<?php

declare(strict_types=1);

use Monolog\Handler\TestHandler;
use Monolog\Level;
use Psr\Log\LoggerInterface;

// '/broken' is a fixture route whose controller throws a RuntimeException.

beforeEach(function () {
    // The error handler already holds the logger by now, so swap where it writes, not the logger.
    $this->captureLog = function (): TestHandler {
        $log = new TestHandler();
        $this->app->container()->get(LoggerInterface::class)->setHandlers([$log]);

        return $log;
    };
});

it('logs an unhandled exception once, and tells the client nothing about it', function () {
    $log = ($this->captureLog)();

    $response = $this->send('POST', '/broken', ['password' => 'correct-horse']);

    expect($response->getStatusCode())->toBe(500)
        ->and($response->getHeader('Content-Type'))->toBe(['application/json'])
        ->and($this->json($response))->toBe(['status_code' => 500, 'reason_phrase' => 'Internal Server Error'])
        ->and($log->getRecords())->toHaveCount(1);

    // The exception is all it logs: the request can hold passwords and session cookies.
    $record = $log->getRecords()[0];
    expect($record->level)->toBe(Level::Error)
        ->and(array_keys($record->context))->toBe(['exception'])
        ->and($record->context['exception'])->toBeInstanceOf(RuntimeException::class)
        ->and($record->context['exception']->getMessage())->toBe('Query failed: secret detail');
});

it('does not log an ordinary HTTP error', function (string $method, string $path, int $status) {
    $log = ($this->captureLog)();

    expect($this->send($method, $path)->getStatusCode())->toBe($status)
        ->and($log->getRecords())->toBe([]);
})->with([
    'not found' => ['GET', '/no-such-page', 404],
    'signed out' => ['GET', '/me', 401],
]);

it("writes to PHP's error log by default, with the stack trace", function () {
    $file = (string) tempnam(sys_get_temp_dir(), 'den-log-');
    $previous = ini_set('error_log', $file);

    try {
        $this->send('POST', '/broken');
    } finally {
        ini_set('error_log', (string) $previous);
    }

    $logged = (string) file_get_contents($file);
    unlink($file);

    expect($logged)->toContain('den.ERROR: Unhandled exception')
        ->and($logged)->toContain('RuntimeException')
        ->and($logged)->toContain('Query failed: secret detail')
        ->and($logged)->toContain("[stacktrace]\n#0 ");
});
