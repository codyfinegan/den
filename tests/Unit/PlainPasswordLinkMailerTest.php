<?php

declare(strict_types=1);

use SweetnLeo\Den\Auth\Identity;
use SweetnLeo\Den\Auth\PlainPasswordLinkMailer;
use SweetnLeo\Den\Config;
use SweetnLeo\Den\Testing\InMemoryMailer;
use Tests\TestCase;

beforeEach(function () {
    $this->mailer = new InMemoryMailer();
    $this->sendLink = function (int $lifetime, string $origin = 'https://app.test') {
        $config = new Config(
            databasePath: ':memory:',
            appUrl: 'https://api.test',
            originUrl: $origin,
            appSecret: TestCase::APP_SECRET,
        );
        new PlainPasswordLinkMailer($this->mailer, $config)
            ->send(new Identity(7, 'member@example.test'), 'abc123', $lifetime);

        return $this->mailer->sent()[0];
    };
});

it('mails the member a link with the token in the fragment', function () {
    $message = ($this->sendLink)(3600);

    expect($message->recipients[0]->getAddress())->toBe('member@example.test')
        ->and($message->subject)->toBe('Set your password')
        ->and($message->textBody)->toContain("https://app.test/password/set#token=abc123\n")
        ->and($message->htmlBody)->toBeNull();
});

it('does not double the slash when ORIGIN_URL ends with one', function () {
    expect(($this->sendLink)(3600, 'https://app.test/')->textBody)
        ->toContain('https://app.test/password/set#token=abc123');
});

it('says how long the link lasts', function (int $lifetime, string $words) {
    expect(($this->sendLink)($lifetime)->textBody)->toContain("expires in {$words}.");
})->with([
    'an hour' => [3600, '1 hour'],
    'a week' => [604800, '7 days'],
    'minutes' => [1800, '30 minutes'],
    'odd seconds' => [90, '90 seconds'],
]);
