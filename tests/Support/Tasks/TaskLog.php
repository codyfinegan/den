<?php

declare(strict_types=1);

namespace Tests\Support\Tasks;

use Closure;
use DateTimeImmutable;

/**
 * Test-only: what the fixture tasks did. The container shares one, so tests read the same log.
 */
final class TaskLog
{
    /** @var list<string> task names, in the order they ran */
    public array $ran = [];

    /** @var list<DateTimeImmutable> the time each run was given */
    public array $times = [];

    /** Called while a task runs, so a test can look at or change things mid-run. */
    public ?Closure $during = null;

    public function record(string $name, DateTimeImmutable $now): void
    {
        $this->ran[] = $name;
        $this->times[] = $now;

        if ($this->during !== null) {
            ($this->during)($name);
        }
    }
}
