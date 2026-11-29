<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SweetnLeo\Den\Auth\Session;
use SweetnLeo\Den\Auth\SessionCookieService;
use SweetnLeo\Den\Auth\SessionResolver;

final class OptionalSessionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private SessionResolver $sessionResolver,
        private SessionCookieService $sessionCookieService,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $session = $this->sessionResolver->resolve($request);
        $hasSession = !empty($session);
        if ($hasSession) {
            $request = $request->withAttribute(Session::class, $session);
        }
        $response = $handler->handle($request);

        if (!$hasSession && $this->sessionCookieService->getCookieFromRequest($request)) {
            $response = $this->sessionCookieService->withoutSessionCookie($response);
        }

        return $response;
    }
}
