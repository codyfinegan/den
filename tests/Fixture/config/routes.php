<?php

// The smallest app Den's tests can boot: Den's auth routes, plus test-only routes.

use League\Route\RouteGroup;
use League\Route\Router;
use Psr\Http\Message\ServerRequestInterface;
use Den\Auth\Http\AuthRoutes;
use Den\Auth\Http\OptionalSessionMiddleware;
use Den\Auth\Session;
use Den\Security\SignedLink;
use Tests\Support\ContentController;
use Tests\Support\DeferringController;
use Tests\Support\FileController;

return static function (Router $r): void {
    AuthRoutes::register($r);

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

    // Test-only: a bug in a controller, for the 500 response and its log entry.
    $r->post('/broken', static fn () => throw new RuntimeException('Query failed: secret detail'));

    // Test-only: calendar, HTML and image responses, and errors on the same route.
    $r->get('/content/{kind}', ContentController::class);

    // Test-only: sends a stored file through FileResponder.
    $r->get('/files/{path}', FileController::class);

    // Test-only: leaves an email on the after-response queue.
    $r->post('/deferred', DeferringController::class);
};
