<?php

declare(strict_types=1);

use Den\Auth\RateLimit;
use Den\Auth\RateLimiter;
use Den\Auth\Tasks\PruneRateLimitsTask;
use Den\Auth\Tasks\PurgePasswordTokensTask;
use Den\Auth\Tasks\PurgeSessionsTask;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;

// Den's own scheduled tasks. "Stale" rows sit exactly on the limit and "current" ones a second
// inside it, so an off-by-one in either direction fails.

beforeEach(function () {
    $this->now = $this->clock->now()->getTimestamp();
    $this->userId = $this->createUser('member@example.test', 'correct-horse');

    $this->addSession = function (string $hash, int $expiresAt): void {
        $this->database()->prepare(
            'INSERT INTO sessions (token_hash, user_id, csrf_token, created_at, last_seen_at, expires_at)
                VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$hash, $this->userId, 'csrf', $this->now - 60, $this->now - 60, $expiresAt]);
    };

    $this->addToken = function (string $hash, int $expiresAt, ?int $usedAt = null): void {
        $this->database()->prepare(
            'INSERT INTO password_tokens (token_hash, user_id, created_at, expires_at, used_at)
                VALUES (?, ?, ?, ?, ?)'
        )->execute([$hash, $this->userId, $this->now - 60, $expiresAt, $usedAt]);
    };

    // One hit that has just left the limit's window and one still inside it.
    $this->addHits = function (RateLimit $limit): void {
        $limiter = $this->app->container()->get(RateLimiter::class);
        $limiter->hit($limit, 'someone', $this->now - $limit->window);
        $limiter->hit($limit, 'someone', $this->now - $limit->window + 1);
    };

    $this->runTask = fn (string $class) => $this->app->container()->get($class)->run($this->clock->now());

    $this->column = fn (string $sql): array => $this->database()->query($sql)->fetchAll(PDO::FETCH_COLUMN);
});

it('purges expired sessions and keeps current ones', function () {
    ($this->addSession)('stale', $this->now);
    ($this->addSession)('current', $this->now + 1);

    ($this->runTask)(PurgeSessionsTask::class);

    expect(($this->column)('SELECT token_hash FROM sessions'))->toBe(['current']);
});

it('purges used and expired password tokens and keeps usable ones', function () {
    ($this->addToken)('expired', $this->now);
    ($this->addToken)('used', $this->now + 3600, usedAt: $this->now - 1);
    ($this->addToken)('current', $this->now + 1);

    ($this->runTask)(PurgePasswordTokensTask::class);

    expect(($this->column)('SELECT token_hash FROM password_tokens'))->toBe(['current']);
});

it('prunes old hits from each of Den\'s buckets', function (RateLimit $limit) {
    ($this->addHits)($limit);

    ($this->runTask)(PruneRateLimitsTask::class);

    expect(($this->column)('SELECT hit_at FROM rate_limit_hits'))->toBe([$this->now - $limit->window + 1]);
})->with([
    'login.email' => fn () => RateLimit::loginEmail(),
    'login.ip' => fn () => RateLimit::loginIp(),
    'password.email' => fn () => RateLimit::passwordEmail(),
    'password.ip' => fn () => RateLimit::passwordIp(),
]);

it('leaves an app\'s own bucket for the app to prune', function () {
    ($this->addHits)(new RateLimit('app.search', 60, 10));

    ($this->runTask)(PruneRateLimitsTask::class);

    expect($this->countRows('rate_limit_hits'))->toBe(2);
});

it('runs all three from schedule:run', function () {
    ($this->addSession)('stale', $this->now);
    ($this->addToken)('stale', $this->now);
    ($this->addHits)(RateLimit::loginEmail());

    $application = $this->app->container()->get(Application::class);
    $application->setAutoExit(false);
    $code = new ApplicationTester($application)->run(['command' => 'schedule:run']);

    expect($code)->toBe(Command::SUCCESS)
        ->and($this->countRows('sessions'))->toBe(0)
        ->and($this->countRows('password_tokens'))->toBe(0)
        ->and($this->countRows('rate_limit_hits'))->toBe(1);
});

it('leaves cleanup to the scheduler when someone logs in', function () {
    ($this->addSession)('stale', $this->now);
    ($this->addHits)(RateLimit::loginEmail());
    ($this->addHits)(RateLimit::loginIp());

    ['response' => $response] = $this->login('member@example.test', 'correct-horse');

    expect($response->getStatusCode())->toBe(200)
        ->and(($this->column)("SELECT token_hash FROM sessions WHERE token_hash = 'stale'"))->toBe(['stale'])
        ->and($this->countRows('sessions'))->toBe(2)
        ->and($this->countRows('rate_limit_hits'))->toBe(4);
});
