<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth;

use InvalidArgumentException;

final readonly class RateLimit
{
    public function __construct(
        public string $name,
        public int $window,
        public int $max
    ) {
        if (empty($name)) {
            throw new InvalidArgumentException('name cannot be empty.');
        }
        if ($window < 1) {
            throw new InvalidArgumentException('window must be greater than zero.');
        }
        if ($max < 1) {
            throw new InvalidArgumentException('max must be greater than zero.');
        }
    }

    public static function loginEmail(): self
    {
        return new self('login.email', 900, 5);
    }

    public static function loginIp(): self
    {
        return new self('login.ip', 900, 20);
    }
}
