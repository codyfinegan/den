<?php

// The smallest app Den's tests can boot: Den's auth routes, plus test-only routes.

use League\Route\RouteGroup;
use League\Route\Router;
use Psr\Http\Message\ServerRequestInterface;
use SweetnLeo\Den\Auth\Http\LoginController;
use SweetnLeo\Den\Auth\Http\LogoutController;
use SweetnLeo\Den\Auth\Http\MeController;
use SweetnLeo\Den\Auth\Http\OptionalSessionMiddleware;
use SweetnLeo\Den\Auth\Http\SessionMiddleware;
use SweetnLeo\Den\Auth\Session;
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

    // Test-only: reports whether OptionalSessionMiddleware attached a session.
    $maybeMe = static function (ServerRequestInterface $request): array {
        $session = Session::tryFromRequest($request);

        return ['session' => $session !== null, 'userId' => $session?->identity->id];
    };
    $r->group('', function (RouteGroup $group) use ($maybeMe) {
        $group->get('/maybe-me', $maybeMe);
        $group->post('/maybe-me', $maybeMe);
    })
        ->lazyMiddleware(OptionalSessionMiddleware::class);

    $r->lazyMiddleware(JsonParseMiddleware::class);
};
