<?php

declare(strict_types=1);

namespace Den\Http;

use Psr\Http\Message\ResponseInterface;

final class ResponseEmitter
{
    public function emit(ResponseInterface $response, string $method): void
    {
        if (headers_sent()) {
            throw new \Exception('Headers already sent');
        }

        foreach ($response->getHeaders() as $name => $values) {
            foreach ($values as $value) {
                header(sprintf('%s: %s', $name, $value), false);
            }
        }

        $statusCode = $response->getStatusCode();
        http_response_code($statusCode);

        // Body-less status codes
        if ($method === "HEAD" || $statusCode === 204 || $statusCode === 304) {
            return;
        }

        $body = $response->getBody();
        if ($body->isSeekable()) {
            $body->rewind();
        }

        while (ob_get_level() > 0 && ob_end_flush()) {
            // Condition handles the action
        }

        while (!$body->eof()) {
            if (connection_aborted()) {
                break;
            }
            echo $body->read(8192);
        }
    }
}
