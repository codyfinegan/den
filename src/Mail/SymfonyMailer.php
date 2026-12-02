<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Mail;

use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Symfony\Component\Mime\Email;

final readonly class SymfonyMailer implements Mailer
{
    public function __construct(
        private MailConfig $mailConfig,
        private TransportInterface $transport,
    ) {
    }

    public function send(Message $message): void
    {
        $email = new Email()->from($this->mailConfig->mailFrom);
        $email->to(...$message->recipients);
        $email->subject($message->subject);
        $email->text($message->textBody);
        if ($message->htmlBody !== null) {
            $email->html($message->htmlBody);
        }

        foreach ($message->attachments as $attachment) {
            $email->attach($attachment->contents, $attachment->filename, $attachment->contentType);
        }

        try {
            $this->transport->send($email);
        } catch (TransportExceptionInterface $e) {
            throw new MailException('Could not send email', 0, $e);
        }
    }
}
