<?php

// The smallest app Den's tests can boot: Den's auth routes and nothing else.

use League\Route\RouteGroup;
use League\Route\Router;
use SweetnLeo\Den\Auth\Http\LoginController;
use SweetnLeo\Den\Auth\Http\LogoutController;
use SweetnLeo\Den\Auth\Http\MeController;
use SweetnLeo\Den\Auth\Http\SessionMiddleware;
use SweetnLeo\Den\Http\Middleware\JsonParseMiddleware;

return static function (Router $r): void {
    $r->group('', function (RouteGroup $group) {
        $group->get('/me', MeController::class);
    })
        ->lazyMiddleware(SessionMiddleware::class);

    $r->group('/auth', function (RouteGroup $group) {
        $group->post('/login', LoginController::class);
        $group->post('/logout', LogoutController::class)
            ->lazyMiddleware(SessionMiddleware::class);
    });

    $r->lazyMiddleware(JsonParseMiddleware::class);
};
