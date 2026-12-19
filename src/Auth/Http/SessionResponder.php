<?php

declare(strict_types=1);

namespace Den\Auth\Http;

use Den\Auth\Session;

interface SessionResponder
{
    /**
     * Returns the JSON body sent by login and `/me`;
     * may throw an HTTP exception to reject the session.
     */
    public function respond(Session $session): object;
}
