<?php

declare(strict_types=1);

namespace Den\Scheduler;

use Den\Database\Database;

final class TaskRunRepository
{
    public function __construct(
        private Database $database,
    ) {
    }

    public function lastStartedAt(string $name): ?int
    {
        $statement = $this->database->prepare('SELECT last_started_at FROM task_runs WHERE name = :name');

        $statement->execute([
            ':name' => $name,
        ]);

        $time = $statement->fetchColumn();
        if ($time === false) {
            return null;
        }
        return (int) $time;
    }

    public function started(string $name, int $now): void
    {
        $statement = $this->database->prepare('
            INSERT INTO task_runs (name, last_started_at) VALUES (:name, :now)
            ON CONFLICT (name) DO UPDATE SET
                last_started_at = excluded.last_started_at,
                last_finished_at = NULL,
                last_error = NULL
        ');

        $statement->execute([
            ':name' => $name,
            ':now' => $now,
        ]);
    }

    public function finished(string $name, int $now): void
    {
        $statement = $this->database->prepare('
            UPDATE task_runs SET last_finished_at = :now, last_error = NULL
                             WHERE name = :name
        ');

        $statement->execute([
            ':name' => $name,
            ':now' => $now,
        ]);

        $rowCount = $statement->rowCount();

        if ($rowCount !== 1) {
            throw new \LogicException(
                'finished did not update the correct number of rows. Expected 1, got ' . $rowCount
            );
        }
    }

    public function failed(string $name, int $now, string $error): void
    {
        $statement = $this->database->prepare('
            UPDATE task_runs SET last_finished_at = :now, last_error = :error
                             WHERE name = :name
        ');

        $statement->execute([
            ':name' => $name,
            ':now' => $now,
            ':error' => $error,
        ]);

        $rowCount = $statement->rowCount();

        if ($rowCount !== 1) {
            throw new \LogicException('failed did not update the correct number of rows. Expected 1, got ' . $rowCount);
        }
    }
}
