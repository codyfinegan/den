<?php

declare(strict_types=1);

namespace Tests\Support\Pages;

use League\Route\Http\Exception as HttpException;
use League\Route\Strategy\ApplicationStrategy;
use Nyholm\Psr7\Response;
use Override;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Test-only: answers errors with HTML. Den's logging is in its JSON strategy, so this one logs its own.
 */
final class HtmlStrategy extends ApplicationStrategy
{
    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    #[Override]
    public function getThrowableHandler(): MiddlewareInterface
    {
        return new class ($this->logger) implements MiddlewareInterface {
            public function __construct(private readonly LoggerInterface $logger)
            {
            }

            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler,
            ): ResponseInterface {
                try {
                    return $handler->handle($request);
                } catch (HttpException $exception) {
                    $status = $exception->getStatusCode();
                } catch (Throwable $exception) {
                    $this->logger->error('Unhandled exception', ['exception' => $exception]);
                    $status = 500;
                }

                return new Response($status, ['Content-Type' => 'text/html'], "<h1>Error {$status}</h1>");
            }
        };
    }
}
