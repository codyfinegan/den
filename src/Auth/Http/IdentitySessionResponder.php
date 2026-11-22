<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use SweetnLeo\Den\Auth\Http\Resource\IdentitySessionResource;
use SweetnLeo\Den\Auth\Session;

final readonly class IdentitySessionResponder implements SessionResponder
{
    public function respond(Session $session): object
    {
        return IdentitySessionResource::fromSession($session);
    }
}
