<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http\Resource;

use SweetnLeo\Den\Auth\Identity;

final readonly class IdentityResource
{
    public function __construct(
        public int $id,
        public string $email,
    ) {
    }

    public static function fromIdentity(Identity $identity): self
    {
        return new self(
            $identity->id,
            $identity->email,
        );
    }
}
