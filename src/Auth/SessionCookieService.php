<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SweetnLeo\Den\Config;

final class SessionCookieService
{
    public function __construct(
        private Config $config,
    ) {
    }

    public function getCookieFromRequest(ServerRequestInterface $request): ?string
    {
        return $request->getCookieParams()[$this->config->cookieName] ?? null;
    }

    public function withSessionCookie(ResponseInterface $response, string $token): ResponseInterface
    {
        $cookie = $this->buildCookie(rawurlencode($token), SessionRepository::MAX_LIFETIME);
        return $response->withAddedHeader('Set-Cookie', $cookie);
    }

    /**
     * @param string $value
     * @param int $maxLifetime
     * @return string
     */
    public function buildCookie(string $value, int $maxLifetime): string
    {
        return sprintf(
            '%s=%s; Max-Age=%d; Path=/; Secure; HttpOnly; SameSite=Lax',
            $this->config->cookieName,
            $value,
            $maxLifetime
        );
    }

    public function withoutSessionCookie(ResponseInterface $response): ResponseInterface
    {
        $cookie = $this->buildCookie('', 0);
        return $response->withAddedHeader('Set-Cookie', $cookie);
    }
}
