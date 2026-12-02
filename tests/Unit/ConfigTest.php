<?php

declare(strict_types=1);

use SweetnLeo\Den\Config;
use Tests\TestCase;

beforeEach(function () {
    $this->env = [
        'DATABASE_PATH' => '/tmp/den.sqlite',
        'APP_URL' => 'https://api.example.test',
        'ORIGIN_URL' => 'https://example.test',
        'APP_SECRET' => TestCase::APP_SECRET,
    ];

    $this->make = fn (string $secret): Config => new Config(
        databasePath: '/tmp/den.sqlite',
        appUrl: 'https://api.example.test',
        originUrl: 'https://example.test',
        appSecret: $secret,
    );
});

describe('fromEnv', function () {
    it('reads every setting, defaulting the cookie name when unset', function () {
        $config = Config::fromEnv($this->env);

        expect($config->databasePath)->toBe('/tmp/den.sqlite')
            ->and($config->appUrl)->toBe('https://api.example.test')
            ->and($config->originUrl)->toBe('https://example.test')
            ->and($config->cookieName)->toBe('__Host-session');
    });

    it('uses COOKIE_NAME when set', function () {
        $config = Config::fromEnv([...$this->env, 'COOKIE_NAME' => '__Host-den']);

        expect($config->cookieName)->toBe('__Host-den');
    });

    it('names a missing APP_SECRET', function () {
        $env = $this->env;
        unset($env['APP_SECRET']);

        Config::fromEnv($env);
    })->throws(RuntimeException::class, 'Missing required env vars: APP_SECRET');
});

describe('APP_SECRET', function () {
    it('accepts a longer secret', function () {
        expect(($this->make)(str_repeat('ab', 64)))->toBeInstanceOf(Config::class);
    });

    it('accepts upper-case hex', function () {
        expect(($this->make)(strtoupper(TestCase::APP_SECRET)))->toBeInstanceOf(Config::class);
    });

    it('rejects a bad secret without echoing it', function (string $secret) {
        try {
            ($this->make)($secret);
            $this->fail('Expected the secret to be refused');
        } catch (InvalidArgumentException $e) {
            expect($e->getMessage())->toStartWith('APP_SECRET must be')
                ->and($e->getMessage())->not->toContain($secret)
                ->and($e->getTraceAsString())->not->toContain($secret);
        }
    })->with([
        'not hex' => [str_repeat('zz', 32)],
        'a passphrase' => ['correct horse battery staple, 64 characters long, just about...'],
        'odd length' => [substr(TestCase::APP_SECRET, 0, 63)],
        'too short' => [substr(TestCase::APP_SECRET, 0, 62)],
    ]);
});

describe('deriveKey', function () {
    it('gives a 32-byte key per purpose', function () {
        $config = ($this->make)(TestCase::APP_SECRET);

        expect(strlen($config->deriveKey('den.signed-links')))->toBe(32)
            ->and($config->deriveKey('den.signed-links'))->toBe($config->deriveKey('den.signed-links'))
            ->and($config->deriveKey('den.signed-links'))->not->toBe($config->deriveKey('app.other'));
    });

    it('changes with the secret', function () {
        $other = ($this->make)(str_repeat('ff', 32));

        expect(($this->make)(TestCase::APP_SECRET)->deriveKey('den.signed-links'))
            ->not->toBe($other->deriveKey('den.signed-links'));
    });

    it('is an HMAC-SHA256 of the purpose under the decoded secret', function () {
        expect(($this->make)(TestCase::APP_SECRET)->deriveKey('den.signed-links'))
            ->toBe(hash_hmac('sha256', 'den.signed-links', hex2bin(TestCase::APP_SECRET), true));
    });

    it('needs a purpose', function () {
        ($this->make)(TestCase::APP_SECRET)->deriveKey('');
    })->throws(InvalidArgumentException::class);
});

it('keeps the secret out of print_r and var_dump', function () {
    $config = ($this->make)(TestCase::APP_SECRET);

    ob_start();
    var_dump($config);
    $dumped = (string) ob_get_clean();

    // The secret is stored decoded, so look for the raw bytes as well as the hex.
    foreach ([print_r($config, true), $dumped] as $output) {
        expect($output)->toContain('[redacted]')
            ->not->toContain(hex2bin(TestCase::APP_SECRET))
            ->not->toContain(TestCase::APP_SECRET);
    }
});
