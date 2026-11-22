<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http\Resource;

use SweetnLeo\Den\Auth\Session;

final readonly class IdentitySessionResource
{
    public function __construct(
        public string $csrfToken,
        public int $expiresAt,
        public IdentityResource $user,
    ) {
    }

    public static function fromSession(Session $session): self
    {
        return new self(
            $session->csrfToken,
            $session->expiresAt,
            IdentityResource::fromIdentity($session->identity),
        );
    }
}
