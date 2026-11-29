<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use SweetnLeo\Den\Auth\Session;
use SweetnLeo\Den\Auth\SessionRepository;

// /maybe-me sits behind OptionalSessionMiddleware in the fixture app and answers
// {session: bool, userId: ?int}. The required SessionMiddleware is covered in AuthTest.

beforeEach(function () {
    $this->email = 'optional@example.test';
    $this->password = 'correct-horse';
    $this->userId = $this->createUser($this->email, $this->password);
});

describe('optional session', function () {
    it('runs the handler without a session when there is no cookie', function () {
        $response = $this->send('GET', '/maybe-me');

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response))->toBe(['session' => false, 'userId' => null]);
    });

    it('attaches the session when the cookie is valid', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);

        $response = $this->send('GET', '/maybe-me', cookies: $cookie);

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response))->toBe(['session' => true, 'userId' => $this->userId]);
    });

    it('touches the session like the required middleware does', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);

        $this->clock->advance(new DateInterval('PT' . (SessionRepository::TOUCH_INTERVAL + 1) . 'S'));
        $this->send('GET', '/maybe-me', cookies: $cookie);

        $lastSeen = (int) $this->database()->query('SELECT last_seen_at FROM sessions')->fetchColumn();
        expect($lastSeen)->toBe($this->clock->now()->getTimestamp());
    });

    it('treats an expired session as logged out', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);

        $this->clock->advance(new DateInterval('PT' . (SessionRepository::IDLE_TTL + 1) . 'S'));
        $response = $this->send('GET', '/maybe-me', cookies: $cookie);

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response)['session'])->toBeFalse();
    });

    it('treats an unknown session token as logged out', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);
        $forged = [array_key_first($cookie) => str_repeat('0', 64)];

        $response = $this->send('GET', '/maybe-me', cookies: $forged);

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response)['session'])->toBeFalse();
    });

    // Optional behaviour from the roadmap. Delete this test if you decide not to clear stale cookies.
    it('clears a cookie that no longer matches a session', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);
        $forged = [array_key_first($cookie) => str_repeat('0', 64)];

        $response = $this->send('GET', '/maybe-me', cookies: $forged);

        expect($this->sessionCookie($response))->toBe([array_key_first($cookie) => ''])
            ->and($response->getHeaderLine('Set-Cookie'))->toContain('Max-Age=0');
    });

    it('does not set a cookie when the request had none', function () {
        expect($this->send('GET', '/maybe-me')->hasHeader('Set-Cookie'))->toBeFalse();
    });

    it('rejects a POST with a session but a missing or wrong CSRF token', function (array $headers) {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);

        $response = $this->send('POST', '/maybe-me', cookies: $cookie, headers: $headers);

        expect($response->getStatusCode())->toBe(403);
    })->with([
        'no token' => [[]],
        'wrong token' => [['X-CSRF-Token' => str_repeat('0', 64)]],
    ]);

    it('accepts a POST with a session and the right CSRF token', function () {
        ['cookie' => $cookie, 'csrf' => $csrf] = $this->login($this->email, $this->password);

        $response = $this->send('POST', '/maybe-me', cookies: $cookie, headers: ['X-CSRF-Token' => $csrf]);

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response)['session'])->toBeTrue();
    });

    it('accepts a POST with no session, since nothing is authenticated', function () {
        $response = $this->send('POST', '/maybe-me');

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response)['session'])->toBeFalse();
    });
});

describe('Session request accessors', function () {
    it('returns null from tryFromRequest when no session is attached', function () {
        expect(Session::tryFromRequest(new ServerRequest('GET', '/')))->toBeNull();
    });

    it('still throws from fromRequest when no session is attached', function () {
        expect(fn () => Session::fromRequest(new ServerRequest('GET', '/')))->toThrow(LogicException::class);
    });
});
