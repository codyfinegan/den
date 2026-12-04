<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

/**
 * Sends a member the link that sets their password. Den binds PlainPasswordLinkMailer; apps bind
 * their own for different wording or a different front-end route.
 */
interface PasswordLinkMailer
{
    /**
     * @param string $token The raw token from PasswordTokenRepository::create().
     * @param int $lifetime How long the token lasts, in seconds, so the email can say.
     */
    public function send(Identity $identity, string $token, int $lifetime): void;
}
