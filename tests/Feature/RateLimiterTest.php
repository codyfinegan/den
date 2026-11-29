<?php

declare(strict_types=1);

use SweetnLeo\Den\Auth\RateLimit;
use SweetnLeo\Den\Auth\RateLimiter;

// Written ahead of the limiter, against this shape (rename to match what you build):
//   new RateLimit(name: string, window: int seconds, max: int)
//   RateLimiter::tooMany(RateLimit, string $key, int $now): bool
//   RateLimiter::hit(RateLimit, string $key, int $now): void
//   RateLimiter::clear(RateLimit, string $key): void
//   RateLimiter::prune(RateLimit, int $now): void
// and a table named rate_limit_hits, from migrations/auth/004_rate_limit_hits.sql.

beforeEach(function () {
    $this->limiter = $this->app->container()->get(RateLimiter::class);
    $this->limit = new RateLimit(name: 'test.a', window: 60, max: 3);
    $this->now = $this->clock->now()->getTimestamp();
});

describe('limits', function () {
    it('allows a key until it reaches the maximum', function () {
        $this->limiter->hit($this->limit, 'key', $this->now);
        $this->limiter->hit($this->limit, 'key', $this->now);
        expect($this->limiter->tooMany($this->limit, 'key', $this->now))->toBeFalse();

        $this->limiter->hit($this->limit, 'key', $this->now);
        expect($this->limiter->tooMany($this->limit, 'key', $this->now))->toBeTrue();
    });

    it('counts each key separately', function () {
        for ($i = 0; $i < 3; $i++) {
            $this->limiter->hit($this->limit, 'one', $this->now);
        }

        expect($this->limiter->tooMany($this->limit, 'one', $this->now))->toBeTrue()
            ->and($this->limiter->tooMany($this->limit, 'two', $this->now))->toBeFalse();
    });

    it('keeps buckets apart even for the same key', function () {
        $other = new RateLimit(name: 'test.b', window: 60, max: 10);
        for ($i = 0; $i < 3; $i++) {
            $this->limiter->hit($this->limit, 'key', $this->now);
        }

        expect($this->limiter->tooMany($this->limit, 'key', $this->now))->toBeTrue()
            ->and($this->limiter->tooMany($other, 'key', $this->now))->toBeFalse();
    });
});

describe('window', function () {
    it('forgets hits once they are a full window old', function () {
        for ($i = 0; $i < 3; $i++) {
            $this->limiter->hit($this->limit, 'key', $this->now);
        }

        // Hits count while newer than now - window, matching LoginThrottle's boundary.
        expect($this->limiter->tooMany($this->limit, 'key', $this->now + 59))->toBeTrue()
            ->and($this->limiter->tooMany($this->limit, 'key', $this->now + 60))->toBeFalse();
    });

    it('only counts the hits still inside the window', function () {
        $this->limiter->hit($this->limit, 'key', $this->now);
        $this->limiter->hit($this->limit, 'key', $this->now + 30);
        $this->limiter->hit($this->limit, 'key', $this->now + 50);

        expect($this->limiter->tooMany($this->limit, 'key', $this->now + 55))->toBeTrue()
            // The first hit has dropped out; two remain.
            ->and($this->limiter->tooMany($this->limit, 'key', $this->now + 61))->toBeFalse();
    });
});

describe('clear and prune', function () {
    it('clears one key and leaves the others', function () {
        for ($i = 0; $i < 3; $i++) {
            $this->limiter->hit($this->limit, 'one', $this->now);
            $this->limiter->hit($this->limit, 'two', $this->now);
        }

        $this->limiter->clear($this->limit, 'one');

        expect($this->limiter->tooMany($this->limit, 'one', $this->now))->toBeFalse()
            ->and($this->limiter->tooMany($this->limit, 'two', $this->now))->toBeTrue();
    });

    it('prunes hits older than the window and keeps the rest', function () {
        $this->limiter->hit($this->limit, 'old', $this->now);
        for ($i = 0; $i < 3; $i++) {
            $this->limiter->hit($this->limit, 'recent', $this->now + 100);
        }

        $this->limiter->prune($this->limit, $this->now + 120);

        expect($this->countRows('rate_limit_hits'))->toBe(3)
            ->and($this->limiter->tooMany($this->limit, 'recent', $this->now + 120))->toBeTrue();
    });

    it('prunes only its own bucket', function () {
        $other = new RateLimit(name: 'test.b', window: 600, max: 10);
        $this->limiter->hit($this->limit, 'key', $this->now);
        $this->limiter->hit($other, 'key', $this->now);

        $this->limiter->prune($this->limit, $this->now + 120);

        expect($this->countRows('rate_limit_hits'))->toBe(1)
            ->and($this->limiter->tooMany(new RateLimit(name: 'test.b', window: 600, max: 1), 'key', $this->now + 120))
            ->toBeTrue();
    });
});

describe('migration', function () {
    it('replaces login_attempts with rate_limit_hits', function () {
        $tables = $this->database()
            ->query("SELECT name FROM sqlite_master WHERE type = 'table'")
            ->fetchAll(PDO::FETCH_COLUMN);

        expect($tables)->toContain('rate_limit_hits')
            ->not->toContain('login_attempts');
    });
});
