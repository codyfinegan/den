<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

use League\Route\Http\Exception\ForbiddenException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ServerRequestInterface;

final class SessionResolver
{
    public function __construct(
        private SessionRepository $sessionRepository,
        private SessionCookieService $sessionCookieService,
        private ClockInterface $clock,
    ) {
    }

    public function resolve(ServerRequestInterface $request): ?Session
    {
        $cookie = $this->sessionCookieService->getCookieFromRequest($request);
        if (!$cookie) {
            return null;
        }

        $hash = hash('sha256', $cookie);
        $now = $this->clock->now()->getTimestamp();
        $session = $this->sessionRepository->findValid($hash, $now);
        if (!$session) {
            return null;
        }

        $this->assertValidCsrf($request, $session);
        return $this->sessionRepository->touch($session, $now);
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
