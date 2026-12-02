<?php

declare(strict_types=1);

use SweetnLeo\Den\Mail\Mailer;
use SweetnLeo\Den\Mail\Message;

it('gives tests the in-memory mailer instead of a real one', function () {
    $mailer = $this->app->container()->get(Mailer::class);

    $mailer->send(new Message(['one@example.test'], 'Subject', 'Body', null));

    expect($mailer)->toBe($this->mailer)
        ->and($this->mailer->sentTo('one@example.test'))->toHaveCount(1);
});
