<?php

declare(strict_types=1);

use SweetnLeo\Den\Http\AfterResponse;

it('answers before the deferred work runs', function () {
    $response = $this->send('POST', '/deferred');

    expect($response->getStatusCode())->toBe(200)
        ->and($this->json($response))->toBe(['deferred' => 1])
        ->and($this->mailer->sent())->toBe([]);

    $this->runDeferred();

    expect($this->mailer->sentTo('later@example.test'))->toHaveCount(1);
});

it('gives the controller and the app the same queue', function () {
    $this->send('POST', '/deferred');

    expect($this->app->container()->get(AfterResponse::class)->count())->toBe(1);
});

it('keeps work from several requests until it is run', function () {
    $this->send('POST', '/deferred');
    $this->send('POST', '/deferred');

    $this->runDeferred();
    $this->runDeferred();

    expect($this->mailer->sentTo('later@example.test'))->toHaveCount(2);
});
