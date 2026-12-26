<?php

declare(strict_types=1);

namespace Tests\Support\Pages;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Test-only: middleware with a constructor argument, which only the container can build.
 */
final class TitleMiddleware implements MiddlewareInterface
{
    public function __construct(private readonly string $title)
    {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        return $handler->handle($request)->withHeader('X-Title', $this->title);
    }
}
