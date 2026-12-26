# Den

A small PSR-15 framework for JSON APIs, with a kernel, error handling, logging, CORS, SQLite,
migrations, console commands, scheduled tasks, file storage and cookie-session auth. It serves JSON
and files; [extensions](#extensions) can add more, such as HTML pages.

Den is built on [league/route](https://route.thephpleague.com), [PHP-DI](https://php-di.org),
[nyholm/psr7](https://github.com/Nyholm/psr7) and
[symfony/console](https://symfony.com/doc/current/components/console.html). It's on `0.x`, so expect
the API to move: a breaking change bumps the minor version (see [CONTRIBUTING.md](CONTRIBUTING.md)).

## Requirements

- PHP 8.5 with pdo_sqlite
- SQLite in WAL mode, which Den turns on itself

## Installing

Den isn't on Packagist. Add its GitHub repository as a `vcs` repository and require a tagged
release:

```json
{
  "repositories": [
    { "type": "vcs", "url": "https://github.com/codyfinegan/den" }
  ],
  "require": {
    "sweetnleo/den": "^0.5"
  }
}
```

On `0.x`, `^0.5` accepts `0.5.*` only, so it picks up fixes but never a breaking release. Moving to
the next minor version (`^0.6`) is a deliberate change in the app's `composer.json`; see
[Upgrading](#upgrading) for what each one needs.

Composer downloads the tag's archive, which leaves out Den's tests and tooling (see
`.gitattributes`), so an image build needs nothing beyond `composer install`.

### Working on Den and an app together

To see Den edits in an app straight away, mount a Den checkout over the installed copy instead of
changing the app's `composer.json`. With Docker Compose, in the app's dev-only override file:

```yaml
services:
  php:
    volumes:
      - ./:/app
      - ../den:/app/vendor/sweetnleo/den
```

Den's classes autoload from `vendor/sweetnleo/den/src` either way, so new classes need no
`dump-autoload`. A change to Den's own `composer.json` (a new dependency or autoload rule) still needs
a tagged release and `composer update sweetnleo/den` in the app.

## Project layout

`Kernel` takes the app's base directory and expects:

```
config/routes.php      returns fn (Router $r, ContainerInterface $container): void
config/container.php   returns an array of PHP-DI definitions (may be empty)
config/extensions.php  optional: lists the app's extensions (see Extensions)
public/index.php       new Kernel(<base dir>)->boot()->run()
bin/console.php        runs commands: migrate, schedule:run and the app's own (see Console)
migrations/            the app's own .sql files
var/storage/           stored files, unless STORAGE_PATH is set; keep var/ out of git
```

Den loads its own container definitions first, then any extensions', then the app's
`config/container.php`, so the app can override anything Den or an extension binds.

A routes file that doesn't need the container can leave out the second argument.

A minimal `public/index.php`:

```php
<?php

require __DIR__ . '/../vendor/autoload.php';

try {
    new \Den\Kernel(__DIR__ . '/..')
        ->boot()
        ->run();
} catch (\Throwable $exception) {
    // Boot failed (for example a missing env var): log it and answer like any other 500.
    error_log((string) $exception);
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: application/json');
    }
    echo '{"status_code": 500, "reason_phrase": "Internal Server Error"}';
}
```

## Configuration

| Var             | Required | Meaning                                                  |
| --------------- | -------- | -------------------------------------------------------- |
| `DATABASE_PATH` | yes      | the SQLite file                                          |
| `APP_URL`       | yes      | the API's own URL                                        |
| `ORIGIN_URL`    | yes      | the single frontend origin CORS allows                   |
| `APP_SECRET`    | yes      | at least 32 random bytes as hex (see below)              |
| `COOKIE_NAME`   | no       | `__Host-session` when unset; must start with `__Host-`   |
| `STORAGE_PATH`  | no       | where files are kept; `<base dir>/var/storage` when unset (see [Files](#files)) |

`Config::fromEnv()` reads these and throws, naming every missing variable, if a required one is
unset or empty. `Kernel` builds it at boot, so a misconfigured app fails on start rather than on
its first request. Tests can pass a `Config` to `Kernel` directly instead.

Sending email needs `MAILER_DSN` and `MAIL_FROM` as well; see [Sending mail](#sending-mail).

### The app secret

`APP_SECRET` is the root key Den derives its signing keys from. Generate one per environment and
keep it out of version control:

```sh
openssl rand -hex 32
```

It must be hex and at least 64 characters (32 bytes); anything else stops boot with an error that
doesn't include the value. `Config` never hands the secret out. Code that needs a key asks for one
derived for its purpose, so no two features share a key:

```php
$key = $config->deriveKey('app.webhooks'); // 32 bytes, HMAC-SHA256 of the label under the secret
```

Den's own labels start with `den.`. Changing the secret changes every derived key, so anything
signed with the old one stops verifying. Sessions don't use it, so nobody is logged out.

Apps add their own settings with their own config class (registered in `config/container.php` so it's
checked at boot). Register it as a value, not a factory closure, so it's built when the container is,
and use `Env::requireEnvVars()` for the same missing-variable check:

```php
// config/container.php
return [
    AppConfig::class => \DI\value(AppConfig::fromEnv()),
];
```

## Routes

Den doesn't register routes by itself: the app's `config/routes.php` does. Den's auth routes come
from one call, `AuthRoutes::register()`:

```php
use League\Route\Router;
use Den\Auth\Http\AuthRoutes;

return static function (Router $r): void {
    AuthRoutes::register($r);

    // The app's own routes go here.
};
```

It adds:

- `GET /me` behind `SessionMiddleware`
- `POST /auth/login`
- `POST /auth/logout` behind `SessionMiddleware`
- `POST /auth/password/request` and `POST /auth/password/set` (see
  [Setting and resetting passwords](#setting-and-resetting-passwords))

Change the paths with `AuthRoutes::register($r, prefix: '/account', mePath: '/account/me')`. An
empty prefix puts every route but "me" at the root. Calling it is optional: an app can leave it out
and register any of Den's controllers itself.

Den parses JSON request bodies on every route itself; there's no middleware to add (see
[Other building blocks](#other-building-blocks)).

Put any route that needs a signed-in user behind `SessionMiddleware`. Inside its controller,
`Session::fromRequest($request)` returns the session, and `$session->identity` the user's id and email.

### Routes where signing in is optional

For a route that works for everyone but shows more to signed-in users, use
`OptionalSessionMiddleware` instead:

```php
$r->get('/sessions', SessionListController::class)
    ->lazyMiddleware(OptionalSessionMiddleware::class);
```

- With a valid session cookie, the session is attached and extended just as `SessionMiddleware`
  does. Without one, the request carries on with no session; it's never a `401`.
- In the controller, `Session::tryFromRequest($request)` returns the session or `null`.
  `Session::fromRequest()` still throws, so a route that forgot `SessionMiddleware` fails loudly.
- A cookie that matches no session (expired, or logged out elsewhere) is cleared on the response,
  so the browser stops sending it.
- CSRF still applies whenever a session is found: a signed-in user's `POST` without the right
  `X-CSRF-Token` gets a `403`, not a silent sign-out. A request with no session isn't
  authenticated, so it has nothing to protect and passes.

## Console

Den's commands and the app's run through one script, `bin/console.php`, which the app provides:

```php
<?php
// bin/console.php

declare(strict_types=1);

use Den\Kernel;
use Symfony\Component\Console\Application;

require __DIR__ . '/../vendor/autoload.php';

new Kernel(dirname(__DIR__))->container()->get(Application::class)->run();
```

`php bin/console.php` on its own lists the commands. Den registers two: `migrate` (see
[Migrations](#migrations)) and `schedule:run` (see [Scheduled tasks](#scheduled-tasks)).

Commands need the same environment variables as the web app, because both build the same `Config`.

### Adding a command

Write a [Symfony command](https://symfony.com/doc/current/console.html): extend `Command` and give it
an `#[AsCommand]` name and description. The container builds it, so it can take any service in its
constructor:

```php
#[AsCommand('user:create', 'Create a user who has no password yet')]
final class CreateUserCommand extends Command
{
    public function __construct(
        private readonly Database $database,
        private readonly ClockInterface $clock,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addArgument('email', InputArgument::REQUIRED);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->database
            ->prepare('INSERT INTO users (email, created_at) VALUES (:email, :now)')
            ->execute([
                'email' => $input->getArgument('email'),
                'now' => $this->clock->now()->getTimestamp(),
            ]);

        return self::SUCCESS;
    }
}
```

Then add it to `den.commands`:

```php
// config/container.php
'den.commands' => \DI\add([CreateUserCommand::class]),
```

- **Use `\DI\add()`**, here and for the other `den.*` lists below. A plain array replaces Den's list
  and drops its commands.
- A class that isn't a `Command`, has no `#[AsCommand]`, or repeats another command's name stops the
  console with an error naming it.
- A command is only built when it runs, so listing them doesn't open the database or need mail
  settings.

## Migrations

```sh
php bin/console.php migrate
```

This applies every migration that hasn't run yet and prints each one, or `Nothing to migrate.` It
runs Den's own first (`den-core`, then `den-auth`), because they create the tables the app's build
on, and the app's `migrations/` directory last, as `app`. An app without that directory is fine.

If one fails, the command names the file and exits with `1`. Files before it stay applied.

To add another source, such as a library's migrations, add its name and directory:

```php
// config/container.php
'den.migrations' => \DI\add(['acme-billing' => __DIR__ . '/../vendor/acme/billing/migrations']),
```

- **Never rename a source.** Files are recorded by source name, so a renamed source runs all its
  files again.
- Each source's `*.sql` files run in name order, so number them: `001_users.sql`, `002_…`.
- Each file runs once, in its own `BEGIN IMMEDIATE` transaction, and is recorded in a `migrations`
  table by source and file name. A file that fails is rolled back completely and not recorded.
- Two processes migrating at once (for example two containers starting together) don't both apply
  a file: the check runs inside the write lock.
- Never rename or edit a file once it has run anywhere; add a new one instead.
- `migrate` also switches the database to WAL mode, and fails if SQLite can't.
- To migrate from code, such as a test's setup, call `Migrator::migrate()` with the same map of
  source name to directory. It returns the files it applied.

## Scheduled tasks

One cron line runs `schedule:run` every minute, and Den works out which tasks are due.

### Writing a task

Implement `Den\Scheduler\Task`. This one prunes the `rsvp.ip` bucket from
[Rate limiting](#rate-limiting):

```php
final class PruneRsvpLimitsTask implements Task
{
    public function __construct(private readonly RateLimiter $rateLimiter)
    {
    }

    public static function name(): string
    {
        return 'app:prune-rsvp-limits';
    }

    public static function schedule(): Schedule
    {
        return Schedule::everyMinutes(15);
    }

    public function run(DateTimeImmutable $now): void
    {
        $this->rateLimiter->prune(AppLimits::rsvpIp(), $now->getTimestamp());
    }
}
```

```php
// config/container.php
'den.tasks' => \DI\add([PruneRsvpLimitsTask::class]),
```

There are two schedules:

| Schedule                                       | Due                                                        |
| ---------------------------------------------- | ---------------------------------------------------------- |
| `Schedule::everyMinutes(15)`                   | at least 15 minutes after the last start                   |
| `Schedule::dailyAt('09:00', 'Pacific/Auckland')` | once a day from that local time, including on days the clocks change |

- **A task that has never run is due straight away**, daily ones included, whatever the time.
- **Keep the name stable.** It's the task's key in the database, so a renamed task looks never-run.
  Use lowercase words of letters, digits and dashes, separated by `:`.
- **Throw to report a failure.** Den records the error and carries on with the next task. The failed
  one waits for its next turn, so a daily task that fails tries again the next day.
- **Use `$now` for the time.** It's when the run started, and every task in the run gets the same one.

### Den's own tasks

| Task                        | Runs                | Deletes                                                 |
| --------------------------- | ------------------- | ------------------------------------------------------- |
| `den:prune-rate-limits`     | every 15 minutes    | old hits in Den's `login.*` and `password.*` buckets    |
| `den:purge-password-tokens` | daily at 04:00 UTC  | used and expired password tokens                        |
| `den:purge-sessions`        | every 60 minutes    | expired sessions                                        |

**Nothing else deletes these rows**, so without the cron line they build up forever. They're only
wasted space: Den never accepts an expired session or token, whether or not it's been deleted.

### Running it

In development, run `php bin/console.php schedule:run` by hand. In production, run it every minute
from cron:

```
* * * * * cd /path/to/app && php bin/console.php schedule:run 2>&1 | logger -t den-schedule
```

Or, with the app in Docker Compose, from the host's cron (`-T` because cron has no terminal):

```
* * * * * cd /path/to/app && docker compose exec -T php php bin/console.php schedule:run 2>&1 | logger -t den-schedule
```

- **Run it as the same user as PHP-FPM**, with `crontab -u` or `docker compose exec -u`. A run as root
  can leave `-wal` and `-shm` files beside the database that the web app can't write to.
- **Cron doesn't load the app's environment variables.** Outside Docker, make sure the cron line sets
  them. `docker compose exec` uses the container's.
- **It only prints failures**, one line each, and exits with `1` if any task failed. Each failure is also
  logged in full, with its stack trace. By default that goes to stderr too, so `logger` sends both to
  syslog. The `task_runs` table has each task's last start, finish and error.
- **Overlapping runs are safe.** A run holds a lease, and another that starts meanwhile exits quietly.
- **Keep each task under 5 minutes.** The lease lasts that long and is renewed after each task. During a
  longer one, another cron run can take over and start other due tasks alongside it. The first run
  then stops after its current task and reports it.

## Logging

Den logs through `Psr\Log\LoggerInterface`. Type-hint it to log from the app too:

```php
$this->logger->error('Payment failed', ['exception' => $exception]);
```

Den itself logs unhandled exceptions, failed [after-response work](#after-response-work) and failed
[scheduled tasks](#scheduled-tasks), each with its stack trace. HTTP exceptions such as a `404` aren't logged.

By default it's a [Monolog](https://github.com/Seldaek/monolog) logger that writes to PHP's error log:
stderr on the command line, and wherever PHP's `error_log` setting points under PHP-FPM. To send logs
somewhere else, rebind it:

```php
// config/container.php
LoggerInterface::class => function (): LoggerInterface {
    $handler = new StreamHandler('/var/log/app/app.log', Level::Warning);
    $handler->setFormatter(new LineFormatter()->includeStacktraces());

    return new Logger('app', [$handler]);
},
```

- **Keep `includeStacktraces()`.** Without it, Monolog's line format drops the stack trace.
- **Pass exceptions as `['exception' => $e]`**, the PSR-3 convention, not as part of the message.
- **Never log request bodies, cookies or tokens.** They hold passwords and sessions.
- Keep the `error_log()` call in `public/index.php`. If boot fails, there's no container to get a logger from.

## Auth

### Tables

Den's `den-auth` migrations create these (`den-core` adds `task_runs` and `scheduler_lease` for the
scheduler):

| Table            | Columns                                                                  |
| ---------------- | ------------------------------------------------------------------------ |
| `users`          | `id`, `email` (unique, case-insensitive), `password_hash` (null = no password login), `created_at`, `last_login_at` |
| `sessions`       | `token_hash`, `user_id`, `csrf_token`, `created_at`, `last_seen_at`, `expires_at` |
| `rate_limit_hits` | `bucket`, `key_hash`, `hit_at` (see [Rate limiting](#rate-limiting))    |
| `password_tokens` | `token_hash`, `user_id`, `created_at`, `expires_at`, `used_at` (see [Setting and resetting passwords](#setting-and-resetting-passwords)) |

Apps add their own user columns in their own migrations, for example
`ALTER TABLE users ADD COLUMN name TEXT;`. Den only reads and writes the columns above. It doesn't
create users either: insert them with your own command (see [Adding a command](#adding-a-command)) or
migration, using `password_hash()` if they start with a password.

### Sessions and the cookie

- Login sets a cookie with a `__Host-` name, `HttpOnly`, `Secure`, `SameSite=Lax` and `Path=/`.
  The prefix makes browsers refuse it unless it's host-only and secure, so it can't leak to other
  subdomains.
- Only a SHA-256 hash of the token is stored, so a copy of the database can't be used to sign in.
- A session expires after 30 days without use, and 1 year after login at the most. Each request
  extends it, writing to the database at most once an hour.
- Logging in while already signed in replaces the old session.

### CSRF

Login and `/me` return a `csrfToken`. The client keeps it in memory and sends it as an
`X-CSRF-Token` header on every request that isn't `GET`, `HEAD` or `OPTIONS`; `SessionMiddleware`
answers `403` without it.

### Throttling

Failed logins are counted per email (5) and per IP (20) over a 15-minute window, using the
`login.email` and `login.ip` buckets of the [rate limiter](#rate-limiting). Emails are lowercased and
trimmed first, so changing case doesn't dodge the limit. A request missing a field counts against
the IP only. Once either limit is reached, login answers `429` with `Retry-After: 900`, even for
the right password. A successful login clears the email's count; the IP keeps its count.

### Setting and resetting passwords

One flow covers a forgotten password and an invited member setting their first one (a user whose
`password_hash` is null):

1. The front end posts `{email}` to `/auth/password/request`. The answer is always `202` with
   `{"status": "sent"}`, whether or not the email belongs to anyone.
2. For a member, Den creates a single-use token after the response has gone, then emails a link:
   `ORIGIN_URL/password/set#token=…`.
3. The front end serves a page at `/password/set`, reads the token from `location.hash`, asks for
   a new password, and posts `{token, password}` to `/auth/password/set`.
4. Den sets the password, signs the member out of every other session, and signs them in, answering
   exactly like login (session body and cookie). It also clears their failed-login count, so a
   member who was locked out can sign in straight away.

Details:

- **Mail must be configured** (`MAILER_DSN`, `MAIL_FROM`; see [Sending mail](#sending-mail)).
- **Tokens** last 1 hour (`PasswordTokenRepository::RESET_LIFETIME`) and work once. Only a SHA-256
  hash is stored, and asking again replaces any unused link, so only the newest one works. The
  token is in the URL fragment, which browsers never send to a server, so it stays out of access
  logs and `Referer` headers.
- **Passwords** need at least 10 characters and at most 1,000 bytes. A rejected password is a `422`
  and leaves the link usable. Bcrypt only uses the first 72 bytes.
- **Requests are throttled** per email (3 an hour) and per IP (10 an hour), using the
  `password.email` and `password.ip` buckets, counted for every address whether or not it's a
  member. Over the limit is a `429` with `Retry-After: 3600`.
- **Response time doesn't reveal membership** either, because the token and email are created on
  the [after-response queue](#after-response-work). That only hides the timing under PHP-FPM.

**Change the email** by binding your own `PasswordLinkMailer` (one method:
`send(Identity $identity, string $token, int $lifetime)`), for your own wording or front-end route:

```php
// config/container.php
PasswordLinkMailer::class => \DI\get(App\Mail\WelcomePasswordLinkMailer::class),
```

**Inviting a member** needs no endpoint: create the user without a password, then issue a longer
token and send it yourself, after any transaction has committed:

```php
$token = $tokens->create($userId, PasswordTokenRepository::INVITE_LIFETIME, $now); // 7 days
$passwordLinkMailer->send(new Identity($userId, $email), $token, PasswordTokenRepository::INVITE_LIFETIME);
```

The `den:purge-password-tokens` task deletes used and expired tokens once a day (see
[Scheduled tasks](#scheduled-tasks)).

### Responses

| Request              | Result                                                              |
| -------------------- | ------------------------------------------------------------------- |
| `POST /auth/login`   | `200` with the session body and the cookie; `401` for wrong or missing credentials; `429` when throttled |
| `GET /me`            | `200` with the session body; `401` without a valid session          |
| `POST /auth/logout`  | `204`, clearing the cookie; `401` without a session; `403` without the CSRF token |
| `POST /auth/password/request` | `202` for any valid email; `422` for a missing or malformed one; `429` when throttled |
| `POST /auth/password/set` | `200` with the session body and the cookie, like login; `400` for a missing, used or expired token; `422` for a password that's too short or too long |

Treat any `401` as "signed out" on the client.

## Customising the session body

Login and `/me` both return:

```json
{ "csrfToken": "…", "expiresAt": 1797805743, "user": { "id": 1, "email": "user@example.test" } }
```

To add fields, implement `Den\Auth\Http\SessionResponder` and bind it in the app's
`config/container.php`:

```php
return [
    SessionResponder::class => \DI\get(AppSessionResponder::class),
];
```

- **Keep Den's keys where they are and only add new ones**, normally under `user`, so a frontend
  written against Den's default keeps working.
- Return a DTO with public properties, not a domain object: it's encoded with `json_encode`.
- A responder can throw an HTTP exception (for example `ForbiddenException` for a disabled
  account) to reject a login. The whole login is then rolled back, and any session the request
  arrived with is kept.

## Rate limiting

`RateLimiter` counts hits per key in named buckets, over a sliding window. A bucket is a
`RateLimit` with a name, a window in seconds and a maximum. Define an app's buckets as static
constructors, since a PHP class constant can't hold an object:

```php
final class AppLimits
{
    public static function rsvpIp(): RateLimit
    {
        return new RateLimit(name: 'rsvp.ip', window: 3600, max: 30);
    }
}
```

Get `RateLimiter` from the container (or a constructor) and pass the bucket and the current time on
each call:

| Method                          | Does                                                          |
| ------------------------------- | ------------------------------------------------------------- |
| `tooMany($limit, $key, $now)`   | `true` once the key has `max` hits newer than `now - window`  |
| `hit($limit, $key, $now)`       | records one hit                                               |
| `clear($limit, $key)`           | forgets the key's hits in that bucket                         |
| `prune($limit, $now)`           | deletes that bucket's hits older than its window              |

- Check `tooMany()` before doing the work, and `hit()` when the attempt should count (a failure,
  or every attempt, depending on what you're limiting).
- Keys are stored only as a SHA-256 hash of bucket and key, so no email or IP sits in the table.
  The limiter doesn't normalise keys: lowercase and trim emails yourself, as login does.
- Bucket names are stored as plain text and mustn't contain `::`. Den's own start
  with `login.` and `password.`.
- `den:prune-rate-limits` prunes Den's own buckets only. Prune yours with a task of your own, like the
  one in [Writing a task](#writing-a-task).

## Sending mail

Den sends email through `Den\Mail\Mailer`, bound to `SymfonyMailer`, which uses
[symfony/mailer](https://symfony.com/doc/current/mailer.html) transports. It needs two more env vars:

| Var          | Meaning                                                                    |
| ------------ | -------------------------------------------------------------------------- |
| `MAILER_DSN` | a Symfony Mailer DSN, e.g. `smtp://user:pass@smtp.example.com:587`         |
| `MAIL_FROM`  | the sender for every email: `den@example.com` or `Den <den@example.com>`   |

Den only reads them when something first asks for a mailer, so an app that never sends mail
doesn't need them. An app that does should check them at boot instead, by registering the
config as a value:

```php
// config/container.php
return [
    MailConfig::class => \DI\value(MailConfig::fromEnv()),
];
```

Build a `Message` and pass it to the mailer:

```php
$mailer->send(new Message(
    recipients: ['Ann <ann@example.com>'],
    subject: 'Game night on Friday',
    textBody: "See you at 7.\n",
    htmlBody: null,
    attachments: [new Attachment('game.ics', 'text/calendar', $ics)],
));
```

- Recipients are addresses with or without a display name. A message with none, or with a
  malformed one, throws when it's built.
- The sender always comes from `MAIL_FROM`; a message can't set its own.
- A failed send throws `MailException`, with the transport's exception as its previous one.

**Never send mail inside `Database::transaction()`.** A transaction holds SQLite's only write lock
(`BEGIN IMMEDIATE`), so a slow or timing-out SMTP server inside one blocks every other write in the
app (logins included) until it gives up. Build the message wherever is convenient, but call
`send()` after the transaction has returned. If the send then fails, the data is saved and the
email isn't; decide per feature whether to tell the user, retry or log it.

## Files

Den keeps files through [Flysystem](https://flysystem.thephpleague.com). Type-hint
`League\Flysystem\FilesystemOperator` to read and write them:

```php
$this->filesystem->write('reports/2026.csv', $csv);
```

Files go in `STORAGE_PATH`, or `<base dir>/var/storage` when it's unset. The path must be absolute. The
folder is created on the first write.

- **Keep the folder outside `public/`**, or the web server hands its files to anyone. In Docker, put it on a
  volume the PHP user owns, so files survive a redeploy.
- **Run `schedule:run` and PHP-FPM as the same user.** Files are private (`0600`, in `0700` folders), so another
  user can't read them. If `var/` doesn't exist yet, it's created as `0700` too.
- Paths are relative to the storage folder, and one that climbs out of it (`../`) is refused. Don't put symlinks
  in there: Flysystem follows them when reading, and refuses to list a folder that has one.
- To keep files somewhere else, such as S3, bind `FilesystemOperator` to a `Filesystem` with another adapter. Set
  its `visibility` option to private, as Den's does.

### Accepting uploads

`UploadStore` checks an uploaded file, saves it under a random name and returns a `StoredFile` with its
`path`, `name`, `type` and `size`, for the app to keep in its own table:

```php
final class AddPhotoController
{
    public function __construct(
        private readonly UploadStore $uploads,
        private readonly FilesystemOperator $filesystem,
        private readonly PhotoRepository $photos,
    ) {
    }

    public function __invoke(ServerRequestInterface $request): array
    {
        // Check permission before storing anything. This route is behind SessionMiddleware.
        $userId = Session::fromRequest($request)->identity->id;

        $file = $this->uploads->store(
            $request,
            field: 'photo',
            maxBytes: 5 * 1024 * 1024,
            allowedTypes: ['image/jpeg', 'image/png'],
        );

        try {
            $id = $this->photos->add($userId, $file);
        } catch (\Throwable $exception) {
            $this->filesystem->delete($file->path);
            throw $exception;
        }

        return ['id' => $id, 'name' => $file->name];
    }
}
```

| Problem                                              | Answer         |
| ---------------------------------------------------- | -------------- |
| no file, only part of one, or several in one field   | `400`          |
| over `maxBytes` or PHP's own limits                  | `413`          |
| a type that isn't allowed, or an empty file          | `415`          |
| PHP couldn't receive it, or it couldn't be saved     | a logged `500` |

- **Store the file outside any transaction**, then insert its row, as above. Writing a large file inside
  `Database::transaction()` would block every other write in the app.
- **The type comes from the file's contents**, never from its name or what the client says. CSV files are
  detected as `text/plain`.
- **`name` is the client's own filename.** Show it or download with it, but never use it as a path.
- **Set the server's limits above `maxBytes`**: PHP's `upload_max_filesize` and `post_max_size`, and the web
  server's (`client_max_body_size` in nginx).
- **Turn off `display_errors` and `display_startup_errors` in production.** Otherwise PHP prints a warning when a
  request is over `post_max_size`, and Den can't send the `413`.

### Sending files

`FileResponder` builds the response for a stored file:

```php
final class PhotoController
{
    public function __construct(
        private readonly FileResponder $files,
        private readonly PhotoRepository $photos,
    ) {
    }

    public function __invoke(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $userId = Session::fromRequest($request)->identity->id;
        $photo = $this->photos->findForUser((int) $args['id'], $userId) ?? throw new NotFoundException();

        return $this->files->respond($request, $photo->path, $photo->name, inline: true);
    }
}
```

- **It doesn't check permission.** Do that first, and take the path from the app's own data, never from the URL.
- **Files download by default.** `inline: true` shows one in the browser, but only plain text, PDFs and AVIF, GIF,
  JPEG, PNG or WebP images. Anything else still downloads, because an uploaded HTML or SVG file can run scripts
  on the API's origin.
- Without a filename, the download is named after the stored file.
- A missing file is a `404`. One that exists but can't be read is a logged `500`.
- Browsers may keep a copy but must ask before using it, so the permission check runs every time. An unchanged file
  is then a `304` with no body.
- Files are sent in small pieces, so a large one doesn't need much memory. Range requests (seeking in a video,
  resuming a download) aren't supported.

## Extensions

An extension is a Composer package that adds to Den: services, commands, tasks, migrations or routes. There's no
discovery: an app lists the ones it uses, in order, in `config/extensions.php`:

```php
<?php
// config/extensions.php

return [
    \Acme\Pages\Extension::DEFINITIONS,
];
```

Each entry is the path of a PHP-DI definitions file, or an array of definitions. A later extension overrides an
earlier one, and the app's `config/container.php` overrides them all. The web app and the console both read this file.

If the extension has routes, the app calls its helper, so it stays in control of its URLs:

```php
// config/routes.php
return static function (Router $r, ContainerInterface $container): void {
    \Acme\Pages\Extension::register($r, $container);
};
```

An extension's migrations run after Den's and before the app's.

### Writing an extension

This one adds HTML pages under `/pages`, and a command, a task and a migration:

```php
// src/Extension.php
final class Extension
{
    public const string DEFINITIONS = __DIR__ . '/../config/container.php';

    public static function register(Router $r, ContainerInterface $container): void
    {
        $strategy = $container->get(HtmlStrategy::class);
        $strategy->setContainer($container);

        $r->group('/pages', function (RouteGroup $group): void {
            $group->get('/{name}', PageController::class);
        })->setStrategy($strategy);
    }
}
```

```php
// config/container.php
return [
    'den.commands' => \DI\add([CountPagesCommand::class]),
    'den.tasks' => \DI\add([TidyPagesTask::class]),
    'den.migrations' => \DI\add(['acme-pages' => __DIR__ . '/../migrations']),
];
```

**Always use `\DI\add()` for these three lists.** A plain array replaces Den's, and `migrate` and `schedule:run`
disappear without an error.

### HTML pages

A controller can return any response, and Den leaves its content type alone. One without a `Content-Type` is
labelled `application/json`, so always set it.

Errors are JSON unless the routes have a strategy of their own. This one answers them with HTML:

```php
final class HtmlStrategy extends ApplicationStrategy
{
    public function __construct(private readonly HtmlErrors $errors)
    {
    }

    public function getThrowableHandler(): MiddlewareInterface
    {
        return $this->errors;
    }
}
```

```php
final class HtmlErrors implements MiddlewareInterface
{
    public function __construct(
        private readonly LoggerInterface $logger,
        private readonly ResponseFactoryInterface $responseFactory,
    ) {
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        try {
            return $handler->handle($request);
        } catch (HttpException $exception) { // League\Route\Http\Exception
            $status = $exception->getStatusCode();
        } catch (\Throwable $exception) {
            $this->logger->error('Unhandled exception', ['exception' => $exception]);
            $status = 500;
        }

        $response = $this->responseFactory->createResponse($status)->withHeader('Content-Type', 'text/html');
        $response->getBody()->write("<h1>Error {$status}</h1>");

        return $response;
    }
}
```

- **Log unexpected exceptions yourself**, as above. Den's logging is in the JSON strategy this one replaces.
- **Never show an exception's message.** It can hold queries, paths or other private details.
- **Call `setContainer()`** on the strategy, as `register()` does. Without it, the router can't build controllers or
  middleware that have constructor arguments.
- An unknown URL or a wrong method is still a JSON error, even under `/pages`, because no route matched.

## Signed links

A signed link lets someone act as a subject (usually a member) for one narrow purpose without
signing in: a calendar feed URL, or an RSVP link in an email. The link carries the subject and a
scope, plus a MAC; nothing is stored. It needs `APP_SECRET` (see [The app secret](#the-app-secret)).

**Bind `SubjectKeys`.** The app implements `Den\Security\SubjectKeys`, which returns a
subject's current key (or `null` for an unknown subject). Store a random key per member, e.g.
`bin2hex(random_bytes(16))` in a column. Changing it revokes every link signed for that member, and
only theirs; changing `APP_SECRET` revokes everyone's. Den binds nothing for it:

```php
// config/container.php
return [
    SubjectKeys::class => \DI\get(UserLinkKeys::class),
];
```

**Sign** with `LinkSigner`. The token is URL-safe and about 40 to 60 characters:

```php
$token = $signer->sign((string) $user->id, 'feed');
$url = $appUrl . '/feed/' . $token;

$token = $signer->sign((string) $user->id, 'rsvp:session:' . $session->id);
```

**Protect a route** with `SignedLinkMiddleware`. It reads the token from a `{token}` placeholder,
and each route needs to say which scope it accepts, so register one named entry per scope and use
the name with `lazyMiddleware()`:

```php
// config/container.php
'signed-link.feed' => \DI\autowire(SignedLinkMiddleware::class)
    ->constructorParameter('scope', 'feed'),
'signed-link.rsvp' => \DI\autowire(SignedLinkMiddleware::class)
    ->constructorParameter('scope', 'rsvp:session:')
    ->constructorParameter('prefix', true),

// config/routes.php
$r->get('/feed/{token}', FeedController::class)->lazyMiddleware('signed-link.feed');
$r->post('/rsvp/{token}', RsvpController::class)->lazyMiddleware('signed-link.rsvp');
```

A prefix scope accepts anything that starts with it and has something after it, so
`rsvp:session:` accepts `rsvp:session:12` but not `rsvp:session:` itself.

**Read it** in the controller with `SignedLink::fromRequest($request)`, which has `subjectId` and
`scope`. Take ids from the verified scope, never from another part of the URL:

```php
$link = SignedLink::fromRequest($request);
$sessionId = (int) substr($link->scope, strlen('rsvp:session:'));
```

- Any bad link is a plain `404`: a changed character, the wrong scope, a revoked key or an unknown
  subject all look like a page that doesn't exist.
- Signed-link routes need no session cookie, so CSRF doesn't apply. CORS still runs as usual.
- `SignedLink::tryFromRequest()` returns `null` instead of throwing; `fromRequest()` throws on a
  route without the middleware, and the middleware throws on a route without `{token}`, so wiring
  mistakes fail loudly.

**A signed `GET` must never change anything.** Mail scanners and link previews open every link in
an email before the member does. Let the `GET` show a page (or serve a read-only feed), and make the
change from a `POST` that page sends.

Tokens end up in URLs, so in access logs and browser history. They're revocable and narrow, which
makes that acceptable for "this member's feed" or "this member's RSVP to this session", but don't
use them for anything a full sign-in should guard.

## Time and testing

Den reads the time only through `Psr\Clock\ClockInterface`, bound to `Den\Clock\SystemClock`
(UTC). Anything of the app's that needs "now" should take the clock in its constructor rather than
calling `time()`, so tests can control it. Den stores times as unix seconds.

`Kernel`'s third argument takes extra PHP-DI definitions, added after the app's
`config/container.php`, so a test can replace anything before the container builds it.
`Den\Testing\FrozenClock` is a clock that stays still until moved:

```php
$clock = new FrozenClock(); // 2026-01-01 00:00:00 UTC unless given a time
$app = new Kernel($baseDir, $config, containerDefinitions: [
    ClockInterface::class => $clock,
])->boot();

$clock->advance(new DateInterval('PT1H'));
$clock->jump(new DateTimeImmutable('2027-06-01 09:00:00 UTC'));
```

Override definitions there, not with `$container->set()` after boot: PHP-DI keeps the instances it
has already built, so a late `set()` misses them.

Swap the mailer the same way, so tests never reach a real server. `Den\Testing\InMemoryMailer`
keeps every message instead of sending it:

```php
$mailer = new InMemoryMailer();
$app = new Kernel($baseDir, $config, containerDefinitions: [
    Mailer::class => $mailer,
])->boot();

// ... make a request that sends mail ...
expect($mailer->sentTo('ann@example.com'))->toHaveCount(1);
$mailer->sent();  // every message, oldest first
$mailer->reset();
```

Point file storage at a temporary folder with `StorageConfig`, and read the logs with Monolog's `TestHandler`:

```php
$log = new TestHandler();
$app = new Kernel($baseDir, $config, containerDefinitions: [
    StorageConfig::class => new StorageConfig($temporaryDir),
    LoggerInterface::class => new Logger('test', [$log]),
])->boot();

// ... make a request that fails ...
expect($log->hasErrorRecords())->toBeTrue();
```

### After-response work

`Den\Http\AfterResponse` holds work to do once the response has gone: inject it and call
`defer(fn () => …)`. `App::run()` sends the response, calls `fastcgi_finish_request()` where it
exists (PHP-FPM), then runs the queue. An exception in one item is logged and the rest still run.
It's also an easy way to keep mail out of a transaction.

`App::handle()`, which tests call, never runs the queue, so a test can check the response before
the deferred work happens, then run it itself:

```php
$response = $app->handle($request);
expect($mailer->sent())->toBe([]);

$app->container()->get(AfterResponse::class)->run();
expect($mailer->sent())->toHaveCount(1);
```

## Other building blocks

- **Errors.** League route's HTTP exceptions become JSON responses with their status, such as
  `{"status_code": 404, "reason_phrase": "Not Found"}`. Any other exception is [logged](#logging)
  and becomes a `500` with no details.
- **Responses.** A controller returns an array or object, sent as JSON, or a PSR-7 response, sent as it is. Bodies
  are streamed in small pieces, and `HEAD`, `204` and `304` responses are sent without one.
- **CORS.** One allowed origin (`ORIGIN_URL`), with credentials. Preflights are answered with the
  allowed methods (`GET, POST, PUT, PATCH, DELETE`) and headers (`Content-Type, X-CSRF-Token`). Any
  request other than `GET`, `HEAD` or `OPTIONS` from another origin is refused with `403` before it
  reaches a route. Requests without an `Origin` header, such as server-to-server webhooks, pass
  through.
- **JSON bodies.** `Kernel` puts `JsonParseMiddleware` on the router, so on every route an
  `application/json` body is parsed into `getParsedBody()`; an empty body becomes `[]`. Malformed
  JSON, or JSON that isn't an object or array, gets a `400`. Other content types (forms, uploads,
  raw webhook bodies) pass through untouched. To parse differently, bind
  `JsonParseMiddleware::class` to your own middleware in `config/container.php`.
- **Transactions.** `Database::transaction(fn () => …)` runs the callback inside `BEGIN IMMEDIATE`,
  commits, and returns its result, or rolls back and rethrows. Transactions don't nest.

## Upgrading

### From 0.4 to 0.5

1. Change the constraint to `"sweetnleo/den": "^0.5"` and run `composer update sweetnleo/den -W`. This adds
   Flysystem and Monolog.
2. Add `var/` to the app's `.gitignore` if it will store files (see [Files](#files)).
3. Logs still go to PHP's error log, but in Monolog's format. Check anything that parses them, or
   [rebind the logger](#logging).
4. If you build these by hand rather than through the container: `AfterResponse`, `ErrorSafeJsonStrategy` and
   `ScheduleRunCommand` now need a logger, and `ResponseEmitter::emit()` needs the request method.

There are no new migrations or required environment variables.

### From 0.3 to 0.4

1. Change the constraint to `"sweetnleo/den": "^0.4"` and run `composer update sweetnleo/den -W`.
   Den now needs `symfony/mailer` and `symfony/mime` 8.2.2 or later, for security fixes; `-W` lets
   Composer update them too.
2. The namespace is now `Den\`. Replace `SweetnLeo\Den\` with `Den\` everywhere in the app,
   including `config/` and `public/index.php`. The package is still `sweetnleo/den`. Sessions, signed
   links and recorded migrations aren't affected.
3. Add `bin/console.php` (see [Console](#console)).
4. Replace `bin/migrate.php` with `php bin/console.php migrate`, in deploy scripts too. It records
   the app's migrations under `app`. If your script used another name for them, don't switch yet:
   every file would run again. Keep the old name by setting `MigrateCommand`'s `appSource`:

   ```php
   // config/container.php
   MigrateCommand::class => \DI\autowire()
       ->constructorParameter('sources', \DI\get('den.migrations'))
       ->constructorParameter('appDir', \DI\string('{den.base_dir}/migrations'))
       ->constructorParameter('appSource', 'my-old-name'),
   ```
5. Run it. The new `den-core` source creates the scheduler's two tables. If you keep your own migration
   script, add `'den-core' => CoreMigrations::DIR` to its sources.
6. **Add the cron line** (see [Running it](#running-it)). Login no longer deletes expired sessions and
   old rate limit hits. Without `schedule:run`, those rows are never cleaned up.
7. If you catch `PDOException` from `Migrator::migrate()`, catch `RuntimeException` instead. A failed
   migration now throws one that names the file, with the `PDOException` as its previous exception.

### From 0.2 to 0.3

1. Set `APP_SECRET` in every environment before deploying (`openssl rand -hex 32`); without it the
   app won't boot. Tests that build a `Config` directly need an `appSecret:` argument too.
2. To use signed links, bind `SubjectKeys` (see [Signed links](#signed-links)).
3. Optionally, replace the hand-written `/me`, `/auth/login` and `/auth/logout` routes in
   `config/routes.php` with `AuthRoutes::register($r)` (see [Routes](#routes)), so routes Den adds
   later arrive without editing the file.
4. Den now adds `JsonParseMiddleware` to the router itself. Delete
   `$r->lazyMiddleware(JsonParseMiddleware::class)` from `config/routes.php`; leaving it in is
   harmless, but parses each JSON body twice.
5. Run migrations: `den-auth`'s `005_password_tokens.sql` creates `password_tokens`.
6. To offer password resets and invites, register the two password routes (`AuthRoutes` does),
   configure mail, and add a page at `/password/set` to the front end (see
   [Setting and resetting passwords](#setting-and-resetting-passwords)).

### From 0.1 to 0.2

1. Change the constraint to `"sweetnleo/den": "^0.2"` and run `composer update sweetnleo/den`.
2. Run migrations. `den-auth`'s `004_rate_limit_hits.sql` drops `login_attempts` and creates
   `rate_limit_hits`; any throttle counts in progress are lost, which only matters for 15 minutes.
3. `LoginThrottle` is gone. Replace any use of it with `RateLimiter` and
   `RateLimit::loginEmail()` / `RateLimit::loginIp()`.
4. `LoginController`, `SessionMiddleware` and `Migrator` take new constructor arguments. Nothing
   changes if the container builds them; code that constructs them by hand needs updating.
5. Optionally, swap `time()` in your own code for the injected clock, and use `FrozenClock` in
   tests.

## Development

See [CONTRIBUTING.md](CONTRIBUTING.md) for running the tests and tools in Docker, and for the
commit message convention.

## License

MIT
