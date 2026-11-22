<?php

declare(strict_types=1);

namespace SweetnLeo\Den;

use DI\Container;
use DI\ContainerBuilder;
use League\Route\Router;
use Psr\Container\ContainerInterface;

final class Kernel
{
    public function __construct(
        private readonly string $baseDir,
        private readonly ?Config $config = null,
    ) {
    }

    public function boot(): App
    {
        $container = $this->container();

        $strategy = $container->get(Http\ErrorSafeJsonStrategy::class);
        $strategy->setContainer($container);

        $router = new Router();
        $router->setStrategy($strategy);
//        $router->lazyMiddlewares();

        (require $this->baseDir . '/config/routes.php')($router);

        $container->set(Router::class, $router);
        $container->set(ContainerInterface::class, $container);

        return $container->get(App::class);
    }

    /**
     * Build just the DI container, without the HTTP stack, for CLI scripts.
     *
     * @return Container
     * @throws \Exception
     */
    public function container(): Container
    {
        $config = $this->config ?? Config::fromEnv(getenv());

        return new ContainerBuilder()
            ->addDefinitions([Config::class => $config])
            ->addDefinitions(__DIR__ . '/../config/container.php')
            ->addDefinitions($this->baseDir . '/config/container.php')
            ->build();
    }
}
