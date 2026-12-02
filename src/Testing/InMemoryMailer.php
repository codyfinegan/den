<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Testing;

use SweetnLeo\Den\Mail\Mailer;
use SweetnLeo\Den\Mail\Message;
use Symfony\Component\Mime\Address;

/**
 * A mailer for tests: keeps every message instead of sending it.
 */
final class InMemoryMailer implements Mailer
{
    /** @var list<Message> */
    private array $sent = [];

    public function send(Message $message): void
    {
        $this->sent[] = $message;
    }

    /**
     * Every message sent since the last reset, oldest first.
     *
     * @return list<Message>
     */
    public function sent(): array
    {
        return $this->sent;
    }

    /**
     * The messages with this address among their recipients, compared case-insensitively.
     *
     * @return list<Message>
     */
    public function sentTo(string $address): array
    {
        $address = strtolower($address);

        return array_values(array_filter(
            $this->sent,
            static fn (Message $message): bool => array_any(
                $message->recipients,
                static fn (Address $recipient): bool => strtolower($recipient->getAddress()) === $address,
            ),
        ));
    }

    public function reset(): void
    {
        $this->sent = [];
    }
}
