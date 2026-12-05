<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Scheduler;

use DateTimeImmutable;
use DateTimeZone;
use InvalidArgumentException;

/**
 * When a task is due: every N minutes, or once a day at a local time in a time zone.
 */
final readonly class Schedule
{
    private function __construct(
        private ?int $minutes,
        private ?int $hour,
        private ?int $minute,
        private ?DateTimeZone $timeZone,
    ) {
    }

    /**
     * Due when never run, or when at least $minutes whole minutes have passed since the last start.
     */
    public static function everyMinutes(int $minutes): self
    {
        if ($minutes < 1) {
            throw new InvalidArgumentException(sprintf('A schedule needs at least 1 minute, got %d', $minutes));
        }

        return new self($minutes, null, null, null);
    }

    /**
     * Due when never run, or when the latest occurrence of $time in $timeZone came after the last start.
     *
     * @param string $time 24-hour 'HH:MM'
     * @param string $timeZone an IANA name such as 'Pacific/Auckland'
     */
    public static function dailyAt(string $time, string $timeZone): self
    {
        if (preg_match('/^([01]\d|2[0-3]):([0-5]\d)$/', $time, $match) !== 1) {
            throw new InvalidArgumentException(sprintf('Daily time must be HH:MM (24-hour), got "%s"', $time));
        }

        try {
            $zone = new DateTimeZone($timeZone);
        } catch (\Exception $e) {
            throw new InvalidArgumentException(sprintf('Unknown time zone "%s"', $timeZone), 0, $e);
        }

        return new self(null, (int) $match[1], (int) $match[2], $zone);
    }

    public function isDue(DateTimeImmutable $now, ?int $lastStartedAt): bool
    {
        if ($lastStartedAt === null) {
            return true;
        }

        if ($this->minutes !== null) {
            // Whole minutes: cron starts runs a second or two late, and raw seconds would let
            // 12:00:02 → 12:15:01 count as under 15 minutes.
            return intdiv($now->getTimestamp(), 60) - intdiv($lastStartedAt, 60) >= $this->minutes;
        }

        return $this->latestOccurrence($now)->getTimestamp() > $lastStartedAt;
    }

    /**
     * For listings, e.g. 'every 15 minutes' or 'daily at 09:00 Pacific/Auckland'.
     */
    public function describe(): string
    {
        if ($this->minutes !== null) {
            return $this->minutes === 1 ? 'every minute' : sprintf('every %d minutes', $this->minutes);
        }

        return sprintf('daily at %02d:%02d %s', $this->hour, $this->minute, $this->timeZone?->getName());
    }

    /**
     * The last time the daily time came round, at or before $now. A time skipped by a daylight-saving
     * change moves forward (PHP's rule) and a repeated one counts once, so each day has exactly one.
     */
    private function latestOccurrence(DateTimeImmutable $now): DateTimeImmutable
    {
        $today = $now->setTimezone($this->zone());
        $occurrence = $this->occurrenceOn($today);
        if ($occurrence <= $now) {
            return $occurrence;
        }

        return $this->occurrenceOn($today->modify('-1 day'));
    }

    /**
     * Built from the date and time as text, not with setTime(): setTime() keeps the offset of the
     * time it starts from, so on the day clocks go back a repeated time (02:30) would resolve to its
     * first occurrence in the morning and its second later on, and the task would run twice.
     */
    private function occurrenceOn(DateTimeImmutable $day): DateTimeImmutable
    {
        return new DateTimeImmutable(
            sprintf('%s %02d:%02d', $day->format('Y-m-d'), $this->hour, $this->minute),
            $this->zone(),
        );
    }

    private function zone(): DateTimeZone
    {
        return $this->timeZone ?? throw new \LogicException('Not a daily schedule');
    }
}
