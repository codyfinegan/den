<?php

declare(strict_types=1);

namespace Den\Scheduler;

use Den\Database\Database;

final class Lease
{
    public function __construct(
        private Database $database,
    ) {
    }

    public function acquire(string $holder, int $now, int $ttl): bool
    {
        $statement = $this->database->prepare('
            INSERT INTO scheduler_lease (id, holder, expires_at) VALUES (1, :holder, :expires_at)
            ON CONFLICT(id) DO
                UPDATE SET holder = excluded.holder, expires_at = excluded.expires_at
                WHERE scheduler_lease.expires_at <= :now
                RETURNING holder
        ');

        $statement->execute([
            ':holder' => $holder,
            ':now' => $now,
            ':expires_at' => $now + $ttl,
        ]);

        // execute() succeeds even when the WHERE blocks a takeover; only a returned row means we hold it.
        return $statement->fetch() !== false;
    }

    /**
     * Push the lease's expiry to $now + $ttl, if $holder still holds it.
     *
     * False means the lease was lost: it expired and another run took it (or released it).
     */
    public function renew(string $holder, int $now, int $ttl): bool
    {
        $statement = $this->database->prepare('
            UPDATE scheduler_lease SET expires_at = :expires_at
            WHERE id = 1 AND holder = :holder
        ');

        $statement->execute([
            ':holder' => $holder,
            ':expires_at' => $now + $ttl,
        ]);

        return $statement->rowCount() === 1;
    }

    /**
     * Give the lease up, if $holder still holds it. Another run's lease is left alone.
     */
    public function release(string $holder): void
    {
        $statement = $this->database->prepare('
            DELETE FROM scheduler_lease WHERE id = 1 AND holder = :holder
        ');

        $statement->execute([
            ':holder' => $holder,
        ]);
    }
}
