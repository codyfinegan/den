<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

final class Identity implements \JsonSerializable
{
    public function __construct(
        protected(set) int $id,
        protected(set) string $email,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromRow(array $row, string $prefix = ''): self
    {
        return new self(
            id: $row[$prefix . 'id'],
            email: $row[$prefix . 'email'],
        );
    }

    public function jsonSerialize(): never
    {
        throw new \LogicException('Serialize an Identity through a response DTO');
    }
}
