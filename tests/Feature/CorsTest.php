<?php

declare(strict_types=1);

use Tests\TestCase;

describe('CORS', function () {
    it('answers a preflight from the allowed origin', function () {
        $response = $this->send('OPTIONS', '/auth/login', headers: ['Access-Control-Request-Method' => 'POST']);

        expect($response->getStatusCode())->toBe(204)
            ->and($response->getHeaderLine('Access-Control-Allow-Origin'))->toBe(TestCase::ORIGIN)
            ->and($response->getHeaderLine('Access-Control-Allow-Credentials'))->toBe('true')
            ->and($response->getHeaderLine('Access-Control-Allow-Methods'))->toContain('POST')
            ->and($response->getHeaderLine('Access-Control-Allow-Headers'))->toContain('X-CSRF-Token')
            ->and($response->getHeaderLine('Vary'))->toContain('Origin');
    });

    it('gives a preflight from another origin no CORS headers', function () {
        $response = $this->send('OPTIONS', '/auth/login', headers: [
            'Origin' => 'https://evil.test',
            'Access-Control-Request-Method' => 'POST',
        ]);

        expect($response->getStatusCode())->toBe(204)
            ->and($response->hasHeader('Access-Control-Allow-Origin'))->toBeFalse()
            ->and($response->hasHeader('Access-Control-Allow-Methods'))->toBeFalse();
    });

    it('refuses a mutating request from another origin before it reaches the handler', function () {
        $this->createUser('user@example.test', 'correct-horse');

        $response = $this->send(
            'POST',
            '/auth/login',
            ['email' => 'user@example.test', 'password' => 'correct-horse'],
            headers: ['Origin' => 'https://evil.test'],
        );

        expect($response->getStatusCode())->toBe(403)
            ->and($response->hasHeader('Access-Control-Allow-Origin'))->toBeFalse()
            ->and($response->hasHeader('Set-Cookie'))->toBeFalse()
            ->and($this->countRows('sessions'))->toBe(0);
    });

    it('lets requests without an Origin through, as server-to-server calls send none', function () {
        $response = $this->send('POST', '/auth/login', [], headers: ['Origin' => '']);

        // 401 from the login handler, not 403 from CORS.
        expect($response->getStatusCode())->toBe(401)
            ->and($response->hasHeader('Access-Control-Allow-Origin'))->toBeFalse();
    });
});
