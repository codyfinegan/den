<?php

declare(strict_types=1);

use SweetnLeo\Den\Scheduler\Schedule;

// Plain DateTimeImmutables: no container, no database.

beforeEach(function () {
    $this->at = fn (string $time, string $zone = 'UTC') => new DateTimeImmutable($time, new DateTimeZone($zone));

    /*
     * Steps through one local day a minute at a time, as cron would, starting just after a run the
     * evening before. Returns the local times the schedule came due, recording each as the last start.
     */
    $this->runsDuring = function (Schedule $schedule, string $date, string $zone): array {
        $tz = new DateTimeZone($zone);
        $start = new DateTimeImmutable("{$date} 00:00", $tz);
        $end = $start->modify('+1 day');
        $last = $start->getTimestamp() - 1;

        $runs = [];
        for ($t = $start->getTimestamp(); $t < $end->getTimestamp(); $t += 60) {
            $now = new DateTimeImmutable("@{$t}");
            if ($schedule->isDue($now, $last)) {
                $runs[] = $now->setTimezone($tz)->format('H:i T');
                $last = $t;
            }
        }

        return $runs;
    };
});

describe('every N minutes', function () {
    it('is due when it has never run', function () {
        expect(Schedule::everyMinutes(15)->isDue(($this->at)('2027-01-01 12:00'), null))->toBeTrue();
    });

    it('counts whole minutes, so a run that started late is still due on time', function () {
        $schedule = Schedule::everyMinutes(15);
        $last = ($this->at)('2027-01-01 12:00:02')->getTimestamp();

        expect($schedule->isDue(($this->at)('2027-01-01 12:14:59'), $last))->toBeFalse()
            ->and($schedule->isDue(($this->at)('2027-01-01 12:15:01'), $last))->toBeTrue()
            ->and($schedule->isDue(($this->at)('2027-01-01 12:15:00'), $last))->toBeTrue();
    });

    it('is due every minute with a one-minute schedule', function () {
        $last = ($this->at)('2027-01-01 12:00:30')->getTimestamp();

        expect(Schedule::everyMinutes(1)->isDue(($this->at)('2027-01-01 12:00:59'), $last))->toBeFalse()
            ->and(Schedule::everyMinutes(1)->isDue(($this->at)('2027-01-01 12:01:00'), $last))->toBeTrue();
    });

    it('refuses fewer than one minute', function (int $minutes) {
        Schedule::everyMinutes($minutes);
    })->with([0, -5])->throws(InvalidArgumentException::class, 'at least 1 minute');
});

describe('daily at a local time', function () {
    it('is due when it has never run', function () {
        $schedule = Schedule::dailyAt('09:00', 'Pacific/Auckland');

        expect($schedule->isDue(($this->at)('2027-01-01 00:00'), null))->toBeTrue();
    });

    it('is due from the local time onwards, until it has run', function () {
        $schedule = Schedule::dailyAt('09:00', 'Pacific/Auckland');
        $yesterday = ($this->at)('2027-01-14 09:00', 'Pacific/Auckland')->getTimestamp();

        expect($schedule->isDue(($this->at)('2027-01-15 08:59', 'Pacific/Auckland'), $yesterday))->toBeFalse()
            ->and($schedule->isDue(($this->at)('2027-01-15 09:00', 'Pacific/Auckland'), $yesterday))->toBeTrue()
            ->and($schedule->isDue(($this->at)('2027-01-15 17:00', 'Pacific/Auckland'), $yesterday))->toBeTrue()
            ->and($schedule->isDue(
                ($this->at)('2027-01-15 17:00', 'Pacific/Auckland'),
                ($this->at)('2027-01-15 09:00:01', 'Pacific/Auckland')->getTimestamp(),
            ))->toBeFalse();
    });

    it('runs once on a normal day, at the local time', function () {
        expect(($this->runsDuring)(Schedule::dailyAt('09:00', 'Pacific/Auckland'), '2027-01-15', 'Pacific/Auckland'))
            ->toBe(['09:00 NZDT']);
    });

    it('runs once on each daylight-saving change day', function (string $date, string $expected) {
        expect(($this->runsDuring)(Schedule::dailyAt('09:00', 'Pacific/Auckland'), $date, 'Pacific/Auckland'))
            ->toBe([$expected]);
    })->with([
        'clocks go back' => ['2027-04-04', '09:00 NZST'],
        'clocks go forward' => ['2027-09-26', '09:00 NZDT'],
    ]);

    it('runs once when its time is skipped or repeated by the change', function (string $date) {
        expect(($this->runsDuring)(Schedule::dailyAt('02:30', 'Pacific/Auckland'), $date, 'Pacific/Auckland'))
            ->toHaveCount(1);
    })->with([
        'repeated (clocks go back)' => ['2027-04-04'],
        'skipped (clocks go forward)' => ['2027-09-26'],
    ]);

    it('refuses a malformed time', function (string $time) {
        Schedule::dailyAt($time, 'UTC');
    })->with(['9am', '9:00', '24:00', '12:60', '12:00:00', ''])
        ->throws(InvalidArgumentException::class, 'Daily time must be HH:MM');

    it('refuses an unknown time zone', function () {
        Schedule::dailyAt('09:00', 'Mars/Base');
    })->throws(InvalidArgumentException::class, 'Unknown time zone "Mars/Base"');
});

it('describes itself for listings', function (Schedule $schedule, string $text) {
    expect($schedule->describe())->toBe($text);
})->with([
    'one minute' => [fn () => Schedule::everyMinutes(1), 'every minute'],
    'minutes' => [fn () => Schedule::everyMinutes(15), 'every 15 minutes'],
    'daily' => [fn () => Schedule::dailyAt('04:00', 'UTC'), 'daily at 04:00 UTC'],
]);
