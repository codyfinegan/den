<?php

declare(strict_types=1);

use Den\Auth\Migrations;
use Den\Console\Factory;
use Den\Database\Factory as DatabaseFactory;
use Den\Database\MigrateCommand;
use Den\Database\Migrator;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Symfony\Component\Console\Tester\CommandTester;

// setUp() has already migrated 'den-core' and 'den-auth' into this test's database.

beforeEach(function () {
    // Built directly, so a test chooses the sources and the app's folder.
    $this->command = fn (array $sources, string $appDir): MigrateCommand => new MigrateCommand(
        $this->app->container()->get(Migrator::class),
        $sources,
        $appDir,
    );

    // Runs just the command.
    $this->migrate = function (array $sources, string $appDir): array {
        $tester = new CommandTester(($this->command)($sources, $appDir));
        $code = $tester->execute([], ['capture_stderr_separately' => true]);

        return ['code' => $code, 'out' => $tester->getDisplay(true), 'err' => $tester->getErrorOutput(true)];
    };

    // Runs `migrate` through the console application, which checks the input and reports exceptions.
    // By default that's the one an app gets: den.migrations plus the fixture's (missing) folder.
    $this->console = function (array $input = [], ?MigrateCommand $command = null): array {
        $application = $command === null
            ? $this->app->container()->get(Application::class)
            : Factory::create(new DI\Container([MigrateCommand::class => $command]), [MigrateCommand::class]);
        $application->setAutoExit(false);

        $tester = new ApplicationTester($application);
        $code = $tester->run(['command' => 'migrate', ...$input], ['capture_stderr_separately' => true]);

        return ['code' => $code, 'out' => $tester->getDisplay(true), 'err' => $tester->getErrorOutput(true)];
    };

    // "source/name" for every applied migration, in the order they were applied.
    $this->appliedOrder = fn (): array => $this->database()
        ->query("SELECT source || '/' || name FROM migrations ORDER BY rowid")
        ->fetchAll(PDO::FETCH_COLUMN);

    $this->missingDir = sys_get_temp_dir() . '/den-no-such-migrations-' . bin2hex(random_bytes(4));
});

it('is registered with the console, and has nothing to do on an up-to-date database', function () {
    $before = $this->countRows('migrations');

    $result = ($this->console)();

    expect($result['code'])->toBe(Command::SUCCESS)
        ->and($result['err'])->toBe('')
        ->and($result['out'])->toEndWith("Nothing to migrate.\n")
        ->and($this->countRows('migrations'))->toBe($before);
});

it('looks for the app migrations in <base dir>/migrations, and skips a missing folder', function () {
    $baseDir = $this->app->container()->get('den.base_dir');

    expect(($this->console)()['out'])
        ->toStartWith("No app migrations at {$baseDir}/migrations, skipping.\n")
        ->and(realpath($baseDir))->toBe(realpath(__DIR__ . '/../Fixture'));
});

it('adds the scheduler tables to a database from before 0.4, and keeps its data', function () {
    // Back to where 0.3 left it: den-auth up to 005, and no den-core.
    $this->database()->exec("
        DROP TABLE task_runs;
        DROP TABLE scheduler_lease;
        DELETE FROM migrations WHERE source = 'den-core';
    ");
    $this->createUser('member@example.test', 'correct-horse');
    $before = ($this->appliedOrder)();

    $result = ($this->console)();

    expect($result['code'])->toBe(Command::SUCCESS)
        ->and($result['err'])->toBe('')
        ->and($result['out'])->toEndWith("skipping.\nApplied den-core/001_scheduler.sql\n")
        ->and(end($before))->toBe('den-auth/005_password_tokens.sql')
        ->and(($this->appliedOrder)())->toBe([...$before, 'den-core/001_scheduler.sql'])
        ->and($this->countRows('task_runs'))->toBe(0)
        ->and($this->countRows('scheduler_lease'))->toBe(0)
        ->and($this->countRows('users'))->toBe(1);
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
        ->and($result['out'])->toBe(implode("\n", [
            'Applied den-test/001_one.sql',
            'Applied app/001_first.sql',
            'Applied app/002_second.sql',
        ]) . "\n")
        ->and(array_slice(($this->appliedOrder)(), -3))
        ->toBe(['den-test/001_one.sql', 'app/001_first.sql', 'app/002_second.sql']);
});

it('applies nothing the second time', function () {
    $app = $this->migrationDir(['001_first.sql' => 'CREATE TABLE app_first (id INTEGER) STRICT;']);
    ($this->migrate)(['den-auth' => Migrations::DIR], $app);

    $again = ($this->migrate)(['den-auth' => Migrations::DIR], $app);

    expect($again['code'])->toBe(Command::SUCCESS)
        ->and($again['out'])->toBe("Nothing to migrate.\n");
});

it("runs the app's folder last, even when the list already names an app source", function () {
    $library = $this->migrationDir(['001_lib.sql' => 'CREATE TABLE lib (id INTEGER) STRICT;']);
    $elsewhere = $this->migrationDir(['001_wrong.sql' => 'CREATE TABLE wrong (id INTEGER) STRICT;']);
    $app = $this->migrationDir(['001_app.sql' => 'CREATE TABLE app_table (id INTEGER) STRICT;']);

    // As if a library had added both with \DI\add(): 'app' first, then its own source.
    ($this->migrate)(['app' => $elsewhere, 'lib' => $library], $app);

    expect(array_slice(($this->appliedOrder)(), -2))->toBe(['lib/001_lib.sql', 'app/001_app.sql']);
});

it('refuses arguments and unknown options, and applies nothing', function (array $input, string $error) {
    $app = $this->migrationDir(['001_first.sql' => 'CREATE TABLE app_first (id INTEGER) STRICT;']);
    $before = $this->countRows('migrations');

    $result = ($this->console)($input, ($this->command)([], $app));

    expect($result['code'])->toBe(Command::FAILURE)
        ->and($result['err'])->toContain($error)
        ->and($this->countRows('migrations'))->toBe($before);
})->with([
    'argument' => [['extra' => 'x'], 'The "extra" argument does not exist.'],
    'option' => [['--rollback' => true], 'The "--rollback" option does not exist.'],
]);

it('switches the database to WAL', function () {
    $this->database()->query('PRAGMA journal_mode = DELETE')->fetchColumn();

    ($this->migrate)([], $this->missingDir);

    expect($this->database()->query('PRAGMA journal_mode')->fetchColumn())->toBe('wal');
});

it('fails when the database cannot use WAL', function () {
    // An in-memory database always reports journal_mode=memory.
    $migrator = new Migrator(DatabaseFactory::create(':memory:'), $this->clock);

    $result = ($this->console)(command: new MigrateCommand($migrator, [], $this->missingDir));

    expect($result['code'])->toBe(Command::FAILURE)
        ->and($result['out'])->toBe('')
        ->and($result['err'])->toContain('Failed to enable WAL (journal_mode=memory)');
});

it('keeps the files before a broken one, and names the broken one on stderr', function () {
    $broken = $this->migrationDir([
        '001_good.sql' => 'CREATE TABLE good (id INTEGER) STRICT;',
        '002_broken.sql' => 'CREATE TABLE broken (',
    ]);

    $result = ($this->console)(command: ($this->command)(['lib' => $broken], $this->missingDir));

    expect($result['code'])->toBe(Command::FAILURE)
        ->and($result['err'])->toContain('lib/002_broken.sql')
        ->and($result['err'])->toContain('incomplete input')
        ->and(($this->appliedOrder)())->toContain('lib/001_good.sql')
        ->and(($this->appliedOrder)())->not->toContain('lib/002_broken.sql');
});
