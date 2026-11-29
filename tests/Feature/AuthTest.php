<?php

declare(strict_types=1);

use League\Route\Http\Exception\ForbiddenException;
use SweetnLeo\Den\Auth\Http\SessionResponder;
use SweetnLeo\Den\Auth\Session;

const USER_EMAIL = 'user@example.test';
const USER_PASSWORD = 'correct-horse';

beforeEach(function () {
    $this->userId = $this->createUser(USER_EMAIL, USER_PASSWORD);
});

describe('login', function () {
    it('logs in with correct credentials', function () {
        ['response' => $response, 'cookie' => $cookie] = $this->login(USER_EMAIL, USER_PASSWORD);

        expect($response->getStatusCode())->toBe(200);

        // The session cookie: host-only, script-proof, sent cross-site only on top-level navigation.
        $setCookie = $response->getHeaderLine('Set-Cookie');
        expect(array_key_first($cookie))->toStartWith('__Host-')
            ->and($setCookie)->toContain('HttpOnly')
            ->and($setCookie)->toContain('Secure')
            ->and($setCookie)->toContain('SameSite=Lax')
            ->and($setCookie)->toContain('Path=/');

        expect($response->getHeaderLine('Cache-Control'))->toBe('no-store')
            ->and($response->getHeaderLine('Access-Control-Allow-Origin'))->toBe(\Tests\TestCase::ORIGIN)
            ->and($response->getHeaderLine('Access-Control-Allow-Credentials'))->toBe('true');

        // Den's default responder: exactly these keys, so apps that bind their own
        // responder can add fields under `user` without moving any of these.
        $body = $this->json($response);
        expect(array_keys($body))->toBe(['csrfToken', 'expiresAt', 'user'])
            ->and($body['csrfToken'])->toBeString()->not->toBeEmpty()
            ->and($body['expiresAt'])->toBeInt()
            ->and($body['user'])->toBe(['id' => $this->userId, 'email' => USER_EMAIL]);
    });

    it('rejects a wrong password', function () {
        ['response' => $response] = $this->login(USER_EMAIL, 'wrong-horse');

        expect($response->getStatusCode())->toBe(401)
            ->and($response->hasHeader('Set-Cookie'))->toBeFalse()
            ->and($this->countRows('sessions'))->toBe(0);
    });

    it('rejects an unknown email', function () {
        // Runs password_verify against the dummy hash, so it must still fail cleanly.
        ['response' => $response] = $this->login('nobody@example.test', USER_PASSWORD);

        expect($response->getStatusCode())->toBe(401)
            ->and($response->hasHeader('Set-Cookie'))->toBeFalse()
            ->and($this->countRows('sessions'))->toBe(0);
    });

    it('rejects a request with missing or invalid fields', function (array $json) {
        $response = $this->send('POST', '/auth/login', $json);

        expect($response->getStatusCode())->toBe(401)
            ->and($response->hasHeader('Set-Cookie'))->toBeFalse();
    })->with([
        'empty body' => [[]],
        'no password' => [['email' => USER_EMAIL]],
        'no email' => [['password' => USER_PASSWORD]],
        'empty password' => [['email' => USER_EMAIL, 'password' => '']],
        'non-string email' => [['email' => [USER_EMAIL], 'password' => USER_PASSWORD]],
    ]);

    it('matches the email case-insensitively and returns the stored address', function () {
        ['response' => $response] = $this->login('USER@Example.TEST', USER_PASSWORD);

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response)['user']['email'])->toBe(USER_EMAIL);
    });

    it('replaces the session sent with a new login', function () {
        ['cookie' => $first] = $this->login(USER_EMAIL, USER_PASSWORD);

        $response = $this->send(
            'POST',
            '/auth/login',
            ['email' => USER_EMAIL, 'password' => USER_PASSWORD],
            cookies: $first,
        );
        $second = $this->sessionCookie($response);

        expect($response->getStatusCode())->toBe(200)
            ->and($second)->not->toBe($first)
            ->and($this->send('GET', '/me', cookies: $first)->getStatusCode())->toBe(401)
            ->and($this->send('GET', '/me', cookies: $second)->getStatusCode())->toBe(200)
            ->and($this->countRows('sessions'))->toBe(1);
    });
});

describe('/me', function () {
    it('rejects a request without a session cookie', function () {
        expect($this->send('GET', '/me')->getStatusCode())->toBe(401);
    });

    it('rejects an unknown session token', function () {
        ['cookie' => $cookie] = $this->login(USER_EMAIL, USER_PASSWORD);
        $forged = [array_key_first($cookie) => str_repeat('0', 64)];

        expect($this->send('GET', '/me', cookies: $forged)->getStatusCode())->toBe(401);
    });

    it('returns the same session body as login', function () {
        ['response' => $login, 'cookie' => $cookie] = $this->login(USER_EMAIL, USER_PASSWORD);

        $response = $this->send('GET', '/me', cookies: $cookie);

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response))->toBe($this->json($login));
    });
});

describe('logout', function () {
    it('rejects a request without a session cookie', function () {
        expect($this->send('POST', '/auth/logout')->getStatusCode())->toBe(401);
    });

    it('rejects a missing or wrong CSRF token and keeps the session', function (array $headers) {
        ['cookie' => $cookie] = $this->login(USER_EMAIL, USER_PASSWORD);

        $response = $this->send('POST', '/auth/logout', cookies: $cookie, headers: $headers);

        expect($response->getStatusCode())->toBe(403)
            ->and($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(200)
            ->and($this->countRows('sessions'))->toBe(1);
    })->with([
        'no token' => [[]],
        'wrong token' => [['X-CSRF-Token' => str_repeat('0', 64)]],
    ]);

    it('ends the session and clears the cookie', function () {
        ['cookie' => $cookie, 'csrf' => $csrf] = $this->login(USER_EMAIL, USER_PASSWORD);

        $response = $this->send('POST', '/auth/logout', cookies: $cookie, headers: ['X-CSRF-Token' => $csrf]);

        expect($response->getStatusCode())->toBe(204)
            ->and($this->sessionCookie($response))->toBe([array_key_first($cookie) => ''])
            ->and($response->getHeaderLine('Set-Cookie'))->toContain('Max-Age=0')
            ->and($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(401)
            ->and($this->countRows('sessions'))->toBe(0);
    });
});

describe('login transaction', function () {
    it('rolls back every login write when the responder rejects the session', function () {
        ['cookie' => $oldCookie] = $this->login(USER_EMAIL, USER_PASSWORD);
        $sessionsBefore = $this->countRows('sessions');

        // A fresh app: $this->app has already built LoginController with the real responder.
        $rejecting = $this->bootApp();
        $this->swap(SessionResponder::class, new class implements SessionResponder {
            public function respond(Session $session): object
            {
                throw new ForbiddenException();
            }
        }, $rejecting);

        $response = $this->send(
            'POST',
            '/auth/login',
            ['email' => USER_EMAIL, 'password' => USER_PASSWORD],
            cookies: $oldCookie,
            app: $rejecting,
        );

        // 403, not 500: the responder's exception survives the rollback.
        expect($response->getStatusCode())->toBe(403)
            ->and($response->hasHeader('Set-Cookie'))->toBeFalse()
            ->and($this->countRows('sessions'))->toBe($sessionsBefore)
            // Deleting the old session happens inside the transaction too.
            ->and($this->send('GET', '/me', cookies: $oldCookie)->getStatusCode())->toBe(200);
    });
});

describe('login throttle', function () {
    it('blocks an email after five failures, even with the right password', function () {
        for ($i = 0; $i < 5; $i++) {
            expect($this->login(USER_EMAIL, 'wrong-horse')['response']->getStatusCode())->toBe(401);
        }

        $response = $this->login(USER_EMAIL, USER_PASSWORD)['response'];

        expect($response->getStatusCode())->toBe(429)
            // The full 15-minute window; a literal so this survives LoginThrottle's removal.
            ->and($response->getHeaderLine('Retry-After'))->toBe('900')
            ->and($response->hasHeader('Set-Cookie'))->toBeFalse();
    });

    it('counts failures for an email regardless of case', function () {
        $variants = [
            'user@example.test',
            'USER@example.test',
            'User@Example.test',
            'user@EXAMPLE.TEST',
            'USER@EXAMPLE.TEST',
        ];
        foreach ($variants as $email) {
            $this->login($email, 'wrong-horse');
        }

        expect($this->login(USER_EMAIL, USER_PASSWORD)['response']->getStatusCode())->toBe(429);
    });

    it('clears the email count after a successful login', function () {
        for ($i = 0; $i < 4; $i++) {
            $this->login(USER_EMAIL, 'wrong-horse');
        }
        expect($this->login(USER_EMAIL, USER_PASSWORD)['response']->getStatusCode())->toBe(200);

        for ($i = 0; $i < 4; $i++) {
            expect($this->login(USER_EMAIL, 'wrong-horse')['response']->getStatusCode())->toBe(401);
        }
        expect($this->login(USER_EMAIL, USER_PASSWORD)['response']->getStatusCode())->toBe(200);
    });

    it('blocks an IP after twenty failures across any emails', function () {
        // Malformed requests count against the IP without running bcrypt, which keeps this fast.
        for ($i = 0; $i < 20; $i++) {
            expect($this->send('POST', '/auth/login', [])->getStatusCode())->toBe(401);
        }

        expect($this->login(USER_EMAIL, USER_PASSWORD)['response']->getStatusCode())->toBe(429);
    });
});
