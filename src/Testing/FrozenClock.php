<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Testing;

use DateInterval;
use DateTimeImmutable;
use Psr\Clock\ClockInterface;

final class FrozenClock implements ClockInterface
{
    private DateTimeImmutable $now;

    public function __construct(
        ?DateTimeImmutable $now = null,
    ) {
        $this->now = $now ?? new DateTimeImmutable('2026-01-01 00:00:00 UTC');
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }

    public function advance(DateInterval $interval): void
    {
        $this->now = $this->now->add($interval);
    }

    public function jump(DateTimeImmutable $date): void
    {
        $this->now = $date;
    }
}
