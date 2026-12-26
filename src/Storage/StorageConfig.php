<?php

declare(strict_types=1);

namespace Den\Storage;

final readonly class StorageConfig
{
    public function __construct(
        public string $storagePath,
    ) {
        if (!str_starts_with($storagePath, '/')) {
            throw new \InvalidArgumentException(
                'storage path must be an absolute path, got "' . $storagePath . '".'
            );
        }
    }

    /**
     * Create a new configuration option based on the env vars.
     *
     * @param null|array<string, string> $env
     */
    public static function fromEnv(string $baseDir, ?array $env = null): self
    {
        $env ??= getenv();

        return new self(
            storagePath: ($env['STORAGE_PATH'] ?? '') ?: $baseDir . '/var/storage',
        );
    }
}
