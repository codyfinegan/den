<?php

// A fixture app that uses the extension in tests/Support/Pages, next to a JSON route of its own.

use League\Route\Router;
use Psr\Container\ContainerInterface;
use Tests\Support\Pages\Extension;

return static function (Router $r, ContainerInterface $container): void {
    Extension::register($r, $container);

    $r->get('/status', static fn (): array => ['ok' => true]);
    $r->get('/broken', static fn () => throw new RuntimeException('Query failed: secret detail'));
};
