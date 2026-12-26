<?php

declare(strict_types=1);

use Monolog\Handler\TestHandler;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\ApplicationTester;
use Tests\Support\Tasks\TaskLog;

// tests/Fixture/extended lists the extension in tests/Support/Pages in its config/extensions.php.
// setUp() has already migrated 'den-core' and 'den-auth' into this test's database.

beforeEach(function () {
    $this->extended = $this->bootApp(dirname(__DIR__) . '/Fixture/extended');
    $this->log = new TestHandler();
    $this->extended->container()->get(LoggerInterface::class)->setHandlers([$this->log]);

    $this->run = function (string $command): ApplicationTester {
        $application = $this->extended->container()->get(Application::class);
        $application->setAutoExit(false);
        $tester = new ApplicationTester($application);
        $tester->run(['command' => $command]);

        return $tester;
    };

    // Boots a throwaway app and reads an entry from its container. Each argument is a config file's contents.
    $this->entry = function (string $id, string $extensions, string $container = '[]'): mixed {
        $dir = $this->tempDir();
        mkdir($dir . '/config');
        file_put_contents($dir . '/config/extensions.php', "<?php return {$extensions};");
        file_put_contents($dir . '/config/container.php', "<?php return {$container};");
        file_put_contents($dir . '/config/routes.php', '<?php return static function (): void {};');

        return $this->bootApp($dir)->container()->get($id);
    };
});

describe('console', function () {
    it("lists Den's, the extension's and the app's commands", function () {
        $commands = array_keys($this->extended->container()->get(Application::class)->all());

        expect($commands)->toContain('migrate', 'schedule:run', 'pages:count', 'test:echo');
    });

    it("runs the extension's migrations before the app's", function () {
        $migrate = ($this->run)('migrate');

        expect($migrate->getStatusCode())->toBe(Command::SUCCESS)
            ->and($migrate->getDisplay(true))->toBe("Applied pages/001_pages.sql\nApplied app/001_home_page.sql\n");
    });

    it("builds the extension's command with Den's services", function () {
        ($this->run)('migrate');

        expect(($this->run)('pages:count')->getDisplay(true))->toBe("1 pages\n");
    });

    it("runs the extension's task along with the app's", function () {
        expect(($this->run)('schedule:run')->getStatusCode())->toBe(Command::SUCCESS)
            ->and($this->extended->container()->get(TaskLog::class)->ran)->toBe(['pages:tidy', 'test:hourly'])
            ->and($this->countRows('task_runs'))->toBe(5); // Den's three housekeeping tasks as well.
    });
});

describe('pages', function () {
    it('serves HTML, with the definition the app overrides and the one it leaves', function () {
        $response = $this->send('GET', '/pages/home', app: $this->extended);

        expect($response->getStatusCode())->toBe(200)
            ->and($response->getHeader('Content-Type'))->toBe(['text/html'])
            ->and((string) $response->getBody())->toBe('<p>Home</p><footer>Extension footer</footer>')
            ->and($response->getHeader('X-Title'))->toBe(['App title']);
    });

    it("answers errors with the extension's own page", function (string $path, int $status, int $logged) {
        $response = $this->send('GET', $path, app: $this->extended);

        expect($response->getStatusCode())->toBe($status)
            ->and($response->getHeader('Content-Type'))->toBe(['text/html'])
            ->and((string) $response->getBody())->toBe("<h1>Error {$status}</h1>")
            ->and($this->log->getRecords())->toHaveCount($logged);
    })->with([
        'HTTP exception' => ['/pages/missing', 404, 0],
        'any other exception' => ['/pages/broken', 500, 1],
    ]);

    it("leaves the app's other routes on JSON", function () {
        $status = $this->send('GET', '/status', app: $this->extended);
        $broken = $this->send('GET', '/broken', app: $this->extended);

        expect($status->getHeader('Content-Type'))->toBe(['application/json'])
            ->and($this->json($status))->toBe(['ok' => true])
            ->and($broken->getStatusCode())->toBe(500)
            ->and($broken->getHeader('Content-Type'))->toBe(['application/json']);
    });

    it('answers with JSON when no route matches, even under its prefix', function (string $method, string $path) {
        $response = $this->send($method, $path, app: $this->extended);

        expect($response->getHeader('Content-Type'))->toBe(['application/json']);
    })->with([
        'unknown URL' => ['GET', '/pages'],
        'wrong method' => ['POST', '/pages/home'],
    ]);
});

describe('order', function () {
    it('lets a later extension override an earlier one, and the app override both', function () {
        $extensions = "[['a' => 'first', 'b' => 'first', 'c' => 'first'], ['b' => 'second', 'c' => 'second']]";
        $app = "['c' => 'app']";

        expect(($this->entry)('a', $extensions, $app))->toBe('first')
            ->and(($this->entry)('b', $extensions, $app))->toBe('second')
            ->and(($this->entry)('c', $extensions, $app))->toBe('app');
    });

    it("lets an extension override Den's own definitions", function () {
        expect(($this->entry)('den.tasks', "[['den.tasks' => ['replaced']]]"))->toBe(['replaced']);
    });

    it('accepts an empty list', function () {
        expect(($this->entry)('den.tasks', '[]'))->toHaveCount(3);
    });
});
