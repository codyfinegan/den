<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Http;

final class AfterResponse
{
    /**
     * @var list<callable(): void>
     */
    private array $queue = [];

    public function run(): void
    {
        while ($work = array_shift($this->queue)) {
            try {
                $work();
            } catch (\Throwable $e) {
                error_log((string) $e);
            }
        }
    }

    /**
     * @param callable(): void $work
     */
    public function defer(callable $work): void
    {
        $this->queue[] = $work;
    }

    public function count(): int
    {
        return count($this->queue);
    }
}
