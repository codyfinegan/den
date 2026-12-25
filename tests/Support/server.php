<?php

declare(strict_types=1);

// The front controller HttpServer runs: a real App::run() against the streaming fixture app.

use Den\Config;
use Den\Kernel;
use Tests\TestCase;

require __DIR__ . '/../../vendor/autoload.php';

$config = new Config(
    databasePath: ':memory:',
    appUrl: TestCase::API_URL,
    originUrl: TestCase::ORIGIN,
    appSecret: TestCase::APP_SECRET,
);

new Kernel(__DIR__ . '/../Fixture/streaming', $config)->boot()->run();
