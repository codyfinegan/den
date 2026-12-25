<?php

declare(strict_types=1);

namespace Den\Auth\Tasks;

use DateTimeImmutable;
use Den\Auth\RateLimit;
use Den\Auth\RateLimiter;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;

final class PruneRateLimitsTask implements Task
{
    public function __construct(
        private RateLimiter $rateLimiter,
    ) {
    }

    public static function name(): string
    {
        return 'den:prune-rate-limits';
    }

    public static function schedule(): Schedule
    {
        return Schedule::everyMinutes(15);
    }

    public function run(DateTimeImmutable $now): void
    {
        $buckets = [
            RateLimit::loginEmail(),
            RateLimit::loginIp(),
            RateLimit::passwordEmail(),
            RateLimit::passwordIp(),
        ];

        foreach ($buckets as $bucket) {
            $this->rateLimiter->prune($bucket, $now->getTimestamp());
        }
    }
}
