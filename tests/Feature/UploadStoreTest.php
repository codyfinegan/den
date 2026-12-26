<?php

declare(strict_types=1);

use Den\Storage\FileResponder;
use Den\Storage\StorageConfig;
use Den\Storage\StoredFile;
use Den\Storage\UploadStore;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToDeleteFile;
use League\Flysystem\UnableToWriteFile;
use League\MimeTypeDetection\FinfoMimeTypeDetector;
use League\Route\Http\Exception as HttpException;
use Nyholm\Psr7\ServerRequest;
use Nyholm\Psr7\Stream;
use Nyholm\Psr7\UploadedFile;

const UPLOAD_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==';

beforeEach(function () {
    $this->root = $this->tempDir();
    $this->swap(StorageConfig::class, new StorageConfig($this->root), $this->app);

    // The client always claims to send a PNG, so no test can pass by trusting it.
    $this->upload = function (
        string $contents,
        ?string $name = 'photo.png',
        int $error = UPLOAD_ERR_OK,
    ): UploadedFile {
        $body = $error === UPLOAD_ERR_OK ? Stream::create($contents) : '';

        return new UploadedFile($body, strlen($contents), $error, $name, 'image/png');
    };

    $this->request = fn(array $files, array $headers = []): ServerRequest =>
        new ServerRequest('POST', '/', $headers)->withUploadedFiles($files);

    $this->store = function (
        ServerRequest $request,
        int $maxBytes = 1000,
        array $types = ['text/plain', 'image/png'],
    ): StoredFile {
        return $this->app->container()->get(UploadStore::class)->store($request, 'file', $maxBytes, $types);
    };

    // The status an upload is refused with, having checked that nothing was stored.
    $this->refusal = function (ServerRequest $request): int {
        try {
            ($this->store)($request);
        } catch (HttpException $exception) {
            expect($exception->getMessage())->not->toBe('')
                ->and($this->root . '/uploads')->not->toBeDirectory();

            return $exception->getStatusCode();
        }

        $this->fail('Expected the upload to be refused');
    };
});

it('stores a file and describes it', function () {
    $stored = ($this->store)(($this->request)(['file' => ($this->upload)('hello', 'My notes.txt')]));

    expect($stored->path)->toMatch('#^uploads/[0-9a-f]{32}\.txt$#')
        ->and($stored->name)->toBe('My notes.txt')
        ->and($stored->type)->toBe('text/plain')
        ->and($stored->size)->toBe(5)
        ->and(file_get_contents($this->root . '/' . $stored->path))->toBe('hello');
});

it('stores all of a file longer than the part it reads to detect the type', function () {
    $contents = str_repeat("0123456789abcde\n", 10_000);

    $stored = ($this->store)(($this->request)(['file' => ($this->upload)($contents)]), 200_000);

    expect($stored->size)->toBe(160_000)
        ->and(file_get_contents($this->root . '/' . $stored->path) === $contents)->toBeTrue();
});

it('gives the same file a new path each time', function () {
    $first = ($this->store)(($this->request)(['file' => ($this->upload)('hello')]));
    $second = ($this->store)(($this->request)(['file' => ($this->upload)('hello')]));

    expect($first->path)->not->toBe($second->path);
});

it('stores a file that FileResponder can send back under its original name', function () {
    $stored = ($this->store)(($this->request)(['file' => ($this->upload)('hello', 'My notes.txt')]));

    $response = $this->app->container()->get(FileResponder::class)
        ->respond(new ServerRequest('GET', '/'), $stored->path, $stored->name);

    expect((string) $response->getBody())->toBe('hello')
        ->and($response->getHeaderLine('Content-Type'))->toBe('text/plain')
        ->and($response->getHeaderLine('Content-Disposition'))->toContain('filename="My notes.txt"');
});

describe('type', function () {
    it('comes from the bytes, whatever the client says', function () {
        $stored = ($this->store)(($this->request)(['file' => ($this->upload)(base64_decode(UPLOAD_PNG), 'evil.php')]));

        expect($stored->type)->toBe('image/png')
            ->and($stored->path)->toEndWith('.png');
    });

    it('is refused unless the caller allows it', function (string $contents) {
        expect(($this->refusal)(($this->request)(['file' => ($this->upload)($contents)])))->toBe(415);
    })->with([
        'HTML named as an image' => '<html><script>alert(1)</script></html>',
        'SVG' => '<svg xmlns="http://www.w3.org/2000/svg"></svg>',
        'unknown bytes' => "\x00\x01\x02\x03",
        'empty file' => '',
    ]);

    it('leaves the extension off when the type has none', function () {
        $stored = ($this->store)(($this->request)(['file' => ($this->upload)('')]), types: ['application/x-empty']);

        expect($stored->path)->toMatch('#^uploads/[0-9a-f]{32}$#');
    });
});

describe('size', function () {
    it('allows a file of exactly the limit', function () {
        expect(($this->store)(($this->request)(['file' => ($this->upload)(str_repeat('a', 1000))]))->size)->toBe(1000);
    });

    it('refuses a file over the limit', function () {
        expect(($this->refusal)(($this->request)(['file' => ($this->upload)(str_repeat('a', 1001))])))->toBe(413);
    });

    it('refuses a request PHP emptied for being over post_max_size', function () {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));
        if ($limit === 0) {
            $this->markTestSkipped('post_max_size is off');
        }

        expect(($this->refusal)(($this->request)([], ['Content-Length' => (string) ($limit + 1)])))->toBe(413)
            ->and(($this->refusal)(($this->request)([], ['Content-Length' => (string) $limit])))->toBe(400);
    });
});

describe('an upload that did not arrive', function () {
    it('is refused', function (int $error, int $status) {
        expect(($this->refusal)(($this->request)(['file' => ($this->upload)('', error: $error)])))->toBe($status);
    })->with([
        'over upload_max_filesize' => [UPLOAD_ERR_INI_SIZE, 413],
        'over the form limit' => [UPLOAD_ERR_FORM_SIZE, 413],
        'partial' => [UPLOAD_ERR_PARTIAL, 400],
        'no file chosen' => [UPLOAD_ERR_NO_FILE, 400],
    ]);

    it('is refused when the field is missing or holds several files', function () {
        $file = ($this->upload)('hello');

        expect(($this->refusal)(($this->request)([])))->toBe(400)
            ->and(($this->refusal)(($this->request)(['other' => $file])))->toBe(400)
            ->and(($this->refusal)(($this->request)(['file' => [$file, $file]])))->toBe(400);
    });

    it('throws an error naming the field and code when the server is at fault', function (int $error) {
        ($this->store)(($this->request)(['file' => ($this->upload)('', error: $error)]));
    })->with([UPLOAD_ERR_NO_TMP_DIR, UPLOAD_ERR_CANT_WRITE, UPLOAD_ERR_EXTENSION])
        ->throws(RuntimeException::class, 'PHP could not receive upload "file" (upload error ');
});

it('cleans up the original name', function (?string $name, string $expected) {
    $stored = ($this->store)(($this->request)(['file' => ($this->upload)('hello', $name)]));

    expect($stored->name)->toBe($expected)
        ->and(json_encode($stored))->toBeString();
})->with([
    'invalid UTF-8' => ["bad\xff.txt", 'bad?.txt'],
    'too long' => [str_repeat('é', 300), str_repeat('é', 255)],
    'empty' => ['', 'file'],
    'missing' => [null, 'file'],
]);

it('removes what a failed write left, and reports the write', function (bool $deleteFails) {
    $path = null;
    $storage = $this->createMock(FilesystemOperator::class);
    $storage->method('writeStream')->willReturnCallback(function (string $to, $stream) use (&$path): void {
        // Flysystem rewinds the stream itself, but storage an app binds instead might not.
        expect(ftell($stream))->toBe(0);
        $path = $to;
        throw UnableToWriteFile::atLocation($to, 'disk full');
    });
    $storage->expects($this->once())->method('delete')
        ->willReturnCallback(function (string $deleted) use (&$path, $deleteFails): void {
            expect($deleted)->toBe($path);
            if ($deleteFails) {
                throw UnableToDeleteFile::atLocation($deleted);
            }
        });

    $store = new UploadStore($storage, new FinfoMimeTypeDetector());

    expect(fn() => $store->store(($this->request)(['file' => ($this->upload)('hello')]), 'file', 1000, ['text/plain']))
        ->toThrow(UnableToWriteFile::class, 'disk full');
})->with(['delete works' => false, 'delete fails too' => true]);
