<?php

declare(strict_types=1);

namespace Den\Scheduler;

use DateTimeImmutable;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Formatter\OutputFormatter;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * `schedule:run`: runs the `den.tasks` that are due, one after another. Meant for cron, every minute:
 * it prints only failures (and logs them in full), and does nothing while another run holds the lease.
 */
#[AsCommand('schedule:run', 'Run the scheduled tasks that are due')]
final class ScheduleRunCommand extends Command
{
    /** Renewed after each task, so only a single task has to finish within it. */
    private const int LEASE_SECONDS = 300;

    public function __construct(
        private readonly ContainerInterface $container,
        private readonly TaskList $taskList,
        private readonly Lease $lease,
        private readonly TaskRunRepository $taskRunRepository,
        private readonly ClockInterface $clock,
        private readonly LoggerInterface $logger,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $now = $this->clock->now();
        $holder = bin2hex(random_bytes(8));

        if (!$this->lease->acquire($holder, $now->getTimestamp(), self::LEASE_SECONDS)) {
            return self::SUCCESS;
        }

        $stderr = $output instanceof ConsoleOutputInterface ? $output->getErrorOutput() : $output;
        $failed = false;

        try {
            foreach ($this->taskList->all() as $name => $class) {
                $lastStartedAt = $this->taskRunRepository->lastStartedAt($name);
                if (!$class::schedule()->isDue($now, $lastStartedAt)) {
                    continue;
                }

                // Recorded before running, so a task that kills PHP waits its interval, not one minute.
                $this->taskRunRepository->started($name, $now->getTimestamp());
                if (!$this->runTask($name, $class, $now, $stderr)) {
                    $failed = true;
                }

                if (!$this->lease->renew($holder, $this->clock->now()->getTimestamp(), self::LEASE_SECONDS)) {
                    $stderr->writeln(sprintf('Stopped after %s: another run took over the lease', $name));
                    $failed = true;
                    break;
                }
            }
        } finally {
            $this->lease->release($holder);
        }

        return $failed ? self::FAILURE : self::SUCCESS;
    }

    /**
     * Build and run one task and record how it went. False means it failed.
     *
     * @param class-string<Task> $class
     */
    private function runTask(string $name, string $class, DateTimeImmutable $now, OutputInterface $stderr): bool
    {
        try {
            $this->container->get($class)->run($now);
        } catch (\Throwable $exception) {
            // Logged first, for the stack trace, and in case recording the failure fails too.
            $this->logger->error('Scheduled task failed', ['task' => $name, 'exception' => $exception]);

            $error = $exception::class . ': ' . $exception->getMessage();
            $this->taskRunRepository->failed($name, $this->clock->now()->getTimestamp(), $error);
            // One line per failure, and escaped: Symfony reads <...> as formatting.
            $line = sprintf('%s failed: %s', $name, preg_replace('/\s*\R\s*/', ' ', $error));
            $stderr->writeln(OutputFormatter::escape($line));

            return false;
        }

        $this->taskRunRepository->finished($name, $this->clock->now()->getTimestamp());

        return true;
    }
}
