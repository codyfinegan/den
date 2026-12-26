<?php

declare(strict_types=1);

use Den\Storage\StorageConfig;

it('reads the storage path from env', function () {
    expect(StorageConfig::fromEnv('/srv/app', ['STORAGE_PATH' => '/data/files'])->storagePath)
        ->toBe('/data/files');
});

it('defaults to var/storage in the base directory', function (array $env) {
    expect(StorageConfig::fromEnv('/srv/app', $env)->storagePath)->toBe('/srv/app/var/storage');
})->with([
    'unset' => [[]],
    'empty' => [['STORAGE_PATH' => '']],
]);

it('refuses a path that is not absolute', function (string $path) {
    expect(fn() => new StorageConfig($path))->toThrow(
        InvalidArgumentException::class,
        'storage path must be an absolute path, got "' . $path . '".',
    );
})->with(['files', './files', '../files', '']);

it('refuses a relative path from env', function () {
    StorageConfig::fromEnv('/srv/app', ['STORAGE_PATH' => 'files']);
})->throws(InvalidArgumentException::class, 'got "files"');
