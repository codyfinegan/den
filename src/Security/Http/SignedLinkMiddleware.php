<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Security\Http;

use InvalidArgumentException;
use League\Route\Http\Exception\NotFoundException;
use LogicException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SweetnLeo\Den\Security\LinkSigner;
use SweetnLeo\Den\Security\SignedLink;

final readonly class SignedLinkMiddleware implements MiddlewareInterface
{
    public function __construct(
        private LinkSigner $linkSigner,
        private string $scope,
        private bool $prefix = false,
    ) {
        if ($this->scope === '') {
            throw new InvalidArgumentException('You must provide a scope.');
        }
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        // A missing placeholder is a wiring bug. A bad token (even "0" or "") is a 404.
        $token = $request->getAttribute('token');
        if (!is_string($token)) {
            throw new LogicException('Route is missing a {token} placeholder');
        }

        $link = $this->linkSigner->verify($token, $this->scope, $this->prefix);
        if ($link === null) {
            throw new NotFoundException();
        }

        return $handler->handle($request->withAttribute(SignedLink::class, $link));
    }
}
