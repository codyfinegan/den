<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Mail;

use SweetnLeo\Den\Env;
use Symfony\Component\Mime\Address;

final class MailConfig
{
    private const array REQUIRED = [
        'MAILER_DSN',
        'MAIL_FROM',
    ];

    public function __construct(
        #[\SensitiveParameter]
        protected(set) string $mailerDsn,
        protected(set) string $mailFrom,
    ) {
        $this->mailFrom = Address::create($this->mailFrom)->toString();
    }

    /**
     * Create a new configuration option based on the env vars.
     *
     * @param null|array<string, string> $env
     * @return self
     */
    public static function fromEnv(?array $env = null): self
    {
        $env ??= getenv();

        Env::requireEnvVars($env, self::REQUIRED);

        return new self(
            mailerDsn: $env['MAILER_DSN'],
            mailFrom: $env['MAIL_FROM'],
        );
    }
}
