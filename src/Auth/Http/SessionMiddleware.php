<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use League\Route\Http\Exception\ForbiddenException;
use League\Route\Http\Exception\UnauthorizedException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SweetnLeo\Den\Auth\Session;
use SweetnLeo\Den\Auth\SessionCookieService;
use SweetnLeo\Den\Auth\SessionRepository;

final class SessionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private SessionRepository $sessionRepository,
        private SessionCookieService $sessionCookieService,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $cookie = $this->sessionCookieService->getCookieFromRequest($request);
        if (!is_string($cookie) || empty($cookie)) {
            throw new UnauthorizedException();
        }

        $hash = hash('sha256', $cookie);
        $now = time();
        $session = $this->sessionRepository->findValid($hash, $now);
        if ($session === null) {
            throw new UnauthorizedException();
        }

        $this->assertValidCsrf($request, $session);

        $session = $this->sessionRepository->touch($session, $now);
        $request = $request->withAttribute(Session::class, $session);

        return $handler->handle($request);
    }

    private function assertValidCsrf(ServerRequestInterface $request, Session $session): void
    {
        if (in_array($request->getMethod(), ['GET', 'HEAD', 'OPTIONS'], true)) {
            return;
        }

        if (!hash_equals($session->csrfToken, $request->getHeaderLine('X-CSRF-Token'))) {
            throw new ForbiddenException();
        }
    }
}
