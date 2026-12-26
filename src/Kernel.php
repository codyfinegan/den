<?php

declare(strict_types=1);

namespace Den;

use DI\Container;
use DI\ContainerBuilder;
use League\Route\Router;
use Psr\Container\ContainerInterface;

final readonly class Kernel
{
    /**
     * @param array<string, mixed> $containerDefinitions
     */
    public function __construct(
        private string $baseDir,
        private ?Config $config = null,
        private array $containerDefinitions = [],
    ) {
    }

    public function boot(): App
    {
        $container = $this->container();

        $strategy = $container->get(Http\ErrorSafeJsonStrategy::class);
        $strategy->setContainer($container);

        $router = new Router();
        $router->setStrategy($strategy);
        // Den is a JSON API: parse JSON bodies on every route. Other content types pass through untouched.
        $router->lazyMiddleware(Http\Middleware\JsonParseMiddleware::class);

        (require $this->baseDir . '/config/routes.php')($router, $container);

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

        $extensionPath = $this->baseDir . '/config/extensions.php';
        $extensions = [];
        if (is_file($extensionPath)) {
            $extensions = require $extensionPath;
        }

        return new ContainerBuilder()
            // den.base_dir: the app's directory, for defaults such as its migrations folder.
            ->addDefinitions([Config::class => $config, 'den.base_dir' => $this->baseDir])
            ->addDefinitions(__DIR__ . '/../config/container.php')
            // Extensions go between den & app, so they can override core but the app overrides extensions
            ->addDefinitions(...$extensions)
            ->addDefinitions($this->baseDir . '/config/container.php')
            ->addDefinitions($this->containerDefinitions)
            ->build();
    }
}
