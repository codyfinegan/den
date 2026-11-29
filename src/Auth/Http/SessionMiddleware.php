<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use League\Route\Http\Exception\UnauthorizedException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SweetnLeo\Den\Auth\Session;
use SweetnLeo\Den\Auth\SessionResolver;

final class SessionMiddleware implements MiddlewareInterface
{
    public function __construct(
        private SessionResolver $sessionResolver,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $session = $this->sessionResolver->resolve($request);
        if (empty($session)) {
            throw new UnauthorizedException();
        }
        $request = $request->withAttribute(Session::class, $session);

        return $handler->handle($request);
    }
}
