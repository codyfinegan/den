<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

use SweetnLeo\Den\Database\Database;

final class RateLimiter
{
    public function __construct(
        private Database $database,
    ) {
    }

    public function tooMany(RateLimit $rateLimit, string $key, int $now): bool
    {
        $statement = $this->database->prepare(
            '
            SELECT COUNT(*) FROM rate_limit_hits 
            WHERE bucket = :bucket AND key_hash = :key_hash
            AND hit_at > :since'
        );

        $statement->execute([
            ':bucket' => $rateLimit->name,
            ':key_hash' => $this->hash($rateLimit->name, $key),
            ':since' => $now - $rateLimit->window,
        ]);

        return (int)$statement->fetchColumn() >= $rateLimit->max;
    }

    private function hash(string $name, string $key): string
    {
        return hash('sha256', $name . '::' . $key);
    }

    public function hit(RateLimit $rateLimit, string $key, int $now): void
    {
        $statement = $this->database->prepare(
            'INSERT INTO rate_limit_hits (bucket, key_hash, hit_at) 
                    VALUES (:bucket, :key_hash, :hit_at)'
        );

        $statement->execute([
            ':bucket' => $rateLimit->name,
            ':key_hash' => $this->hash($rateLimit->name, $key),
            ':hit_at' => $now,
        ]);
    }

    public function clear(RateLimit $rateLimit, string $key): void
    {
        $statement = $this->database->prepare(
            'DELETE FROM rate_limit_hits WHERE bucket = :bucket AND key_hash = :key_hash'
        );
        $statement->execute([
            ':bucket' => $rateLimit->name,
            ':key_hash' => $this->hash($rateLimit->name, $key),
        ]);
    }

    public function prune(RateLimit $rateLimit, int $now): void
    {
        $statement = $this->database->prepare(
            'DELETE FROM rate_limit_hits WHERE bucket = :bucket AND hit_at <= :hit_at'
        );
        $statement->execute([
            ':bucket' => $rateLimit->name,
            ':hit_at' => $now - $rateLimit->window,
        ]);
    }
}
