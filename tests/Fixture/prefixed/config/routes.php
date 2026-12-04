<?php

// A second fixture app: Den's auth routes under a custom prefix and "me" path.

use League\Route\Router;
use SweetnLeo\Den\Auth\Http\AuthRoutes;

return static function (Router $r): void {
    AuthRoutes::register($r, prefix: '/account', mePath: '/account/me');
};
