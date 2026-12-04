<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Console;

use InvalidArgumentException;

/**
 * Where a command writes. The runner passes STDOUT and STDERR; tests pass php://memory streams.
 */
final class Output
{
    /**
     * @param resource $stdout
     * @param resource $stderr
     */
    public function __construct(
        private $stdout,
        private $stderr,
    ) {
        if (!is_resource($stdout) || !is_resource($stderr)) {
            throw new InvalidArgumentException('Output needs two open streams');
        }
    }

    public function line(string $text): void
    {
        fwrite($this->stdout, $text . PHP_EOL);
    }

    public function error(string $text): void
    {
        fwrite($this->stderr, $text . PHP_EOL);
    }
}
