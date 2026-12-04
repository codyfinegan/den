<?php

declare(strict_types=1);

use SweetnLeo\Den\Auth\Migrations;
use SweetnLeo\Den\Console\Command;
use SweetnLeo\Den\Console\Output;
use SweetnLeo\Den\Console\Runner;
use SweetnLeo\Den\Database\MigrateCommand;
use SweetnLeo\Den\Database\Migrator;

// setUp() has already migrated 'den-auth' into this test's database.

beforeEach(function () {
    $this->stdout = fopen('php://memory', 'w+');
    $this->stderr = fopen('php://memory', 'w+');

    $this->result = function (int $code): array {
        $read = function ($stream): string {
            rewind($stream);
            $contents = stream_get_contents($stream);
            ftruncate($stream, 0);
            rewind($stream);

            return $contents;
        };

        return ['code' => $code, 'out' => $read($this->stdout), 'err' => $read($this->stderr)];
    };

    // Through the Runner, wired as an app gets it: den.migrations plus the fixture's (missing) folder.
    $this->console = fn (string ...$args): array => ($this->result)(
        $this->app->container()->get(Runner::class)->run($args, new Output($this->stdout, $this->stderr))
    );

    // Built directly, so a test chooses the sources and the app's folder.
    $this->migrate = function (array $sources, string $appDir, array $args = []): array {
        $command = new MigrateCommand($this->app->container()->get(Migrator::class), $sources, $appDir);

        return ($this->result)($command->run($args, new Output($this->stdout, $this->stderr)));
    };

    // "source/name" for every applied migration, in the order they were applied.
    $this->appliedOrder = fn (): array => $this->database()
        ->query("SELECT source || '/' || name FROM migrations ORDER BY rowid")
        ->fetchAll(PDO::FETCH_COLUMN);

    $this->missingDir = sys_get_temp_dir() . '/den-no-such-migrations-' . bin2hex(random_bytes(4));
});

it('is registered with the runner, and has nothing to do on an up-to-date database', function () {
    $before = $this->countRows('migrations');

    $result = ($this->console)('migrate');

    expect($result['code'])->toBe(Command::SUCCESS)
        ->and($result['err'])->toBe('')
        ->and($result['out'])->toEndWith('Nothing to migrate.' . PHP_EOL)
        ->and($this->countRows('migrations'))->toBe($before);
});

it('looks for the app migrations in <base dir>/migrations, and skips a missing folder', function () {
    $baseDir = $this->app->container()->get('den.base_dir');

    expect(($this->console)('migrate')['out'])
        ->toStartWith("No app migrations at {$baseDir}/migrations, skipping." . PHP_EOL)
        ->and(realpath($baseDir))->toBe(realpath(__DIR__ . '/../Fixture'));
});

it("applies Den's sources, then the app's, and prints each file", function () {
    $den = $this->migrationDir(['001_one.sql' => 'CREATE TABLE den_one (id INTEGER) STRICT;']);
    $app = $this->migrationDir([
        '001_first.sql' => 'CREATE TABLE app_first (id INTEGER) STRICT;',
        '002_second.sql' => 'CREATE TABLE app_second (id INTEGER) STRICT;',
    ]);

    $result = ($this->migrate)(['den-auth' => Migrations::DIR, 'den-test' => $den], $app);

    expect($result['code'])->toBe(Command::SUCCESS)
        ->and($result['err'])->toBe('')
        ->and($result['out'])->toBe(implode(PHP_EOL, [
            'Applied den-test/001_one.sql',
            'Applied app/001_first.sql',
            'Applied app/002_second.sql',
        ]) . PHP_EOL)
        ->and(array_slice(($this->appliedOrder)(), -3))
        ->toBe(['den-test/001_one.sql', 'app/001_first.sql', 'app/002_second.sql']);
});

it('applies nothing the second time', function () {
    $app = $this->migrationDir(['001_first.sql' => 'CREATE TABLE app_first (id INTEGER) STRICT;']);
    ($this->migrate)(['den-auth' => Migrations::DIR], $app);

    $again = ($this->migrate)(['den-auth' => Migrations::DIR], $app);

    expect($again['code'])->toBe(Command::SUCCESS)
        ->and($again['out'])->toBe('Nothing to migrate.' . PHP_EOL);
});

it("runs the app's folder last, even when the list already names an app source", function () {
    $library = $this->migrationDir(['001_lib.sql' => 'CREATE TABLE lib (id INTEGER) STRICT;']);
    $elsewhere = $this->migrationDir(['001_wrong.sql' => 'CREATE TABLE wrong (id INTEGER) STRICT;']);
    $app = $this->migrationDir(['001_app.sql' => 'CREATE TABLE app_table (id INTEGER) STRICT;']);

    // As if a library had added both with \DI\add(): 'app' first, then its own source.
    ($this->migrate)(['app' => $elsewhere, 'lib' => $library], $app);

    expect(array_slice(($this->appliedOrder)(), -2))->toBe(['lib/001_lib.sql', 'app/001_app.sql']);
});

it('refuses arguments, and applies nothing', function () {
    $app = $this->migrationDir(['001_first.sql' => 'CREATE TABLE app_first (id INTEGER) STRICT;']);
    $before = $this->countRows('migrations');

    $result = ($this->migrate)([], $app, ['--rollback']);

    expect($result['code'])->toBe(Command::FAILURE)
        ->and($result['err'])->toBe('migrate takes no arguments' . PHP_EOL)
        ->and($this->countRows('migrations'))->toBe($before);
});

it('switches the database to WAL', function () {
    $this->database()->query('PRAGMA journal_mode = DELETE')->fetchColumn();

    ($this->migrate)([], $this->missingDir);

    expect($this->database()->query('PRAGMA journal_mode')->fetchColumn())->toBe('wal');
});

it('keeps the files before a broken one, and the runner reports the failure', function () {
    // A runner holding just this command, so the failure goes through the runner's reporting.
    $broken = $this->migrationDir([
        '001_good.sql' => 'CREATE TABLE good (id INTEGER) STRICT;',
        '002_broken.sql' => 'CREATE TABLE broken (',
    ]);
    $command = new MigrateCommand($this->app->container()->get(Migrator::class), ['lib' => $broken], $this->missingDir);
    $runner = new Runner(new DI\Container([MigrateCommand::class => $command]), [MigrateCommand::class]);

    $result = ($this->result)($runner->run(['migrate'], new Output($this->stdout, $this->stderr)));

    expect($result['code'])->toBe(Command::FAILURE)
        ->and($result['err'])->toStartWith('migrate failed: PDOException: ')
        ->and(($this->appliedOrder)())->toContain('lib/001_good.sql')
        ->and(($this->appliedOrder)())->not->toContain('lib/002_broken.sql');
});
