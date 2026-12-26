<?php

use Den\Auth\Http\IdentitySessionResponder;
use Den\Auth\Http\SessionResponder;
use Den\Auth\Migrations;
use Den\Auth\PasswordLinkMailer;
use Den\Auth\PlainPasswordLinkMailer;
use Den\Auth\Tasks\PruneRateLimitsTask;
use Den\Auth\Tasks\PurgePasswordTokensTask;
use Den\Auth\Tasks\PurgeSessionsTask;
use Den\Clock\SystemClock;
use Den\Config;
use Den\Console\Factory as ConsoleFactory;
use Den\Database\CoreMigrations;
use Den\Database\Database;
use Den\Database\Factory;
use Den\Database\MigrateCommand;
use Den\Mail\MailConfig;
use Den\Mail\Mailer;
use Den\Mail\SymfonyMailer;
use Den\Scheduler\ScheduleRunCommand;
use Den\Scheduler\TaskList;
use Den\Storage\StorageConfig;
use League\Flysystem\Filesystem;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\Local\LocalFilesystemAdapter;
use League\Flysystem\UnixVisibility\PortableVisibilityConverter;
use League\Flysystem\Visibility;
use Monolog\Formatter\LineFormatter;
use Monolog\Handler\ErrorLogHandler;
use Monolog\Logger;
use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Clock\ClockInterface;
use Psr\Container\ContainerInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Console\Application;
use Symfony\Component\Mailer\Transport;
use Symfony\Component\Mailer\Transport\TransportInterface;

return [
    RequestFactoryInterface::class => \DI\create(Psr17Factory::class),
    ResponseFactoryInterface::class => \DI\get(RequestFactoryInterface::class),
    ServerRequestFactoryInterface::class => \DI\get(RequestFactoryInterface::class),
    StreamFactoryInterface::class => \DI\get(RequestFactoryInterface::class),
    UploadedFileFactoryInterface::class => \DI\get(RequestFactoryInterface::class),
    UriFactoryInterface::class => \DI\get(RequestFactoryInterface::class),

    Database::class => fn(Config $config) => Factory::create(
        $config->databasePath
    ),

    SessionResponder::class => \DI\get(IdentitySessionResponder::class),
    PasswordLinkMailer::class => \DI\get(PlainPasswordLinkMailer::class),

    ClockInterface::class => \DI\get(SystemClock::class),

    LoggerInterface::class => function (): LoggerInterface {
        $logger = new Logger('den');
        $formatter = new LineFormatter()->includeStacktraces();
        $handler = new ErrorLogHandler()->setFormatter($formatter);
        $logger->pushHandler($handler);

        return $logger;
    },

    MailConfig::class => fn() => MailConfig::fromEnv(),
    StorageConfig::class => fn(ContainerInterface $c) => StorageConfig::fromEnv($c->get('den.base_dir')),
    // Apps type-hint FilesystemOperator and can rebind it to move to S3 or another disk
    FilesystemOperator::class => function (StorageConfig $config): FilesystemOperator {
        $converter = new PortableVisibilityConverter(defaultForDirectories: Visibility::PRIVATE);
        $adapter = new LocalFilesystemAdapter($config->storagePath, $converter, lazyRootCreation: true);
        return new Filesystem($adapter, ['visibility' => Visibility::PRIVATE]);
    },
    TransportInterface::class => fn(MailConfig $config) => Transport::fromDsn($config->mailerDsn),
    Mailer::class => \DI\get(SymfonyMailer::class),

    // Command classes for bin/console.php. Apps add theirs with \DI\add([...]).
    'den.commands' => [
        MigrateCommand::class,
        ScheduleRunCommand::class,
    ],

    // Migration sources for `migrate`, source name => directory, run in this order. The app's own
    // <base dir>/migrations always runs last, as "app". Never rename a source: the migrations table
    // records files by source name, so a renamed source runs all its files again.
    'den.migrations' => [
        'den-core' => CoreMigrations::DIR,
        'den-auth' => Migrations::DIR,
    ],

    // Task classes for schedule:run, run in this order. Apps add theirs with \DI\add([...]).
    'den.tasks' => [
        PruneRateLimitsTask::class,
        PurgePasswordTokensTask::class,
        PurgeSessionsTask::class,
    ],
    TaskList::class => \DI\autowire()->constructorParameter('tasks', \DI\get('den.tasks')),

    MigrateCommand::class => \DI\autowire()
        ->constructorParameter('sources', \DI\get('den.migrations'))
        ->constructorParameter('appDir', \DI\string('{den.base_dir}/migrations')),

    Application::class => fn(ContainerInterface $container) => ConsoleFactory::create(
        $container,
        $container->get('den.commands')
    ),
];
