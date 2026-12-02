<?php

declare(strict_types=1);

namespace SweetnLeo\Den;

use InvalidArgumentException;

final class Config
{
    private const string DEFAULT_COOKIE = '__Host-session';

    /** The shortest APP_SECRET accepted, in bytes once decoded from hex. */
    private const int MIN_SECRET_BYTES = 32;

    private const array REQUIRED = [
        'DATABASE_PATH',
        'APP_URL',
        'ORIGIN_URL',
        'APP_SECRET',
    ];

    /** The decoded APP_SECRET. Never handed out: callers get keys from deriveKey(). */
    private readonly string $secret;

    public function __construct(
        protected(set) string $databasePath,
        protected(set) string $appUrl,
        protected(set) string $originUrl,
        #[\SensitiveParameter]
        string $appSecret,
        protected(set) string $cookieName = self::DEFAULT_COOKIE,
    ) {
        if (!str_starts_with($cookieName, '__Host-')) {
            throw new InvalidArgumentException('Cookie name must start with "__Host-"');
        }

        $this->secret = self::decodeSecret($appSecret);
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
            appSecret: $env['APP_SECRET'],
            cookieName: ($env['COOKIE_NAME'] ?? '') ?: self::DEFAULT_COOKIE,
        );
    }

    /**
     * A 32-byte key for one purpose, derived from APP_SECRET.
     *
     * Each feature asks with its own label (e.g. "den.signed-links"), so no two
     * features share a key and none of them sees the secret itself.
     */
    public function deriveKey(string $purpose): string
    {
        if ($purpose === '') {
            throw new InvalidArgumentException('A derived key needs a purpose');
        }

        return hash_hmac('sha256', $purpose, $this->secret, true);
    }

    /**
     * @return array<string, string>
     */
    public function __debugInfo(): array
    {
        return [
            'databasePath' => $this->databasePath,
            'appUrl' => $this->appUrl,
            'originUrl' => $this->originUrl,
            'cookieName' => $this->cookieName,
            'secret' => '[redacted]',
        ];
    }

    private static function decodeSecret(#[\SensitiveParameter] string $hex): string
    {
        // Checked before hex2bin(), which warns and returns false on bad input.
        // Messages never include the value.
        if ($hex === '' || strlen($hex) % 2 !== 0 || !ctype_xdigit($hex)) {
            throw new InvalidArgumentException('APP_SECRET must be hex, e.g. from `openssl rand -hex 32`');
        }

        $secret = hex2bin($hex);
        if ($secret === false || strlen($secret) < self::MIN_SECRET_BYTES) {
            throw new InvalidArgumentException(
                'APP_SECRET must be at least ' . self::MIN_SECRET_BYTES * 2 . ' hex characters ('
                . self::MIN_SECRET_BYTES . ' bytes)'
            );
        }

        return $secret;
    }
}
