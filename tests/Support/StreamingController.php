<?php

declare(strict_types=1);

namespace Tests\Support;

use Den\Http\AfterResponse;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use Psr\Http\Message\ResponseInterface;

/**
 * Test-only: sends the file named by LARGE_FILE. After the response, writes how many bytes of it were
 * read to DEFERRED_FILE.
 */
final class StreamingController
{
    public function __construct(private AfterResponse $afterResponse)
    {
    }

    public function __invoke(): ResponseInterface
    {
        $body = Stream::create(fopen((string) getenv('LARGE_FILE'), 'rb'));
        $this->afterResponse->defer(static function () use ($body): void {
            file_put_contents((string) getenv('DEFERRED_FILE'), (string) $body->tell());
        });

        return new Response(200, ['Content-Type' => 'application/octet-stream'], $body);
    }
}
