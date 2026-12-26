<?php

declare(strict_types=1);

use Den\Storage\StorageConfig;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\PathTraversalDetected;
use League\Flysystem\UnableToCreateDirectory;
use League\Flysystem\Visibility;

beforeEach(function () {
    // The storage folder sits inside a throwaway one, so a test can look for files that escaped it.
    $this->dir = sys_get_temp_dir() . '/den-storage-' . bin2hex(random_bytes(4));
    mkdir($this->dir);
    $this->root = $this->dir . '/var/storage';

    // Den's own binding, pointed at the given folder.
    $this->storageAt = function (string $path): FilesystemOperator {
        $app = $this->bootApp();
        $this->swap(StorageConfig::class, new StorageConfig($path), $app);

        return $app->container()->get(FilesystemOperator::class);
    };
    $this->storage = ($this->storageAt)($this->root);

    // Permissions on disk as octal, e.g. '600'. PHP caches them, so clear that first.
    $this->mode = function (string $path): string {
        clearstatcache();

        return decoct(fileperms($this->root . '/' . $path) & 0777);
    };
});

afterEach(function () {
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($this->dir, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($entries as $entry) {
        $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
    }
    rmdir($this->dir);
});

it('stores files in the configured folder', function () {
    $this->storage->write('docs/note.txt', 'hello');

    expect(file_get_contents($this->root . '/docs/note.txt'))->toBe('hello')
        ->and($this->storage->read('docs/note.txt'))->toBe('hello');
});

it('uses the app base directory unless STORAGE_PATH is set', function () {
    $before = getenv('STORAGE_PATH');
    $path = fn() => $this->bootApp()->container()->get(StorageConfig::class)->storagePath;

    try {
        putenv('STORAGE_PATH');
        expect($path())->toBe($this->app->container()->get('den.base_dir') . '/var/storage');

        putenv('STORAGE_PATH=/data/files');
        expect($path())->toBe('/data/files');
    } finally {
        putenv($before === false ? 'STORAGE_PATH' : 'STORAGE_PATH=' . $before);
    }
});

describe('creating the folder', function () {
    it('leaves the disk alone until the first write', function () {
        expect($this->storage->fileExists('note.txt'))->toBeFalse()
            ->and($this->storage->listContents('')->toArray())->toBe([])
            ->and($this->dir . '/var')->not->toBeDirectory();

        $this->storage->write('note.txt', 'hello');

        expect($this->root)->toBeDirectory();
    });

    it('only fails on a write when the folder cannot be created', function () {
        // A file where a parent folder should be: mkdir() fails there even for root.
        file_put_contents($this->dir . '/blocked', '');
        $storage = ($this->storageAt)($this->dir . '/blocked/storage');

        expect(fn() => $storage->write('note.txt', 'hello'))->toThrow(UnableToCreateDirectory::class);
    });
});

describe('permissions', function () {
    it('keeps files and folders private', function () {
        $this->storage->write('docs/note.txt', 'hello');

        expect(($this->mode)(''))->toBe('700')
            ->and(($this->mode)('docs'))->toBe('700')
            ->and(($this->mode)('docs/note.txt'))->toBe('600');
    });

    it('keeps streamed, copied and moved files private', function () {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, 'hello');
        rewind($stream);

        $this->storage->writeStream('streamed/note.txt', $stream);
        $this->storage->copy('streamed/note.txt', 'copied/note.txt');
        $this->storage->write('note.txt', 'hello');
        $this->storage->move('note.txt', 'moved/note.txt');

        foreach (['streamed', 'copied', 'moved'] as $folder) {
            expect(($this->mode)($folder))->toBe('700')
                ->and(($this->mode)($folder . '/note.txt'))->toBe('600')
                ->and($this->storage->read($folder . '/note.txt'))->toBe('hello');
        }
    });

    it('makes a file public only when asked', function () {
        $this->storage->write('open/note.txt', 'hello', ['visibility' => Visibility::PUBLIC]);

        expect(($this->mode)('open/note.txt'))->toBe('644')
            ->and(($this->mode)('open'))->toBe('700');
    });
});

it('refuses paths that leave the folder', function (string $path) {
    file_put_contents($this->dir . '/secret.txt', 'secret');

    expect(fn() => $this->storage->read($path))->toThrow(PathTraversalDetected::class)
        ->and(fn() => $this->storage->write($path, 'overwritten'))->toThrow(PathTraversalDetected::class)
        ->and(file_get_contents($this->dir . '/secret.txt'))->toBe('secret');
})->with([
    'parent' => '../../secret.txt',
    'through a subfolder' => 'docs/../../../secret.txt',
    'leading slash' => '/../../secret.txt',
    'backslashes' => '..\\..\\secret.txt',
]);

it('treats an absolute path as inside the folder', function () {
    file_put_contents($this->dir . '/secret.txt', 'secret');

    expect($this->storage->fileExists($this->dir . '/secret.txt'))->toBeFalse();
});
