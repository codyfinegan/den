<?php

declare(strict_types=1);

namespace Den\Auth\Tasks;

use DateTimeImmutable;
use Den\Auth\SessionRepository;
use Den\Scheduler\Schedule;
use Den\Scheduler\Task;

final class PurgeSessionsTask implements Task
{
    public function __construct(
        private SessionRepository $sessionRepository,
    ) {
    }

    public static function name(): string
    {
        return 'den:purge-sessions';
    }

    public static function schedule(): Schedule
    {
        return Schedule::everyMinutes(60);
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->sessionRepository->purgeExpired($now->getTimestamp());
    }
}
