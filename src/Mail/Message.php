<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Mail;

use Symfony\Component\Mime\Address;

final class Message
{
    /** @var non-empty-list<Address> */
    protected(set) array $recipients;

    /**
     * @param list<Address|string> $recipients
     * @param list<Attachment> $attachments
     */
    public function __construct(
        array $recipients,
        protected(set) string $subject,
        protected(set) string $textBody,
        protected(set) ?string $htmlBody,
        protected(set) array $attachments = [],
    ) {
        if (empty($recipients)) {
            throw new \InvalidArgumentException('Recipients array cannot be empty.');
        }
        $this->recipients = Address::createArray($recipients);
    }
}
