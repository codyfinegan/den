<?php

declare(strict_types=1);

use SweetnLeo\Den\Console\Output;

beforeEach(function () {
    $this->stdout = fopen('php://memory', 'w+');
    $this->stderr = fopen('php://memory', 'w+');
    $this->output = new Output($this->stdout, $this->stderr);

    $this->read = function ($stream): string {
        rewind($stream);

        return stream_get_contents($stream);
    };
});

it('writes a line to stdout only, ending it with a newline', function () {
    $this->output->line('hello');

    expect(($this->read)($this->stdout))->toBe('hello' . PHP_EOL)
        ->and(($this->read)($this->stderr))->toBe('');
});

it('writes an error to stderr only, ending it with a newline', function () {
    $this->output->error('went wrong');

    expect(($this->read)($this->stderr))->toBe('went wrong' . PHP_EOL)
        ->and(($this->read)($this->stdout))->toBe('');
});

it('keeps lines in the order they were written', function () {
    $this->output->line('one');
    $this->output->line('');
    $this->output->line('two');

    expect(($this->read)($this->stdout))->toBe('one' . PHP_EOL . PHP_EOL . 'two' . PHP_EOL);
});

it('refuses a stream that is closed', function (string $which) {
    $closed = fopen('php://memory', 'w+');
    fclose($closed);
    $open = fopen('php://memory', 'w+');

    $which === 'stdout' ? new Output($closed, $open) : new Output($open, $closed);
})->with(['stdout', 'stderr'])->throws(InvalidArgumentException::class, 'Output needs two open streams');
