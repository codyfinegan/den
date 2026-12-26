<?php

declare(strict_types=1);

namespace Tests;

use Den\Database\CoreMigrations;
use DI\Container;
use LogicException;
use Nyholm\Psr7\ServerRequest;
use PHPUnit\Framework\TestCase as BaseTestCase;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseInterface;
use Random\RandomException;
use RuntimeException;
use Den\App;
use Den\Auth\Migrations;
use Den\Config;
use Den\Database\Database;
use Den\Database\Migrator;
use Den\Http\AfterResponse;
use Den\Kernel;
use Den\Mail\Mailer;
use Den\Security\SubjectKeys;
use Den\Testing\FrozenClock;
use Den\Testing\InMemoryMailer;
use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\Support\ArraySubjectKeys;
use UnexpectedValueException;

abstract class TestCase extends BaseTestCase
{
    public const string API_URL = 'https://api.test';
    public const string ORIGIN = 'https://app.test';

    /** A fixed APP_SECRET for tests: 32 bytes as hex. */
    public const string APP_SECRET = '000102030405060708090a0b0c0d0e0f101112131415161718191a1b1c1d1e1f';

    /** The minimal app Den's tests boot: Den's auth routes and no container overrides. */
    private const string FIXTURE = __DIR__ . '/Fixture';

    private string $dbPath;
    public App $app;
    public FrozenClock $clock;
    public InMemoryMailer $mailer;
    public ArraySubjectKeys $subjectKeys;

    /** @var list<string> Directories from tempDir(), removed in tearDown(). */
    private array $tempDirs = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->clock = new FrozenClock();
        $this->mailer = new InMemoryMailer();
        $this->subjectKeys = new ArraySubjectKeys();

        $path = tempnam(sys_get_temp_dir(), 'den-test-');
        if ($path === false) {
            throw new RuntimeException('Could not create a temporary database file');
        }
        $this->dbPath = $path;

        $this->app = $this->bootApp();

        $migrator = $this->app->container()->get(Migrator::class);
        $migrator->enableWal();
        $migrator->migrate(sources: [
            'den-core' => CoreMigrations::DIR,
            'den-auth' => Migrations::DIR,
        ]);
    }

    protected function tearDown(): void
    {
        foreach (['', '-wal', '-shm'] as $suffix) {
            if (is_file($this->dbPath . $suffix)) {
                unlink($this->dbPath . $suffix);
            }
        }

        foreach ($this->tempDirs as $dir) {
            $entries = new RecursiveIteratorIterator(
                new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                RecursiveIteratorIterator::CHILD_FIRST,
            );
            foreach ($entries as $entry) {
                $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
            }
            rmdir($dir);
        }

        parent::tearDown();
    }

    /**
     * An empty throwaway directory, removed with everything in it after the test.
     *
     * @throws RandomException
     */
    public function tempDir(): string
    {
        $dir = sys_get_temp_dir() . '/den-dir-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $this->tempDirs[] = $dir;

        return $dir;
    }

    /**
     * A throwaway migrations directory holding the given files, removed after the test.
     *
     * @param array<string, string> $files file name => SQL
     * @throws RandomException
     */
    public function migrationDir(array $files): string
    {
        $dir = $this->tempDir();

        foreach ($files as $name => $sql) {
            file_put_contents($dir . '/' . $name, $sql);
        }

        return $dir;
    }

    /**
     * Boot an app against this test's database. Each call gets a fresh container,
     * so a second app can swap services before it handles its first request.
     *
     * @param string $fixture The app's base directory; defaults to the main fixture app.
     */
    public function bootApp(string $fixture = self::FIXTURE): App
    {
        $config = new Config(
            databasePath: $this->dbPath,
            appUrl: self::API_URL,
            originUrl: self::ORIGIN,
            appSecret: self::APP_SECRET,
        );

        $container = [
            ClockInterface::class => $this->clock,
            Mailer::class => $this->mailer,
            SubjectKeys::class => $this->subjectKeys,
        ];

        return new Kernel($fixture, $config, containerDefinitions: $container)->boot();
    }

    /**
     * Insert a user with only the columns Den's auth migrations create.
     */
    public function createUser(string $email, string $password): int
    {
        $database = $this->database();

        $statement = $database->prepare(
            'INSERT INTO users (email, created_at, password_hash)
                VALUES (:email, :created_at, :password_hash)'
        );
        $statement->execute([
            'email' => $email,
            'created_at' => time(),
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);

        return (int) $database->lastInsertId();
    }

    /**
     * @param array<string, mixed>|null $json
     * @param array<string, string> $cookies
     * @param array<string, string> $headers
     */
    public function send(
        string $method,
        string $path,
        ?array $json = null,
        array $cookies = [],
        array $headers = [],
        ?App $app = null,
    ): ResponseInterface {
        $headers += ['Origin' => self::ORIGIN];

        $body = '';
        if ($json !== null) {
            $body = json_encode($json, JSON_THROW_ON_ERROR);
            $headers += ['Content-Type' => 'application/json'];
        }

        $request = new ServerRequest($method, $path, $headers, $body, '1.1', ['REMOTE_ADDR' => '127.0.0.1'])
            ->withCookieParams($cookies);

        return ($app ?? $this->app)->handle($request);
    }

    /**
     * @return array{response: ResponseInterface, cookie: array<string, string>, csrf: string}
     * @throws \JsonException
     */
    public function login(string $email, string $password, ?App $app = null): array
    {
        $response = $this->send('POST', '/auth/login', ['email' => $email, 'password' => $password], app: $app);
        $body = $this->json($response);

        return [
            'response' => $response,
            'cookie' => $this->sessionCookie($response),
            'csrf' => (string) ($body['csrfToken'] ?? ''),
        ];
    }

    /**
     * The session cookie a response sets, ready to pass back as `cookies:`.
     *
     * @return array<string, string>
     */
    public function sessionCookie(ResponseInterface $response): array
    {
        $pair = explode(';', $response->getHeaderLine('Set-Cookie'), 2)[0];
        if (!str_contains($pair, '=')) {
            return [];
        }
        [$name, $value] = explode('=', $pair, 2);

        return [$name => rawurldecode($value)];
    }

    /**
     * @return array<string, mixed>
     */
    public function json(ResponseInterface $response): array
    {
        $decoded = json_decode((string) $response->getBody(), true, flags: JSON_THROW_ON_ERROR);
        if (!is_array($decoded)) {
            throw new UnexpectedValueException('Response body is not a JSON object');
        }

        return $decoded;
    }

    /**
     * Run the after-response queue, as App::run() does once the response is sent.
     * App::handle() (and so send()) never runs it.
     */
    public function runDeferred(?App $app = null): void
    {
        ($app ?? $this->app)->container()->get(AfterResponse::class)->run();
    }

    public function countRows(string $table): int
    {
        return (int) $this->database()->query("SELECT COUNT(*) FROM $table")->fetchColumn();
    }

    /**
     * Replace a container entry. Only works before the app has resolved anything
     * that depends on it, so use it on a fresh app from bootApp().
     */
    public function swap(string $id, object $instance, App $app): void
    {
        $container = $app->container();
        if (!$container instanceof Container) {
            throw new LogicException('swap() needs a PHP-DI container');
        }

        $container->set($id, $instance);
    }

    /**
     * The database the app under test is using.
     */
    public function database(): Database
    {
        return $this->app->container()->get(Database::class);
    }
}
