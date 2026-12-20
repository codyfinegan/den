<?php

declare(strict_types=1);

use Den\Scheduler\Lease;

beforeEach(function () {
    $this->lease = $this->app->container()->get(Lease::class);
    $this->now = $this->clock->now()->getTimestamp();
    $this->ttl = 300;

    /** The lease row as [holder, expires_at], or null when nobody holds it. */
    $this->row = function (): ?array {
        $row = $this->database()
            ->query('SELECT holder, expires_at FROM scheduler_lease')
            ->fetch(PDO::FETCH_NUM);

        return $row === false ? null : $row;
    };
});

describe('acquire', function () {
    it('takes a free lease, expiring ttl seconds from now', function () {
        expect($this->lease->acquire('a', $this->now, $this->ttl))->toBeTrue()
            ->and(($this->row)())->toBe(['a', $this->now + $this->ttl]);
    });

    it('refuses a second holder while the lease is live, and leaves it untouched', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);

        expect($this->lease->acquire('b', $this->now + 10, $this->ttl))->toBeFalse()
            ->and(($this->row)())->toBe(['a', $this->now + $this->ttl]);
    });

    it('refuses the holder itself while the lease is live: renew() is how to extend it', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);

        expect($this->lease->acquire('a', $this->now + 10, $this->ttl))->toBeFalse();
    });

    it('lets another holder take over once the lease expires, and not a second before', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);
        $expiry = $this->now + $this->ttl;

        expect($this->lease->acquire('b', $expiry - 1, $this->ttl))->toBeFalse()
            ->and($this->lease->acquire('b', $expiry, $this->ttl))->toBeTrue()
            ->and(($this->row)())->toBe(['b', $expiry + $this->ttl]);
    });
});

describe('renew', function () {
    it('extends the lease for its holder', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);

        expect($this->lease->renew('a', $this->now + 60, $this->ttl))->toBeTrue()
            ->and(($this->row)())->toBe(['a', $this->now + 60 + $this->ttl]);
    });

    it('does nothing for someone who does not hold it', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);

        expect($this->lease->renew('b', $this->now + 60, $this->ttl))->toBeFalse()
            ->and(($this->row)())->toBe(['a', $this->now + $this->ttl]);
    });

    it('tells a run it lost the lease after another run took it over', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);
        $this->lease->acquire('b', $this->now + $this->ttl, $this->ttl);

        expect($this->lease->renew('a', $this->now + $this->ttl + 1, $this->ttl))->toBeFalse()
            ->and(($this->row)()[0])->toBe('b');
    });

    it('returns false when nobody holds the lease', function () {
        expect($this->lease->renew('a', $this->now, $this->ttl))->toBeFalse()
            ->and(($this->row)())->toBeNull();
    });
});

describe('release', function () {
    it('frees the lease for its holder, so another run can take it at once', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);
        $this->lease->release('a');

        expect(($this->row)())->toBeNull()
            ->and($this->lease->acquire('b', $this->now + 1, $this->ttl))->toBeTrue();
    });

    it('leaves another run\'s lease alone', function () {
        $this->lease->acquire('a', $this->now, $this->ttl);
        $this->lease->release('b');

        expect(($this->row)())->toBe(['a', $this->now + $this->ttl]);
    });

    it('is harmless when nobody holds the lease', function () {
        $this->lease->release('a');

        expect(($this->row)())->toBeNull();
    });
});
