<?php

declare(strict_types=1);

use Tests\Support\HttpServer;

// The emitter sends headers and closes output buffers, so it runs in a PHP process of its own: a
// script for what it reads, and a web server for what a client gets. Both have too little memory to
// hold the large file.

const EMITTER_MEMORY = '16M';
const LARGE_SIZE = 24 * 1024 * 1024;

beforeEach(function () {
    $this->large = (string) tempnam(sys_get_temp_dir(), 'den-large-');
    // Not a multiple of the emitter's read size, so a lost or repeated chunk changes the hash.
    $block = random_bytes(65_537);
    file_put_contents($this->large, substr(str_repeat($block, intdiv(LARGE_SIZE, 65_537) + 1), 0, LARGE_SIZE));
});

afterEach(function () {
    unlink($this->large);
});

describe('in a script', function () {
    beforeEach(function () {
        // Runs tests/Support/emit.php and returns the body's hash, and what it wrote to stderr.
        $this->emit = function (string $method, int $status, string $file, string $buffers = '0'): array {
            $process = proc_open(
                [
                    // A stuck buffer must not hang the suite: give up after 10 seconds.
                    'timeout', '10', PHP_BINARY, '-d', 'memory_limit=' . EMITTER_MEMORY,
                    '-d', 'display_errors=stderr', '-d', 'log_errors=0', '-d', 'output_buffering=0',
                    __DIR__ . '/../Support/emit.php', $method, (string) $status, $file, $buffers,
                ],
                [1 => ['pipe', 'w'], 2 => ['file', $errors = (string) tempnam(sys_get_temp_dir(), 'den-err-'), 'w']],
                $pipes,
            );
            $hash = hash_init('sha256');
            $bytes = hash_update_stream($hash, $pipes[1]);
            $code = proc_close($process);
            $stderr = (string) file_get_contents($errors, length: 2000);
            unlink($errors);

            return ['code' => $code, 'bytes' => $bytes, 'hash' => hash_final($hash), 'stderr' => $stderr];
        };
    });

    it('sends a file larger than the memory limit, whatever buffers are open', function (string $buffers) {
        expect(($this->emit)('GET', 200, $this->large, $buffers))->toBe([
            'code' => 0,
            'bytes' => LARGE_SIZE,
            'hash' => hash_file('sha256', $this->large),
            'stderr' => 'read ' . LARGE_SIZE,
        ]);
    })->with(['no buffer' => '0', 'one buffer' => '1', 'two buffers' => '2']);

    it('does not read a body it will not send', function (string $method, int $status) {
        $result = ($this->emit)($method, $status, $this->large);

        expect($result['bytes'])->toBe(0)
            ->and($result['stderr'])->toBe('read 0');
    })->with([
        'HEAD' => ['HEAD', 200],
        'no content' => ['POST', 204],
        'not modified' => ['GET', 304],
    ]);

    it('gives up on a buffer PHP cannot remove, and still sends the body', function () {
        $small = (string) tempnam(sys_get_temp_dir(), 'den-small-');
        file_put_contents($small, 'hello');

        $result = ($this->emit)('GET', 200, $small, 'stuck');
        unlink($small);

        expect($result['code'])->toBe(0)
            ->and($result['hash'])->toBe(hash('sha256', 'hello'))
            ->and($result['stderr'])->toEndWith('read 5');
    });
});

describe('over HTTP', function () {
    beforeEach(function () {
        $this->deferred = (string) tempnam(sys_get_temp_dir(), 'den-deferred-');
        $this->server = new HttpServer(EMITTER_MEMORY, [
            'LARGE_FILE' => $this->large,
            'DEFERRED_FILE' => $this->deferred,
        ]);

        // The after-response work runs once the client has gone, so wait for it.
        $this->waitForDeferred = function (): string {
            for ($i = 0; $i < 100 && filesize($this->deferred) === 0; $i++) {
                usleep(50_000);
                clearstatcache();
            }

            return (string) file_get_contents($this->deferred);
        };
    });

    afterEach(function () {
        $this->server->stop();
        unlink($this->deferred);
    });

    it('sends the status, headers and body once', function (string $method, string $path, int $status, string $body) {
        $response = $this->server->fetch($method, $path);

        expect($response['status'])->toBe($status)
            ->and($response['body'])->toBe($body)
            ->and($response['headers'])->toContain('Vary: Origin');
    })->with([
        'a string' => ['GET', '/small', 200, 'hello'],
        'a pipe' => ['GET', '/pipe', 200, 'piped'],
        'no content' => ['GET', '/empty', 204, ''],
        'HEAD' => ['HEAD', '/small', 200, ''],
    ]);

    it('streams a file larger than the memory limit', function () {
        expect(hash_file('sha256', "http://{$this->server->address}/large"))->toBe(hash_file('sha256', $this->large))
            ->and(($this->waitForDeferred)())->toBe((string) LARGE_SIZE)
            ->and($this->server->log())->not->toContain('Fatal error');
    });

    it('stops reading when the client leaves, and still runs the after-response work', function () {
        $connection = $this->server->request('GET', '/large');
        fread($connection, 8192);
        fclose($connection);

        $read = ($this->waitForDeferred)();

        expect($read)->not->toBe('')
            ->and((int) $read)->toBeLessThan(LARGE_SIZE);
    });
});
