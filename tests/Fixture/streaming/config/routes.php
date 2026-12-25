<?php

// Served by tests/Support/server.php in its own process, to test App::run() and ResponseEmitter over HTTP.

use League\Route\Router;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\StreamingController;

return static function (Router $r): void {
    $text = ['Content-Type' => 'text/plain'];

    $r->get('/small', static fn (): ResponseInterface => new Response(200, $text, 'hello'));
    $r->get('/empty', static fn (): ResponseInterface => new Response(204));
    // A pipe can't be rewound.
    $r->get('/pipe', static fn (): ResponseInterface => new Response(
        200,
        $text,
        Stream::create(popen('printf piped', 'r')),
    ));

    $r->get('/large', StreamingController::class);
};
