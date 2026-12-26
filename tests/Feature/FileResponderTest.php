<?php

declare(strict_types=1);

use Den\Storage\FileResponder;
use Den\Storage\StorageConfig;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToReadFile;
use Monolog\Handler\TestHandler;
use Nyholm\Psr7\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Log\LoggerInterface;

// '/files/{path}' is a fixture route that sends the stored file through FileResponder.

const PNG_PIXEL = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

beforeEach(function () {
    $this->root = $this->tempDir();
    $this->swap(StorageConfig::class, new StorageConfig($this->root), $this->app);
    $this->storage = $this->app->container()->get(FilesystemOperator::class);

    // Call the helper directly, for its options.
    $this->respond = function (string $path, ?string $filename = null, bool $inline = false): ResponseInterface {
        return $this->app->container()->get(FileResponder::class)
            ->respond(new ServerRequest('GET', '/'), $path, $filename, $inline);
    };
});

it('sends a stored file as a private download', function () {
    $this->storage->write('note.txt', 'hello');

    $response = $this->send('GET', '/files/note.txt');

    expect($response->getStatusCode())->toBe(200)
        ->and((string) $response->getBody())->toBe('hello')
        ->and($response->getHeader('Content-Type'))->toBe(['text/plain'])
        ->and($response->getHeader('Content-Length'))->toBe(['5'])
        ->and($response->getHeader('X-Content-Type-Options'))->toBe(['nosniff'])
        ->and($response->getHeader('Cache-Control'))->toBe(['private, no-cache'])
        ->and($response->getHeader('Content-Disposition'))
            ->toBe(["attachment; filename=\"note.txt\"; filename*=UTF-8''note.txt"]);
});

it('does not read a large file into memory', function () {
    // Sparse: 100 MB long, but takes no space on disk.
    $file = fopen($this->root . '/large.bin', 'w');
    ftruncate($file, 100 * 1024 * 1024);
    fclose($file);

    $before = memory_get_usage();
    memory_reset_peak_usage();
    $response = ($this->respond)('large.bin');

    expect($response->getHeaderLine('Content-Length'))->toBe('104857600')
        ->and($response->getBody()->tell())->toBe(0)
        ->and(memory_get_peak_usage() - $before)->toBeLessThan(50 * 1024 * 1024);
});

it('sends a file it cannot identify as plain bytes', function () {
    $this->storage->write('unknown', "\x00\x01\x02\x03");

    expect(($this->respond)('unknown')->getHeader('Content-Type'))->toBe(['application/octet-stream']);
});

describe('errors', function () {
    it('answers a missing file with a 404', function () {
        $response = $this->send('GET', '/files/missing.txt');

        expect($response->getStatusCode())->toBe(404)
            ->and($response->getHeader('Content-Type'))->toBe(['application/json']);
    });

    it('answers a folder with a 404', function () {
        $this->storage->createDirectory('folder');

        expect($this->send('GET', '/files/folder')->getStatusCode())->toBe(404);
    });

    it('logs a file it cannot read and answers with a 500, not a 404', function () {
        // A stub, because chmod() wouldn't stop root from reading the file.
        $storage = $this->createStub(FilesystemOperator::class);
        $storage->method('fileExists')->willReturn(true);
        $storage->method('mimeType')->willReturn('text/plain');
        $storage->method('readStream')->willThrowException(UnableToReadFile::fromLocation('note.txt'));

        $app = $this->bootApp();
        $this->swap(FilesystemOperator::class, $storage, $app);
        $log = new TestHandler();
        $app->container()->get(LoggerInterface::class)->setHandlers([$log]);

        expect($this->send('GET', '/files/note.txt', app: $app)->getStatusCode())->toBe(500)
            ->and($log->getRecords())->toHaveCount(1)
            ->and($log->getRecords()[0]->context['exception'])->toBeInstanceOf(UnableToReadFile::class);
    });
});

describe('inline', function () {
    it('shows a safe type only when asked', function (string $name, string $contents) {
        $this->storage->write($name, $contents);

        expect(($this->respond)($name, inline: true)->getHeaderLine('Content-Disposition'))->toStartWith('inline;')
            ->and(($this->respond)($name)->getHeaderLine('Content-Disposition'))->toStartWith('attachment;');
    })->with([
        'text' => ['note.txt', 'hello'],
        'image' => ['dot.png', base64_decode(PNG_PIXEL)],
        'PDF' => ['page.pdf', "%PDF-1.4\n%%EOF\n"],
    ]);

    it('downloads a type that can hold scripts, even when asked', function (string $name, string $contents) {
        $this->storage->write($name, $contents);

        expect(($this->respond)($name, inline: true)->getHeaderLine('Content-Disposition'))
            ->toStartWith('attachment;');
    })->with([
        'HTML' => ['page.html', '<html><script>alert(1)</script></html>'],
        'HTML named as an image' => ['photo.png', '<html><script>alert(1)</script></html>'],
        'SVG' => ['logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'],
        'unknown' => ['unknown', "\x00\x01\x02\x03"],
    ]);
});

describe('filename', function () {
    it('escapes the name for the header', function (string $filename, string $ascii, string $encoded) {
        $this->storage->write('note.txt', 'hello');

        expect(($this->respond)('note.txt', $filename)->getHeaderLine('Content-Disposition'))
            ->toBe("attachment; filename=\"{$ascii}\"; filename*=UTF-8''{$encoded}");
    })->with([
        'space' => ['my report.pdf', 'my report.pdf', 'my%20report.pdf'],
        'quote and backslash' => ['a"b\\c.pdf', 'a_b_c.pdf', 'a%22b%5Cc.pdf'],
        'line break' => ["a\r\nX-Bad: 1.pdf", 'a_X-Bad_ 1.pdf', 'a%0D%0AX-Bad%3A%201.pdf'],
        'accents' => ['Résumé.pdf', 'R_sum_.pdf', 'R%C3%A9sum%C3%A9.pdf'],
        // symfony/mime would fold a name this long over several lines, which PSR-7 refuses.
        'long' => [str_repeat('é', 100) . '.pdf', '_.pdf', str_repeat('%C3%A9', 100) . '.pdf'],
    ]);

    it("defaults to the stored file's own name, without its folder", function () {
        $this->storage->write('2026/日本.txt', 'hello');

        expect(($this->respond)('2026/日本.txt')->getHeaderLine('Content-Disposition'))
            ->toBe("attachment; filename=\"_.txt\"; filename*=UTF-8''%E6%97%A5%E6%9C%AC.txt");
    });
});

describe('caching', function () {
    beforeEach(function () {
        $this->storage->write('note.txt', 'hello');
        $this->etag = $this->send('GET', '/files/note.txt')->getHeaderLine('ETag');
    });

    it('answers a matching ETag with a 304 and no body', function (string $ifNoneMatch) {
        $header = str_replace('ETAG', $this->etag, $ifNoneMatch);
        $response = $this->send('GET', '/files/note.txt', headers: ['If-None-Match' => $header]);

        // Without its own type, the router would label the 304 as JSON.
        expect($response->getStatusCode())->toBe(304)
            ->and((string) $response->getBody())->toBe('')
            ->and($response->getHeader('ETag'))->toBe([$this->etag])
            ->and($response->getHeader('Content-Type'))->toBe(['text/plain'])
            ->and($response->getHeader('Cache-Control'))->toBe(['private, no-cache'])
            ->and($response->hasHeader('Content-Length'))->toBeFalse();
    })->with([
        'exact' => 'ETAG',
        'weak' => 'W/ETAG',
        'in a list' => '"other", ETAG',
        'any' => '*',
    ]);

    it('sends the file when the ETag does not match', function (string $ifNoneMatch) {
        $response = $this->send('GET', '/files/note.txt', headers: ['If-None-Match' => $ifNoneMatch]);

        expect($response->getStatusCode())->toBe(200)
            ->and((string) $response->getBody())->toBe('hello');
    })->with(['other' => '"other"', 'empty' => '']);

    it('uses a quoted ETag that stays the same until the file changes', function () {
        $etag = fn() => ($this->respond)('note.txt')->getHeaderLine('ETag');

        expect($this->etag)->toMatch('/^"[^"]+"$/')
            ->and($etag())->toBe($this->etag);

        $later = time() + 60;

        // Same size, later time.
        touch($this->root . '/note.txt', $later);
        clearstatcache();
        $touched = $etag();
        expect($touched)->not->toBe($this->etag);

        // Same time, different size.
        $this->storage->write('note.txt', 'hello again');
        touch($this->root . '/note.txt', $later);
        clearstatcache();
        expect($etag())->not->toBe($touched);
    });

    it('gives another file with the same size and time its own ETag', function () {
        $this->storage->write('other.txt', 'world');
        touch($this->root . '/other.txt', $this->storage->lastModified('note.txt'));
        clearstatcache();

        expect(($this->respond)('other.txt')->getHeaderLine('ETag'))->not->toBe($this->etag);
    });

    it('answers a missing file with a 404 even for If-None-Match: *', function () {
        expect($this->send('GET', '/files/missing.txt', headers: ['If-None-Match' => '*'])->getStatusCode())
            ->toBe(404);
    });
});
