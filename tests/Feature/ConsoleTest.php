<?php

declare(strict_types=1);

use SweetnLeo\Den\Console\Command;
use SweetnLeo\Den\Console\Output;
use SweetnLeo\Den\Console\Runner;
use Tests\Support\Commands\EchoCommand;

// The fixture app adds four commands to Den's den.commands (which has migrate): test:echo, exit,
// test:explode and test:unbuildable (whose constructor throws). See tests/Support/Commands/.

beforeEach(function () {
    $this->stdout = fopen('php://memory', 'w+');
    $this->stderr = fopen('php://memory', 'w+');

    // Runs the console the way bin/console.php does, and returns the exit code and both streams.
    $this->console = function (string ...$args): array {
        $runner = $this->app->container()->get(Runner::class);
        $code = $runner->run($args, new Output($this->stdout, $this->stderr));

        $read = function ($stream): string {
            rewind($stream);

            return stream_get_contents($stream);
        };

        return ['code' => $code, 'out' => $read($this->stdout), 'err' => $read($this->stderr)];
    };

    $this->runner = fn (array $commands) => new Runner($this->app->container(), $commands);
});

describe('running a command', function () {
    it('runs the named command with the arguments after its name', function () {
        $result = ($this->console)('test:echo', 'one', 'two', '--error=oops');

        expect($result['code'])->toBe(Command::SUCCESS)
            ->and($result['out'])->toBe('one' . PHP_EOL . 'two' . PHP_EOL)
            ->and($result['err'])->toBe('oops' . PHP_EOL);
    });

    it('passes the exit code through', function (string $code) {
        expect(($this->console)('exit', $code)['code'])->toBe((int) $code);
    })->with(['0', '1', '3', '255']);

    it('turns an exit code the shell would misread into a failure', function (string $code) {
        $result = ($this->console)('exit', $code);

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['err'])->toContain("exit returned exit code {$code}, which is out of range");
    })->with(['256', '-1']);

    it('reports a command that throws on one line of stderr and fails', function () {
        $result = ($this->console)('test:explode');

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['out'])->toBe('about to fail' . PHP_EOL)
            ->and($result['err'])->toStartWith('test:explode failed: RuntimeException: boom (')
            ->and($result['err'])->toContain('ExplodingCommand.php:')
            ->and(substr_count($result['err'], PHP_EOL))->toBe(1);
    });

    it('reports a command that cannot be built the same way', function () {
        $result = ($this->console)('test:unbuildable');

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['err'])->toContain('UnbuildableCommand was built');
    });

    it('only builds the command it runs', function () {
        // test:unbuildable throws when built, so any of these would fail if every command were built.
        expect(($this->console)('test:echo')['code'])->toBe(Command::SUCCESS)
            ->and(($this->console)()['err'])->toBe('');
    });
});

describe('listing commands', function () {
    it('lists the commands, sorted with descriptions, and fails when given no name', function () {
        $result = ($this->console)();

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['err'])->toBe('')
            ->and($result['out'])->toBe(implode(PHP_EOL, [
                'Usage: bin/console.php <command> [arguments]',
                '',
                'Commands:',
                '  exit              Exits with the given code',
                "  migrate           Apply Den's and the app's database migrations",
                '  test:echo         Writes its arguments back',
                '  test:explode      Throws',
                '  test:unbuildable  Can never be built',
            ]) . PHP_EOL);
    });

    it('says which name it did not know, then lists the commands', function () {
        $result = ($this->console)('test:nope', 'arg');

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['err'])->toStartWith('Unknown command "test:nope"' . PHP_EOL)
            ->and($result['out'])->toContain('  test:echo         Writes its arguments back');
    });

    it('says so when no commands are registered', function () {
        $runner = ($this->runner)([]);
        $code = $runner->run([], new Output($this->stdout, $this->stderr));
        rewind($this->stdout);

        expect($code)->toBe(Command::FAILURE)
            ->and(stream_get_contents($this->stdout))->toContain('No commands are registered.');
    });
});

describe('registering commands', function () {
    it('refuses a class that is not a command', function () {
        ($this->runner)([stdClass::class]);
    })->throws(LogicException::class, 'stdClass does not implement SweetnLeo\Den\Console\Command');

    it('refuses two commands with the same name', function () {
        $twin = new class implements Command {
            public static function name(): string
            {
                return 'test:echo';
            }

            public static function description(): string
            {
                return 'Clashes with EchoCommand';
            }

            public function run(array $args, Output $output): int
            {
                return self::SUCCESS;
            }
        };

        ($this->runner)([EchoCommand::class, $twin::class]);
    })->throws(LogicException::class, 'are both named "test:echo"');

    it('refuses a name that breaks the naming rule', function (string $name) {
        $command = new class implements Command {
            public static string $name = '';

            public static function name(): string
            {
                return self::$name;
            }

            public static function description(): string
            {
                return 'Badly named';
            }

            public function run(array $args, Output $output): int
            {
                return self::SUCCESS;
            }
        };
        $command::$name = $name;

        ($this->runner)([$command::class]);
    })->with([
        'empty' => [''],
        'upper case' => ['Schedule:run'],
        'space' => ['schedule run'],
        'empty part' => ['schedule::run'],
        'trailing colon' => ['schedule:'],
        'leading digit' => ['1schedule'],
    ])->throws(LogicException::class, 'has an invalid command name');

    it('accepts lowercase words, digits and dashes separated by colons', function () {
        $command = new class implements Command {
            public static function name(): string
            {
                return 'den:prune-sessions2';
            }

            public static function description(): string
            {
                return 'Well named';
            }

            public function run(array $args, Output $output): int
            {
                return 7;
            }
        };

        $code = ($this->runner)([$command::class])
            ->run(['den:prune-sessions2'], new Output($this->stdout, $this->stderr));

        expect($code)->toBe(7);
    });
});
