<?php

declare(strict_types=1);

namespace Den\Auth\Http;

use Den\Auth\Http\Resource\IdentitySessionResource;
use Den\Auth\Session;

final readonly class IdentitySessionResponder implements SessionResponder
{
    public function respond(Session $session): object
    {
        return IdentitySessionResource::fromSession($session);
    }
}
