<?php

declare(strict_types=1);

namespace Den\Auth\Tasks;

use DateTimeImmutable;
use Den\Auth\PasswordTokenRepository;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;

final class PurgePasswordTokensTask implements Task
{
    public function __construct(
        private PasswordTokenRepository $passwordTokenRepository,
    ) {
    }

    public static function name(): string
    {
        return 'den:purge-password-tokens';
    }

    public static function schedule(): Schedule
    {
        return Schedule::dailyAt('04:00', 'UTC');
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->passwordTokenRepository->purge($now->getTimestamp());
    }
}
