<?php

declare(strict_types=1);

use League\Route\Router;
use SweetnLeo\Den\Auth\Http\AuthRoutes;

describe('a custom prefix and me path', function () {
    beforeEach(function () {
        $this->createUser('member@example.test', 'correct-horse');
        $this->prefixed = $this->bootApp(__DIR__ . '/../Fixture/prefixed');
    });

    it('logs in, reads me and logs out under the new paths', function () {
        $login = $this->send(
            'POST',
            '/account/login',
            ['email' => 'member@example.test', 'password' => 'correct-horse'],
            app: $this->prefixed,
        );
        $cookie = $this->sessionCookie($login);
        $csrf = (string) $this->json($login)['csrfToken'];

        $me = $this->send('GET', '/account/me', cookies: $cookie, app: $this->prefixed);
        $logout = $this->send(
            'POST',
            '/account/logout',
            cookies: $cookie,
            headers: ['X-CSRF-Token' => $csrf],
            app: $this->prefixed,
        );

        expect($login->getStatusCode())->toBe(200)
            ->and($me->getStatusCode())->toBe(200)
            ->and($logout->getStatusCode())->toBeLessThan(300)
            ->and($this->send('GET', '/account/me', cookies: $cookie, app: $this->prefixed)->getStatusCode())
            ->toBe(401);
    });

    it('keeps the routes behind the session middleware', function () {
        expect($this->send('GET', '/account/me', app: $this->prefixed)->getStatusCode())->toBe(401)
            ->and($this->send('POST', '/account/logout', app: $this->prefixed)->getStatusCode())->toBe(401);
    });

    it('no longer answers on the default paths', function () {
        $json = ['email' => 'member@example.test', 'password' => 'correct-horse'];

        expect($this->send('POST', '/auth/login', $json, app: $this->prefixed)->getStatusCode())->toBe(404)
            ->and($this->send('GET', '/me', app: $this->prefixed)->getStatusCode())->toBe(404);
    });
});

it('refuses a malformed prefix or me path', function (string $prefix, string $mePath) {
    AuthRoutes::register(new Router(), $prefix, $mePath);
})->throws(InvalidArgumentException::class)->with([
    'prefix without a leading slash' => ['auth', '/me'],
    'prefix with a trailing slash' => ['/auth/', '/me'],
    'prefix that is only a slash' => ['/', '/me'],
    'me path without a leading slash' => ['/auth', 'me'],
]);

it('accepts an empty prefix, putting login at the root', function () {
    $router = new Router();

    AuthRoutes::register($router, '');

    $paths = array_map(fn ($route) => $route->getPath(), $router->getRoutes());
    sort($paths);

    expect($paths)->toBe(['/login', '/logout', '/me', '/password/request', '/password/set']);
});
