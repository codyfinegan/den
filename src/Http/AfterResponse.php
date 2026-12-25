<?php

declare(strict_types=1);

namespace Den\Http;

use Psr\Log\LoggerInterface;

final class AfterResponse
{
    /**
     * @var list<callable(): void>
     */
    private array $queue = [];

    public function __construct(
        private LoggerInterface $logger,
    ) {
    }

    public function run(): void
    {
        while ($work = array_shift($this->queue)) {
            try {
                $work();
            } catch (\Throwable $e) {
                $this->logger->error('After-response work failed', ['exception' => $e]);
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
