<?php

declare(strict_types=1);

namespace Tests\Support\Pages;

use League\Route\RouteGroup;
use League\Route\Router;
use Psr\Container\ContainerInterface;

/**
 * Test-only: a small extension, laid out as a separate package would be. It adds HTML pages, a command,
 * a task and a migration.
 */
final class Extension
{
    /** Apps list this in config/extensions.php. */
    public const string DEFINITIONS = __DIR__ . '/config/container.php';

    /** Apps call this from config/routes.php. */
    public static function register(Router $r, ContainerInterface $container): void
    {
        $strategy = $container->get(HtmlStrategy::class);
        // Without the container, the router can't build middleware or controllers that need arguments.
        $strategy->setContainer($container);

        $r->group('/pages', function (RouteGroup $group): void {
            $group->get('/{name}', PageController::class)->lazyMiddleware(TitleMiddleware::class);
        })
            ->setStrategy($strategy);
    }
}
