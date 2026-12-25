<?php

declare(strict_types=1);

namespace Tests\Support;

use RuntimeException;

/**
 * PHP's built-in web server running tests/Support/server.php, for what only happens over real HTTP.
 */
final class HttpServer
{
    public readonly string $address;

    /** @var resource */
    private $process;
    private string $logFile;

    /**
     * @param array<string, string> $env
     */
    public function __construct(string $memoryLimit, array $env)
    {
        // Let the system pick a free port, then hand it to the server.
        $socket = stream_socket_server('tcp://127.0.0.1:0');
        if ($socket === false) {
            throw new RuntimeException('Could not find a free port');
        }
        $this->address = (string) stream_socket_get_name($socket, false);
        fclose($socket);

        $this->logFile = (string) tempnam(sys_get_temp_dir(), 'den-server-');
        $log = ['file', $this->logFile, 'a'];
        $process = proc_open(
            [PHP_BINARY, '-d', "memory_limit={$memoryLimit}", '-S', $this->address, __DIR__ . '/server.php'],
            [1 => $log, 2 => $log],
            $pipes,
            env_vars: [...getenv(), ...$env],
        );
        if ($process === false) {
            throw new RuntimeException('Could not start the server');
        }
        $this->process = $process;

        for ($i = 0; $i < 100; $i++) {
            $connection = @stream_socket_client("tcp://{$this->address}", timeout: 1);
            if ($connection !== false) {
                fclose($connection);

                return;
            }
            usleep(50_000);
        }
        $this->stop();
        throw new RuntimeException('The server did not start');
    }

    /**
     * Send a request by hand and return the open connection, so a test can stop reading part-way.
     *
     * @return resource
     */
    public function request(string $method, string $path)
    {
        $connection = stream_socket_client("tcp://{$this->address}", timeout: 5);
        if ($connection === false) {
            throw new RuntimeException('Could not connect to the server');
        }
        stream_set_timeout($connection, 10);
        fwrite($connection, "{$method} {$path} HTTP/1.0\r\n\r\n");

        return $connection;
    }

    /**
     * @return array{status: int, headers: string, body: string}
     */
    public function fetch(string $method, string $path): array
    {
        $response = (string) stream_get_contents($this->request($method, $path));
        [$headers, $body] = explode("\r\n\r\n", $response, 2) + ['', ''];

        return ['status' => (int) substr($headers, 9, 3), 'headers' => $headers, 'body' => $body];
    }

    /** What the server printed: its own access log, and any PHP errors. */
    public function log(): string
    {
        return (string) file_get_contents($this->logFile);
    }

    public function stop(): void
    {
        proc_terminate($this->process, 9);
        proc_close($this->process);
        unlink($this->logFile);
    }
}
