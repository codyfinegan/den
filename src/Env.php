<?php

declare(strict_types=1);

namespace SweetnLeo\Den;

final class Env
{
    /**
     * @param array<string, string> $env
     * @param list<string> $vars
     */
    public static function requireEnvVars(array $env, array $vars): void
    {
        $missing = array_filter(
            $vars,
            static fn(string $key): bool => !isset($env[$key]) || $env[$key] === '',
        );
        if ($missing !== []) {
            throw new \RuntimeException('Missing required env vars: ' . implode(', ', $missing));
        }
    }
}
