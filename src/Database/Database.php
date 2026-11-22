<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Database;

final class Database extends \PDO
{
    /**
     * @template T
     * @param callable(): T $work
     * @return T
     * @throws \Throwable
     */
    public function transaction(callable $work): mixed
    {
        if ($this->inTransaction()) {
            throw new \LogicException('Nested transactions are not supported');
        }

        $this->exec('BEGIN IMMEDIATE');
        try {
            $result = $work();
            $this->exec('COMMIT');
        } catch (\Throwable $e) {
            if ($this->inTransaction()) {
                $this->exec('ROLLBACK');
            }
            throw $e;
        }

        return $result;
    }
}
