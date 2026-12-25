<?php

declare(strict_types=1);

// Emits a file in its own process: php emit.php <method> <status> <file> <buffers>
// <buffers> is how many output buffers to open first, or 'stuck' for one PHP can't remove.
// The body goes to stdout; how many bytes of the file were read goes to stderr, after any PHP errors.

use Den\Http\ResponseEmitter;
use Nyholm\Psr7\Response;
use Nyholm\Psr7\Stream;

require __DIR__ . '/../../vendor/autoload.php';

[, $method, $status, $file, $buffers] = $argv;

if ($buffers === 'stuck') {
    ob_start(null, 0, 0);
} else {
    for ($i = 0; $i < (int) $buffers; $i++) {
        ob_start();
    }
}

$body = Stream::create(fopen($file, 'rb'));
new ResponseEmitter()->emit(new Response((int) $status, [], $body), $method);
fwrite(STDERR, 'read ' . $body->tell());
