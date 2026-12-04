<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use InvalidArgumentException;
use League\Route\RouteGroup;
use League\Route\Router;

/**
 * Registers Den's auth routes. Apps call it from their own config/routes.php; Den never calls it,
 * so an app can leave the routes out or write them by hand.
 *
 * Den's controllers read the parsed JSON body, so the app must also add JsonParseMiddleware
 * to the router.
 */
final class AuthRoutes
{
    /**
     * @param string $prefix Where login and logout live, e.g. '/auth'; '' puts them at the root.
     * @param string $mePath The signed-in user's own details.
     */
    public static function register(Router $r, string $prefix = '/auth', string $mePath = '/me'): void
    {
        if ($prefix !== '' && (!str_starts_with($prefix, '/') || str_ends_with($prefix, '/'))) {
            throw new InvalidArgumentException("Auth route prefix must start with '/' and not end with one");
        }
        if (!str_starts_with($mePath, '/')) {
            throw new InvalidArgumentException("The me path must start with '/'");
        }

        $r->get($mePath, MeController::class)
            ->lazyMiddleware(SessionMiddleware::class);

        $r->group($prefix, function (RouteGroup $group): void {
            $group->post('/login', LoginController::class);
            $group->post('/logout', LogoutController::class)
                ->lazyMiddleware(SessionMiddleware::class);
            // No session needed: the emailed token is the proof.
            $group->post('/password/request', RequestPasswordLinkController::class);
            $group->post('/password/set', SetPasswordController::class);
        });
    }
}
