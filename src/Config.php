<?php

declare(strict_types=1);

namespace SweetnLeo\Den;

use InvalidArgumentException;

final class Config
{
    private const string DEFAULT_COOKIE = '__Host-session';

    private const array REQUIRED = [
        'DATABASE_PATH',
        'APP_URL',
        'ORIGIN_URL',
    ];

    public function __construct(
        protected(set) string $databasePath,
        protected(set) string $appUrl,
        protected(set) string $originUrl,
        protected(set) string $cookieName = self::DEFAULT_COOKIE,
    ) {
        if (!str_starts_with($cookieName, '__Host-')) {
            throw new InvalidArgumentException('Cookie name must start with "__Host-"');
        }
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
            databasePath: $env['DATABASE_PATH'],
            appUrl: $env['APP_URL'],
            originUrl: $env['ORIGIN_URL'],
            cookieName: $env['COOKIE_NAME'] ?: self::DEFAULT_COOKIE,
        );
    }
}
