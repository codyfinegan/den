<?php

declare(strict_types=1);

namespace Den\Http;

use League\Route\Http\Exception as HttpException;
use Override;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Psr\Log\LoggerInterface;
use Throwable;

final class ErrorSafeJsonStrategy extends \League\Route\Strategy\JsonStrategy
{
    public function __construct(
        private LoggerInterface $logger,
        ResponseFactoryInterface $responseFactory,
        int $jsonFlags = 0
    ) {
        parent::__construct($responseFactory, $jsonFlags);
    }

    #[Override]
    public function getThrowableHandler(): MiddlewareInterface
    {
        return new class ($this->responseFactory->createResponse(), $this->logger) implements MiddlewareInterface {
            public function __construct(
                protected readonly ResponseInterface $response,
                private LoggerInterface $logger,
            ) {
            }

            public function process(
                ServerRequestInterface $request,
                RequestHandlerInterface $handler,
            ): ResponseInterface {
                try {
                    return $handler->handle($request);
                } catch (Throwable $exception) {
                    $response = $this->response;

                    if ($exception instanceof HttpException) {
                        return $exception->buildJsonResponse($response);
                    }

                    $this->logger->error('Unhandled exception', ['exception' => $exception]);
                    $response->getBody()->write('{"status_code": 500, "reason_phrase": "Internal Server Error"}');
                    $response = $response->withAddedHeader('content-type', 'application/json');
                    return $response->withStatus(500);
                }
            }
        };
    }
}
