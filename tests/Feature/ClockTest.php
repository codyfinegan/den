<?php

declare(strict_types=1);

use SweetnLeo\Den\Auth\SessionRepository;

// Everything here moves $this->clock (a FrozenClock, set up in TestCase) instead of
// waiting, so it only passes once Den reads the time through ClockInterface.

beforeEach(function () {
    $this->email = 'clock@example.test';
    $this->password = 'correct-horse';
    $this->userId = $this->createUser($this->email, $this->password);
});

describe('timestamps', function () {
    it('stamps a new session with the clock', function () {
        $this->login($this->email, $this->password);
        $now = $this->clock->now()->getTimestamp();

        $row = $this->database()->query('SELECT created_at, last_seen_at, expires_at FROM sessions')->fetch();

        expect($row['created_at'])->toBe($now)
            ->and($row['last_seen_at'])->toBe($now)
            ->and($row['expires_at'])->toBe($now + SessionRepository::IDLE_TTL);
    });

    it('records applied migrations at the clock time', function () {
        // setUp() ran the migrator with the frozen clock already in the container.
        $times = $this->database()->query('SELECT DISTINCT applied_at FROM migrations')->fetchAll(PDO::FETCH_COLUMN);

        expect($times)->toBe([$this->clock->now()->getTimestamp()]);
    });
});

describe('session lifetime', function () {
    it('keeps a session that is used within the idle limit', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);

        $this->clock->advance(new DateInterval('PT' . (SessionRepository::IDLE_TTL - 60) . 'S'));

        expect($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(200);
    });

    it('ends a session left idle past the idle limit', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);

        $this->clock->advance(new DateInterval('PT' . (SessionRepository::IDLE_TTL + 1) . 'S'));

        expect($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(401);
    });

    it('only writes last_seen_at once the touch interval has passed', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);
        $loggedInAt = $this->clock->now()->getTimestamp();
        $lastSeen = fn () => (int) $this->database()->query('SELECT last_seen_at FROM sessions')->fetchColumn();

        $this->clock->advance(new DateInterval('PT' . (SessionRepository::TOUCH_INTERVAL - 1) . 'S'));
        $this->send('GET', '/me', cookies: $cookie);
        expect($lastSeen())->toBe($loggedInAt);

        $this->clock->advance(new DateInterval('PT2S'));
        $this->send('GET', '/me', cookies: $cookie);
        expect($lastSeen())->toBe($this->clock->now()->getTimestamp());
    });

    it('ends a busy session at its maximum lifetime', function () {
        ['cookie' => $cookie] = $this->login($this->email, $this->password);
        $createdAt = $this->clock->now();

        // A request every 20 days keeps it well inside the idle limit the whole time.
        for ($day = 20; $day * 86400 < SessionRepository::MAX_LIFETIME; $day += 20) {
            $this->clock->jump($createdAt->add(new DateInterval('P' . $day . 'D')));
            expect($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(200);
        }

        $this->clock->jump($createdAt->add(new DateInterval('PT' . (SessionRepository::MAX_LIFETIME - 1) . 'S')));
        expect($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(200);

        $this->clock->jump($createdAt->add(new DateInterval('PT' . (SessionRepository::MAX_LIFETIME + 1) . 'S')));
        expect($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(401);
    });
});

describe('login throttle window', function () {
    it('lets a blocked email log in again once the window has passed', function () {
        for ($i = 0; $i < 5; $i++) {
            $this->login($this->email, 'wrong-horse');
        }
        expect($this->login($this->email, $this->password)['response']->getStatusCode())->toBe(429);

        $this->clock->advance(new DateInterval('PT15M'));

        expect($this->login($this->email, $this->password)['response']->getStatusCode())->toBe(200);
    });
});
