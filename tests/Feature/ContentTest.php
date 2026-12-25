<?php

declare(strict_types=1);

use Monolog\Handler\NullHandler;
use Psr\Log\LoggerInterface;
use Tests\Support\ContentController;

// Den answers with JSON by default. File responses and HTML extensions rely on a controller's own
// response, with its own Content-Type, coming through unchanged.

it('leaves a non-JSON response as the controller built it', function (string $kind, string $type, string $body) {
    $response = $this->send('GET', "/content/{$kind}");

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getHeader('Content-Type'))->toBe([$type])
        ->and((string) $response->getBody())->toBe($body);
})->with([
    'calendar' => ['calendar', 'text/calendar; charset=utf-8', ContentController::CALENDAR],
    'html' => ['html', 'text/html; charset=utf-8', ContentController::HTML],
    'png' => ['png', 'image/png', ContentController::PNG],
]);

it("keeps the controller's other headers and adds the CORS ones", function () {
    $response = $this->send('GET', '/content/png');

    expect($response->getHeader('Content-Disposition'))->toBe(['inline; filename="dot.png"'])
        ->and($response->getHeaderLine('Access-Control-Allow-Origin'))->toBe(\Tests\TestCase::ORIGIN);
});

it('labels a response with no Content-Type as JSON, so other content must set one', function () {
    $response = $this->send('GET', '/content/untyped');

    expect($response->getHeader('Content-Type'))->toBe(['application/json'])
        ->and((string) $response->getBody())->toBe('no type set');
});

it('still answers errors on such a route with JSON', function (string $kind, int $status, string $reason) {
    // The 500 would otherwise print its log entry in the test output.
    $this->app->container()->get(LoggerInterface::class)->setHandlers([new NullHandler()]);

    $response = $this->send('GET', "/content/{$kind}");

    expect($response->getStatusCode())->toBe($status)
        ->and($response->getHeader('Content-Type'))->toBe(['application/json'])
        ->and($this->json($response))->toBe(['status_code' => $status, 'reason_phrase' => $reason]);
})->with([
    'HTTP exception' => ['forbidden', 403, 'Forbidden'],
    'any other exception' => ['broken', 500, 'Internal Server Error'],
]);
