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
use SweetnLeo\Den\Security\SignedLink;
use Tests\Support\DeferringController;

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

    // Test-only: report the signed link the middleware verified.
    $signedLink = static function (ServerRequestInterface $request): array {
        $link = SignedLink::fromRequest($request);

        return ['subjectId' => $link->subjectId, 'scope' => $link->scope];
    };
    $r->get('/signed/feed/{token}', $signedLink)->lazyMiddleware('signed-link.feed');
    $r->post('/signed/rsvp/{token}', $signedLink)->lazyMiddleware('signed-link.rsvp');
    // Wiring mistakes: the middleware on a route with no {token}, and a route without the middleware.
    $r->get('/signed/no-placeholder', $signedLink)->lazyMiddleware('signed-link.feed');
    $r->get('/signed/unguarded/{token}', $signedLink);

    // Test-only: leaves an email on the after-response queue.
    $r->post('/deferred', DeferringController::class);

    $r->lazyMiddleware(JsonParseMiddleware::class);
};
