<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

use InvalidArgumentException;
use SweetnLeo\Den\Database\Database;

/**
 * Single-use tokens for setting or resetting a password. The raw token goes in the emailed
 * link; only its SHA-256 is stored.
 */
final readonly class PasswordTokenRepository
{
    public const int RESET_LIFETIME = 60 * 60;
    public const int INVITE_LIFETIME = 60 * 60 * 24 * 7;

    public function __construct(
        private Database $database,
    ) {
    }

    /**
     * Create a token for the user and return the raw value. It is never stored, so this is the
     * only chance to read it. The user's earlier unused tokens are deleted: only the newest link works.
     */
    public function create(int $userId, int $lifetime, int $now): string
    {
        if ($lifetime <= 0) {
            throw new InvalidArgumentException('Token lifetime must be positive');
        }

        $token = bin2hex(random_bytes(32));

        $this->database
            ->prepare('DELETE FROM password_tokens WHERE user_id = :user_id AND used_at IS NULL')
            ->execute(['user_id' => $userId]);

        $this->database->prepare(
            'INSERT INTO password_tokens (token_hash, user_id, created_at, expires_at)
                VALUES (:token_hash, :user_id, :now, :expires_at)'
        )->execute([
            'token_hash' => self::hash($token),
            'user_id' => $userId,
            'now' => $now,
            'expires_at' => $now + $lifetime,
        ]);

        return $token;
    }

    /**
     * Mark the token used and return its user id, or null if it is unknown, used or expired.
     * One conditional UPDATE, so two requests racing with the same token can't both succeed.
     */
    public function consume(string $token, int $now): ?int
    {
        $statement = $this->database->prepare(
            'UPDATE password_tokens SET used_at = :now
                WHERE token_hash = :token_hash
                  AND used_at IS NULL
                  AND expires_at > :now
                RETURNING user_id'
        );
        $statement->execute(['token_hash' => self::hash($token), 'now' => $now]);
        $userId = $statement->fetchColumn();
        $statement->closeCursor();

        return $userId === false ? null : (int) $userId;
    }

    /**
     * Delete used and expired tokens. Returns how many went.
     */
    public function purge(int $now): int
    {
        $statement = $this->database->prepare(
            'DELETE FROM password_tokens WHERE used_at IS NOT NULL OR expires_at <= :now'
        );
        $statement->execute(['now' => $now]);

        return $statement->rowCount();
    }

    private static function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
