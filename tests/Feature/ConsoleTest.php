<?php

declare(strict_types=1);

use Den\Console\Factory;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Tests\Support\Commands\EchoCommand;

// The fixture app adds four commands to Den's den.commands (which has migrate): test:echo, exit,
// test:explode and test:unbuildable (whose constructor throws). See tests/Support/Commands/.

beforeEach(function () {
    // Runs the application the container gives bin/console.php, and returns the exit code and both streams.
    $this->console = function (array $input = []): array {
        $application = $this->app->container()->get(Application::class);
        $application->setAutoExit(false);

        $tester = new ApplicationTester($application);
        $code = $tester->run($input, ['capture_stderr_separately' => true]);

        return ['code' => $code, 'out' => $tester->getDisplay(true), 'err' => $tester->getErrorOutput(true)];
    };

    $this->create = fn (array $commands): Application => Factory::create($this->app->container(), $commands);
});

describe('running a command', function () {
    it('runs the named command with its arguments and options', function () {
        $result = ($this->console)(['command' => 'test:echo', 'args' => ['one', 'two'], '--error' => 'oops']);

        expect($result)->toBe(['code' => Command::SUCCESS, 'out' => "one\ntwo\n", 'err' => "oops\n"]);
    });

    it('passes the exit code through', function (int $code) {
        expect(($this->console)(['command' => 'exit', 'code' => (string) $code])['code'])->toBe($code);
    })->with([0, 1, 3, 255]);

    it('reports a command that throws on stderr and fails', function () {
        $result = ($this->console)(['command' => 'test:explode']);

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['out'])->toBe("about to fail\n")
            ->and($result['err'])->toContain('ExplodingCommand.php')
            ->and($result['err'])->toContain('boom');
    });

    it('reports a command that cannot be built the same way', function () {
        $result = ($this->console)(['command' => 'test:unbuildable']);

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['out'])->toBe('')
            ->and($result['err'])->toContain('UnbuildableCommand was built');
    });

    it('says which name it did not know, and fails', function () {
        $result = ($this->console)(['command' => 'test:nope']);

        expect($result['code'])->toBe(Command::FAILURE)
            ->and($result['out'])->toBe('')
            ->and($result['err'])->toContain('Command "test:nope" is not defined.');
    });
});

describe('listing commands', function () {
    // test:unbuildable throws when built, so listing it proves that listing builds nothing.
    it('lists every command with its description, without building any', function (array $input) {
        $result = ($this->console)($input);

        expect($result['code'])->toBe(Command::SUCCESS)
            ->and($result['err'])->toBe('')
            ->and($result['out'])->toMatch('/^ +exit +Exits with the given code$/m')
            ->and($result['out'])->toMatch("/^ +migrate +Apply Den's and the app's database migrations$/m")
            ->and($result['out'])->toMatch('/^ +test:echo +Writes its arguments back$/m')
            ->and($result['out'])->toMatch('/^ +test:explode +Throws$/m')
            ->and($result['out'])->toMatch('/^ +test:unbuildable +Can never be built$/m');
    })->with([
        'list' => [['command' => 'list']],
        'no command' => [[]],
    ]);
});

describe('registering commands', function () {
    it('refuses a class that is not a command', function () {
        ($this->create)([stdClass::class]);
    })->throws(LogicException::class, 'stdClass');

    it('refuses a command without #[AsCommand]', function () {
        $command = new class extends Command {
        };

        ($this->create)([$command::class]);
    })->throws(LogicException::class, 'is missing #[AsCommand]');

    it('refuses two commands with the same name', function () {
        $twin = new #[AsCommand(name: 'test:echo')] class extends Command {
        };

        ($this->create)([EchoCommand::class, $twin::class]);
    })->throws(LogicException::class, '`test:echo` already exists');

    it('accepts a command without a description', function () {
        $command = new #[AsCommand(name: 'test:plain')] class extends Command {
        };

        expect(($this->create)([$command::class])->get('test:plain')->getDescription())->toBe('');
    });
});
