<?php

declare(strict_types=1);

namespace Den\Mail;

interface Mailer
{
    public function send(Message $message): void;
}
