<?php

declare(strict_types=1);

namespace SweetnLeo\Den;

use League\Route\Router;
use Nyholm\Psr7Server\ServerRequestCreator;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use SweetnLeo\Den\Http\AfterResponse;
use SweetnLeo\Den\Http\Middleware\CorsMiddleware;
use SweetnLeo\Den\Http\ResponseEmitter;

final class App implements RequestHandlerInterface
{
    public function __construct(
        private ContainerInterface $container,
        private Router $router,
        private ServerRequestCreator $requestCreator,
        private ResponseEmitter $emitter,
        private CorsMiddleware $corsMiddleware,
        private AfterResponse $afterResponse,
    ) {
    }

    public function container(): ContainerInterface
    {
        return $this->container;
    }

    public function run(): void
    {
        $request = $this->requestCreator->fromGlobals();
        $response = $this->handle($request);
        try {
            $this->emitter->emit($response);
        } finally {
            // Process the after queue always
            if (function_exists('fastcgi_finish_request')) {
                fastcgi_finish_request();
            }
            ignore_user_abort(true);
            $this->afterResponse->run();
        }
    }

    public function handle(ServerRequestInterface $request): ResponseInterface
    {
        return $this->corsMiddleware->process($request, $this->router);
    }
}
