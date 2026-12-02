<?php

declare(strict_types=1);

use SweetnLeo\Den\Mail\MailConfig;
use Symfony\Component\Mime\Exception\RfcComplianceException;

it('reads the DSN and sender from env', function () {
    $config = MailConfig::fromEnv([
        'MAILER_DSN' => 'smtp://mailpit:1025',
        'MAIL_FROM' => 'den@example.test',
    ]);

    expect($config->mailerDsn)->toBe('smtp://mailpit:1025')
        ->and($config->mailFrom)->toBe('den@example.test');
});

it('keeps a display name in the sender', function () {
    $config = MailConfig::fromEnv([
        'MAILER_DSN' => 'smtp://mailpit:1025',
        'MAIL_FROM' => 'Den <den@example.test>',
    ]);

    expect($config->mailFrom)->toBe('"Den" <den@example.test>');
});

it('names every missing variable', function () {
    MailConfig::fromEnv([]);
})->throws(RuntimeException::class, 'Missing required env vars: MAILER_DSN, MAIL_FROM');

it('treats an empty variable as missing', function () {
    MailConfig::fromEnv(['MAILER_DSN' => 'smtp://mailpit:1025', 'MAIL_FROM' => '']);
})->throws(RuntimeException::class, 'Missing required env vars: MAIL_FROM');

it('refuses a malformed sender', function () {
    MailConfig::fromEnv(['MAILER_DSN' => 'smtp://mailpit:1025', 'MAIL_FROM' => 'not an address']);
})->throws(RfcComplianceException::class);

it('keeps the DSN out of stack traces', function () {
    try {
        new MailConfig(mailerDsn: 'smtp://user:secret@mail.example.test:587', mailFrom: 'not an address');
        $this->fail('Expected the sender to be refused');
    } catch (RfcComplianceException $e) {
        expect($e->getTraceAsString())->not->toContain('secret');
    }
});
