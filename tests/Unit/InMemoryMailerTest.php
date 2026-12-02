<?php

declare(strict_types=1);

use SweetnLeo\Den\Mail\Message;
use SweetnLeo\Den\Testing\InMemoryMailer;

beforeEach(function () {
    $this->mailer = new InMemoryMailer();
});

it('starts empty', function () {
    expect($this->mailer->sent())->toBe([]);
});

it('keeps every message in the order sent', function () {
    $first = new Message(['one@example.test'], 'First', 'Body', null);
    $second = new Message(['two@example.test'], 'Second', 'Body', null);

    $this->mailer->send($first);
    $this->mailer->send($second);

    expect($this->mailer->sent())->toBe([$first, $second]);
});

it('finds messages by recipient, ignoring case and display names', function () {
    $toOne = new Message(['One <one@example.test>'], 'To one', 'Body', null);
    $toBoth = new Message(['two@example.test', 'one@example.test'], 'To both', 'Body', null);
    $toTwo = new Message(['two@example.test'], 'To two', 'Body', null);

    foreach ([$toOne, $toBoth, $toTwo] as $message) {
        $this->mailer->send($message);
    }

    expect($this->mailer->sentTo('ONE@example.test'))->toBe([$toOne, $toBoth])
        ->and($this->mailer->sentTo('nobody@example.test'))->toBe([]);
});

it('forgets everything on reset', function () {
    $this->mailer->send(new Message(['one@example.test'], 'Subject', 'Body', null));

    $this->mailer->reset();

    expect($this->mailer->sent())->toBe([]);
});
