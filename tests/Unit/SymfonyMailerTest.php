<?php

declare(strict_types=1);

use SweetnLeo\Den\Mail\Attachment;
use SweetnLeo\Den\Mail\MailConfig;
use SweetnLeo\Den\Mail\MailException;
use SweetnLeo\Den\Mail\Message;
use SweetnLeo\Den\Mail\SymfonyMailer;
use Symfony\Component\Mailer\Envelope;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\Email;
use Symfony\Component\Mime\Exception\RfcComplianceException;
use Symfony\Component\Mime\RawMessage;

beforeEach(function () {
    $this->config = new MailConfig(
        mailerDsn: 'smtp://user:secret@mail.example.test:587',
        mailFrom: 'Den <den@example.test>',
    );

    // A transport that keeps what it's given instead of sending it,
    // or throws if it was made with an exception.
    $this->makeTransport = static fn (?Throwable $failWith = null): TransportInterface => new class (
        $failWith
    ) implements TransportInterface {
        /** @var list<RawMessage> */
        public array $sent = [];

        public function __construct(private ?Throwable $failWith)
        {
        }

        public function send(RawMessage $message, ?Envelope $envelope = null): ?SentMessage
        {
            if ($this->failWith !== null) {
                throw $this->failWith;
            }
            $this->sent[] = $message;

            return null;
        }

        public function __toString(): string
        {
            return 'recording://';
        }
    };

    // [address, name] pairs, so tests don't depend on how Symfony quotes names.
    $this->addresses = static fn (array $addresses): array => array_map(
        static fn (Address $address): array => [$address->getAddress(), $address->getName()],
        $addresses,
    );

    $this->transport = ($this->makeTransport)();
    $this->mailer = new SymfonyMailer($this->config, $this->transport);
});

it('sends one email built from the message', function () {
    $this->mailer->send(new Message(
        recipients: ['one@example.test', 'Two <two@example.test>'],
        subject: 'Game night',
        textBody: 'See you there.',
        htmlBody: null,
    ));

    expect($this->transport->sent)->toHaveCount(1);
    $email = $this->transport->sent[0];

    expect($email)->toBeInstanceOf(Email::class)
        ->and(($this->addresses)($email->getTo()))->toBe([
            ['one@example.test', ''],
            ['two@example.test', 'Two'],
        ])
        ->and($email->getSubject())->toBe('Game night')
        ->and($email->getTextBody())->toBe('See you there.')
        ->and($email->getHtmlBody())->toBeNull()
        ->and($email->getAttachments())->toBe([]);
});

it('uses the configured sender, never the DSN', function () {
    $this->mailer->send(new Message(['one@example.test'], 'Subject', 'Body', null));

    expect(($this->addresses)($this->transport->sent[0]->getFrom()))
        ->toBe([['den@example.test', 'Den']]);
});

it('adds the HTML body only when the message has one', function () {
    $this->mailer->send(new Message(['one@example.test'], 'Subject', 'Plain', '<p>Rich</p>'));

    $email = $this->transport->sent[0];

    expect($email->getTextBody())->toBe('Plain')
        ->and($email->getHtmlBody())->toBe('<p>Rich</p>');
});

it('attaches each attachment with its name, type and contents', function () {
    $this->mailer->send(new Message(
        recipients: ['one@example.test'],
        subject: 'Invite',
        textBody: 'Attached.',
        htmlBody: null,
        attachments: [
            new Attachment('invite.ics', 'text/calendar', "BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n"),
            new Attachment('notes.txt', 'text/plain', 'Bring snacks.'),
        ],
    ));

    $parts = $this->transport->sent[0]->getAttachments();

    expect($parts)->toHaveCount(2)
        ->and($parts[0]->getFilename())->toBe('invite.ics')
        ->and($parts[0]->getContentType())->toBe('text/calendar')
        ->and($parts[0]->getBody())->toBe("BEGIN:VCALENDAR\r\nEND:VCALENDAR\r\n")
        ->and($parts[1]->getFilename())->toBe('notes.txt')
        ->and($parts[1]->getContentType())->toBe('text/plain')
        ->and($parts[1]->getBody())->toBe('Bring snacks.');
});

it('wraps a transport failure in a MailException', function () {
    $cause = new TransportException('Connection refused');
    $mailer = new SymfonyMailer($this->config, ($this->makeTransport)($cause));

    try {
        $mailer->send(new Message(['one@example.test'], 'Subject', 'Body', null));
        $this->fail('Expected a MailException');
    } catch (MailException $e) {
        expect($e->getPrevious())->toBe($cause)
            ->and($e->getMessage())->not->toContain('secret');
    }
});

it('refuses a message with no recipients', function () {
    new Message([], 'Subject', 'Body', null);
})->throws(InvalidArgumentException::class);

it('refuses a malformed recipient address', function () {
    new Message(['not an address'], 'Subject', 'Body', null);
})->throws(RfcComplianceException::class);
