<?php

declare(strict_types=1);

namespace Tests\Support\Pages;

use League\Route\Http\Exception\NotFoundException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Test-only: an HTML page, or a failure while building one.
 */
final class PageController
{
    public function __construct(private readonly string $footer)
    {
    }

    /**
     * @param array<string, string> $args
     */
    public function __invoke(ServerRequestInterface $request, array $args): ResponseInterface
    {
        return match ($args['name']) {
            'home' => new Response(200, ['Content-Type' => 'text/html'], "<p>Home</p><footer>{$this->footer}</footer>"),
            'broken' => throw new RuntimeException('Query failed: secret detail'),
            default => throw new NotFoundException(),
        };
    }
}
