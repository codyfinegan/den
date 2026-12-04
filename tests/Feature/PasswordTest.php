<?php

declare(strict_types=1);

use SweetnLeo\Den\Auth\PasswordTokenRepository;

beforeEach(function () {
    $this->email = 'member@example.test';
    $this->userId = $this->createUser($this->email, 'old-password-1');

    // POST /auth/password/request, then run the after-response queue as App::run() would.
    $this->requestLink = function (string $email, bool $runQueue = true) {
        $response = $this->send('POST', '/auth/password/request', ['email' => $email]);
        if ($runQueue) {
            $this->runDeferred();
        }

        return $response;
    };

    // The token in the newest email to this address.
    $this->tokenFromMail = function (string $email): string {
        $messages = $this->mailer->sentTo($email);
        expect($messages)->not->toBeEmpty();
        preg_match('/#token=([0-9a-f]{64})/', end($messages)->textBody, $match);

        return $match[1] ?? throw new UnexpectedValueException('No token in the email');
    };

    $this->setPassword = fn (array $json, array $cookies = []) =>
        $this->send('POST', '/auth/password/set', $json, cookies: $cookies);

    $this->advance = fn (int $seconds) => $this->clock->advance(new DateInterval("PT{$seconds}S"));
});

describe('requesting a link', function () {
    it('answers 202 for a member, and only sends the email once the queue runs', function () {
        $response = $this->send('POST', '/auth/password/request', ['email' => $this->email]);

        expect($response->getStatusCode())->toBe(202)
            ->and($this->json($response))->toBe(['status' => 'sent'])
            ->and($response->getHeaderLine('Cache-Control'))->toBe('no-store')
            ->and($this->mailer->sent())->toBe([])
            ->and($this->countRows('password_tokens'))->toBe(0);

        $this->runDeferred();

        $messages = $this->mailer->sentTo($this->email);
        expect($messages)->toHaveCount(1)
            ->and($messages[0]->subject)->toBe('Set your password')
            ->and($messages[0]->textBody)->toContain('https://app.test/password/set#token=')
            ->and($messages[0]->textBody)->toContain('expires in 1 hour')
            ->and($this->countRows('password_tokens'))->toBe(1);
    });

    it('answers an unknown email exactly the same, and sends nothing', function () {
        $known = ($this->requestLink)($this->email, runQueue: false);
        $unknown = ($this->requestLink)('nobody@example.test');

        expect($unknown->getStatusCode())->toBe($known->getStatusCode())
            ->and((string) $unknown->getBody())->toBe((string) $known->getBody())
            ->and($unknown->getHeaders())->toBe($known->getHeaders())
            ->and($this->mailer->sentTo('nobody@example.test'))->toBe([]);
    });

    it('finds the member whatever the case or surrounding spaces', function () {
        ($this->requestLink)('  MEMBER@Example.TEST ');

        expect($this->mailer->sentTo($this->email))->toHaveCount(1);
    });

    it('sends a link to an invited member who has no password yet', function () {
        $this->database()->prepare('INSERT INTO users (email, created_at) VALUES (?, ?)')
            ->execute(['invited@example.test', time()]);

        ($this->requestLink)('invited@example.test');

        expect($this->mailer->sentTo('invited@example.test'))->toHaveCount(1);
    });

    it('refuses a missing or malformed email with a 422', function (array $json) {
        $response = $this->send('POST', '/auth/password/request', $json);

        expect($response->getStatusCode())->toBe(422);
    })->with([
        'missing' => [[]],
        'not a string' => [['email' => ['member@example.test']]],
        'not an email' => [['email' => 'member']],
    ]);

    it('throttles the fourth request for one email within an hour, member or not', function (string $email) {
        foreach (range(1, 3) as $attempt) {
            expect(($this->requestLink)($email)->getStatusCode())->toBe(202);
        }

        $throttled = ($this->requestLink)($email);
        expect($throttled->getStatusCode())->toBe(429)
            ->and($throttled->getHeaderLine('Retry-After'))->toBe('3600');

        ($this->advance)(3600);
        expect(($this->requestLink)($email)->getStatusCode())->toBe(202);
    })->with(['member' => 'member@example.test', 'unknown' => 'nobody@example.test']);

    it('throttles one address asking for many emails', function () {
        foreach (range(1, 10) as $i) {
            expect(($this->requestLink)("person{$i}@example.test")->getStatusCode())->toBe(202);
        }

        expect(($this->requestLink)('person11@example.test')->getStatusCode())->toBe(429);
    });

    it('only lets the newest link work', function () {
        ($this->requestLink)($this->email);
        $first = ($this->tokenFromMail)($this->email);
        ($this->requestLink)($this->email);
        $second = ($this->tokenFromMail)($this->email);

        expect(($this->setPassword)(['token' => $first, 'password' => 'new-password-1'])->getStatusCode())
            ->toBe(400)
            ->and(($this->setPassword)(['token' => $second, 'password' => 'new-password-1'])->getStatusCode())
            ->toBe(200);
    });
});

describe('setting the password', function () {
    beforeEach(function () {
        ($this->requestLink)($this->email);
        $this->token = ($this->tokenFromMail)($this->email);
    });

    it('sets the password and signs the member in, like login', function () {
        $response = ($this->setPassword)(['token' => $this->token, 'password' => 'new-password-1']);
        $cookie = $this->sessionCookie($response);

        expect($response->getStatusCode())->toBe(200)
            ->and($response->getHeaderLine('Cache-Control'))->toBe('no-store')
            ->and(array_keys($this->json($response)))->toBe(['csrfToken', 'expiresAt', 'user'])
            ->and($this->send('GET', '/me', cookies: $cookie)->getStatusCode())->toBe(200)
            ->and($this->login($this->email, 'new-password-1')['response']->getStatusCode())->toBe(200)
            ->and($this->login($this->email, 'old-password-1')['response']->getStatusCode())->toBe(401);
    });

    it('signs out every session from before the change', function () {
        $before = $this->login($this->email, 'old-password-1')['cookie'];

        ($this->setPassword)(['token' => $this->token, 'password' => 'new-password-1']);

        expect($this->send('GET', '/me', cookies: $before)->getStatusCode())->toBe(401);
    });

    it('refuses the same token a second time', function () {
        ($this->setPassword)(['token' => $this->token, 'password' => 'new-password-1']);
        $again = ($this->setPassword)(['token' => $this->token, 'password' => 'new-password-2']);

        expect($again->getStatusCode())->toBe(400)
            ->and($this->json($again)['reason_phrase'])->toBe('This link has expired or was already used')
            ->and($this->login($this->email, 'new-password-1')['response']->getStatusCode())->toBe(200);
    });

    it('refuses a token once its hour is up', function () {
        ($this->advance)(PasswordTokenRepository::RESET_LIFETIME - 1);
        $stillValid = ($this->setPassword)(['token' => $this->token, 'password' => 'new-password-1']);

        ($this->requestLink)($this->email);
        $token = ($this->tokenFromMail)($this->email);
        ($this->advance)(PasswordTokenRepository::RESET_LIFETIME);

        expect($stillValid->getStatusCode())->toBe(200)
            ->and(($this->setPassword)(['token' => $token, 'password' => 'new-password-2'])->getStatusCode())
            ->toBe(400);
    });

    it('refuses a bad password without using up the link', function (string $password) {
        $response = ($this->setPassword)(['token' => $this->token, 'password' => $password]);

        expect($response->getStatusCode())->toBe(422)
            ->and(($this->setPassword)(['token' => $this->token, 'password' => 'new-password-1'])->getStatusCode())
            ->toBe(200);
    })->with([
        'too short' => ['nine-char'],
        'too long' => [str_repeat('a', 1001)],
    ]);

    it('counts characters, not bytes, for the minimum', function () {
        $response = ($this->setPassword)(['token' => $this->token, 'password' => 'ééééééééé']);

        expect($response->getStatusCode())->toBe(422);
    });

    it('refuses a missing, unknown or malformed token with a 400', function (array $json) {
        expect(($this->setPassword)($json)->getStatusCode())->toBe(400);
    })->with([
        'missing' => [['password' => 'new-password-1']],
        'empty' => [['token' => '', 'password' => 'new-password-1']],
        'unknown' => [['token' => str_repeat('a', 64), 'password' => 'new-password-1']],
        'not a string' => [['token' => [1], 'password' => 'new-password-1']],
    ]);

    it('lets a member locked out by failed logins sign in straight away', function () {
        foreach (range(1, 5) as $attempt) {
            $this->login($this->email, 'wrong-password');
        }
        expect($this->login($this->email, 'old-password-1')['response']->getStatusCode())->toBe(429);

        ($this->setPassword)(['token' => $this->token, 'password' => 'new-password-1']);

        expect($this->login($this->email, 'new-password-1')['response']->getStatusCode())->toBe(200);
    });

    it('lets an invited member set their first password and sign in', function () {
        $this->database()->prepare('INSERT INTO users (email, created_at) VALUES (?, ?)')
            ->execute(['invited@example.test', time()]);
        ($this->requestLink)('invited@example.test');
        $token = ($this->tokenFromMail)('invited@example.test');

        expect($this->login('invited@example.test', 'first-password')['response']->getStatusCode())->toBe(401)
            ->and(($this->setPassword)(['token' => $token, 'password' => 'first-password'])->getStatusCode())
            ->toBe(200)
            ->and($this->login('invited@example.test', 'first-password')['response']->getStatusCode())->toBe(200);
    });
});
