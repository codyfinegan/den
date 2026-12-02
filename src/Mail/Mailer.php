<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Mail;

interface Mailer
{
    public function send(Message $message): void;
}
