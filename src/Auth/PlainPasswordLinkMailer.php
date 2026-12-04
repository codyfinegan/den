<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

use SweetnLeo\Den\Config;
use SweetnLeo\Den\Mail\Mailer;
use SweetnLeo\Den\Mail\Message;

/**
 * Den's default password link email: plain text, linking to ORIGIN_URL + PATH.
 *
 * The token goes in the URL fragment, which browsers never send to a server, so it stays out of
 * access logs and Referer headers. The front end reads it from `location.hash` and posts it to
 * the set-password route.
 */
final readonly class PlainPasswordLinkMailer implements PasswordLinkMailer
{
    public const string PATH = '/password/set';

    public function __construct(
        private Mailer $mailer,
        private Config $config,
    ) {
    }

    public function send(Identity $identity, string $token, int $lifetime): void
    {
        $link = rtrim($this->config->originUrl, '/') . self::PATH . '#token=' . rawurlencode($token);
        $expiry = self::describe($lifetime);

        $text = <<<TEXT
            Use this link to set your password:

            {$link}

            It works once, and expires in {$expiry}. If you didn't ask for it, ignore this email:
            your password hasn't changed.
            TEXT;

        $this->mailer->send(new Message([$identity->email], 'Set your password', $text, null));
    }

    private static function describe(int $seconds): string
    {
        foreach ([86400 => 'day', 3600 => 'hour', 60 => 'minute'] as $unit => $name) {
            if ($seconds >= $unit && $seconds % $unit === 0) {
                $count = intdiv($seconds, $unit);

                return $count . ' ' . $name . ($count === 1 ? '' : 's');
            }
        }

        return $seconds . ' seconds';
    }
}
