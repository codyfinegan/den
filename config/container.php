<?php

use Nyholm\Psr7\Factory\Psr17Factory;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ServerRequestFactoryInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Psr\Http\Message\UploadedFileFactoryInterface;
use Psr\Http\Message\UriFactoryInterface;
use SweetnLeo\Den\Auth\Http\IdentitySessionResponder;
use SweetnLeo\Den\Auth\Http\SessionResponder;
use SweetnLeo\Den\Auth\Migrations;
use SweetnLeo\Den\Auth\PasswordLinkMailer;
use SweetnLeo\Den\Auth\PlainPasswordLinkMailer;
use SweetnLeo\Den\Clock\SystemClock;
use SweetnLeo\Den\Config;
use SweetnLeo\Den\Console\Runner;
use SweetnLeo\Den\Database\Database;
use SweetnLeo\Den\Database\Factory;
use SweetnLeo\Den\Database\MigrateCommand;
use SweetnLeo\Den\Mail\MailConfig;
use SweetnLeo\Den\Mail\Mailer;
use SweetnLeo\Den\Mail\SymfonyMailer;
use SweetnLeo\Den\Scheduler\TaskList;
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
    MailConfig::class => fn() => MailConfig::fromEnv(),
    TransportInterface::class => fn(MailConfig $config) => Transport::fromDsn($config->mailerDsn),
    Mailer::class => \DI\get(SymfonyMailer::class),

    // Command classes for bin/console.php. Apps add theirs with \DI\add([...]).
    'den.commands' => [
        MigrateCommand::class,
    ],

    // Migration sources for `migrate`, source name => directory, run in this order. The app's own
    // <base dir>/migrations always runs last, as "app". Never rename a source: the migrations table
    // records files by source name, so a renamed source runs all its files again.
    'den.migrations' => [
        'den-auth' => Migrations::DIR,
    ],

    // Task classes for schedule:run, run in this order. Apps add theirs with \DI\add([...]).
    'den.tasks' => [],
    TaskList::class => \DI\autowire()->constructorParameter('tasks', \DI\get('den.tasks')),

    MigrateCommand::class => \DI\autowire()
        ->constructorParameter('sources', \DI\get('den.migrations'))
        ->constructorParameter('appDir', \DI\string('{den.base_dir}/migrations')),
    Runner::class => \DI\autowire()->constructorParameter('commands', \DI\get('den.commands')),
];
