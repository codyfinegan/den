<?php

declare(strict_types=1);

use Den\Auth\Migrations;
use Den\Database\Migrator;

// setUp() has already migrated 'den-auth' into this test's database.

beforeEach(function () {
    $this->migrator = $this->app->container()->get(Migrator::class);
});

it('records every file it applies, by source and bare file name', function () {
    $files = array_map('basename', glob(Migrations::DIR . '/*.sql') ?: []);
    $recorded = $this->database()
        ->query("SELECT name FROM migrations WHERE source = 'den-auth' ORDER BY name")
        ->fetchAll(PDO::FETCH_COLUMN);

    expect($recorded)->toBe($files)->not->toBeEmpty();
});

it('applies nothing when run again', function () {
    $before = $this->countRows('migrations');

    $this->migrator->migrate(['den-auth' => Migrations::DIR]);

    expect($this->countRows('migrations'))->toBe($before);
});

it('returns the files it applied, and none when there was nothing to do', function () {
    $dir = $this->migrationDir([
        '001_one.sql' => 'CREATE TABLE one (id INTEGER) STRICT;',
        '002_two.sql' => 'CREATE TABLE two (id INTEGER) STRICT;',
    ]);

    expect($this->migrator->migrate(['den-auth' => Migrations::DIR, 'app' => $dir]))
        ->toBe(['app/001_one.sql', 'app/002_two.sql'])
        ->and($this->migrator->migrate(['den-auth' => Migrations::DIR, 'app' => $dir]))->toBe([]);
});

it('applies a later source after the earlier ones, and only once', function () {
    $dir = $this->migrationDir(['001_profile.sql' => 'ALTER TABLE users ADD COLUMN nickname TEXT;']);

    $this->migrator->migrate(['den-auth' => Migrations::DIR, 'app' => $dir]);
    $this->migrator->migrate(['den-auth' => Migrations::DIR, 'app' => $dir]);

    $columns = array_column($this->database()->query('PRAGMA table_info(users)')->fetchAll(), 'name');
    $appRows = $this->database()->query("SELECT COUNT(*) FROM migrations WHERE source = 'app'")->fetchColumn();

    expect($columns)->toContain('nickname')
        ->and((int) $appRows)->toBe(1);
});

it('rolls back a file that fails part-way, and records nothing', function () {
    $dir = $this->migrationDir([
        '001_broken.sql' => 'CREATE TABLE half_done (id INTEGER) STRICT; CREATE TABLE broken (',
    ]);

    expect(fn () => $this->migrator->migrate(['broken' => $dir]))
        ->toThrow(RuntimeException::class, 'broken/001_broken.sql');

    $table = $this->database()
        ->query("SELECT COUNT(*) FROM sqlite_master WHERE name = 'half_done'")
        ->fetchColumn();
    $rows = $this->database()->query("SELECT COUNT(*) FROM migrations WHERE source = 'broken'")->fetchColumn();

    expect((int) $table)->toBe(0)
        ->and((int) $rows)->toBe(0)
        ->and($this->database()->inTransaction())->toBeFalse();
});

it('rejects an empty migration file', function () {
    $dir = $this->migrationDir(['001_empty.sql' => "  \n"]);

    expect(fn () => $this->migrator->migrate(['app' => $dir]))
        ->toThrow(InvalidArgumentException::class, 'Migration "app/001_empty.sql" is empty or unreadable');
});

it('rejects a source directory that does not exist', function () {
    expect(fn () => $this->migrator->migrate(['app' => '/nonexistent']))
        ->toThrow(InvalidArgumentException::class, 'Migration source "app" is not a directory: /nonexistent');
});
