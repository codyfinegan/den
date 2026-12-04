<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

use SweetnLeo\Den\Database\Database;

final class CredentialsRepository
{
    /**
     * Hash of a password used for proper timing calculations.
     */
    private const string FIXED_DUMMY_HASH = '$2y$12$eHq8UTbgxF50.er3Tem9N.9DqN/MWkeC9irB9xZMrlMpu/5iOy912';

    public function __construct(
        private readonly Database $database,
    ) {
    }

    /**
     * @return array{id: int, email: string, password_hash: string}
     */
    public function findCredentialsByEmail(string $email): array
    {
        $statement = $this->database->prepare(
            '
            SELECT u.id AS user__id,
                   u.email AS user__email,
                   u.password_hash AS user__password_hash
            FROM users u
            WHERE u.email = :email
        '
        );
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();
        if (!$row || $row['user__password_hash'] === null) {
            $row = [
                'user__id' => -1,
                'user__email' => '',
                'user__password_hash' => self::FIXED_DUMMY_HASH,
            ];
        }

        return [
            'id' => $row['user__id'],
            'email' => $row['user__email'],
            'password_hash' => $row['user__password_hash'],
        ];
    }

    /**
     * Any user with this email, with or without a password: invited members who haven't set one
     * yet are found too. `users.email` is NOCASE, so case doesn't matter.
     */
    public function findIdentityByEmail(string $email): ?Identity
    {
        $statement = $this->database->prepare('SELECT id, email FROM users WHERE email = :email');
        $statement->execute(['email' => $email]);
        $row = $statement->fetch();

        return $row ? Identity::fromRow($row) : null;
    }

    public function findIdentityById(int $userId): ?Identity
    {
        $statement = $this->database->prepare('SELECT id, email FROM users WHERE id = :id');
        $statement->execute(['id' => $userId]);
        $row = $statement->fetch();

        return $row ? Identity::fromRow($row) : null;
    }

    public function updateHash(int $userId, string $password): void
    {
        $statement = $this->database->prepare(
            'UPDATE users SET password_hash = :password_hash WHERE id = :id'
        );
        $row = [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
            'id' => $userId,
        ];
        $statement->execute($row);
    }

    public function touchLastLoginAt(int $userId, int $now): void
    {
        $statement = $this->database->prepare(
            'UPDATE users SET last_login_at = :now WHERE id = :id'
        );
        $row = [
            'now' => $now,
            'id' => $userId,
        ];
        $statement->execute($row);
    }
}
