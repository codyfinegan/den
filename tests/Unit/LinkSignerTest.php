<?php

declare(strict_types=1);

use SweetnLeo\Den\Config;
use SweetnLeo\Den\Security\LinkSigner;
use SweetnLeo\Den\Security\SignedLink;
use SweetnLeo\Den\Security\SubjectKeys;
use Tests\TestCase;

beforeEach(function () {
    $this->makeConfig = static fn (string $secret = TestCase::APP_SECRET): Config => new Config(
        databasePath: '/tmp/den.sqlite',
        appUrl: 'https://api.example.test',
        originUrl: 'https://example.test',
        appSecret: $secret,
    );

    // Subject keys from an array the test can change.
    $this->keys = new class implements SubjectKeys {
        /** @var array<string, string> */
        public array $keys = ['42' => 'key-42', '7' => 'key-7'];

        public function keyFor(string $subjectId): ?string
        {
            return $this->keys[$subjectId] ?? null;
        }
    };

    $this->signer = new LinkSigner(($this->makeConfig)(), $this->keys);

    // Base64url without padding, as the signer writes it.
    $this->encode = static fn (string $bytes): string => rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
});

describe('round trip', function () {
    it('verifies a link for its exact scope', function () {
        $token = $this->signer->sign('42', 'feed');

        expect($this->signer->verify($token, 'feed'))
            ->toEqual(new SignedLink('42', 'feed'));
    });

    it('verifies a link under a scope prefix and returns the full scope', function () {
        $token = $this->signer->sign('42', 'rsvp:session:12');

        expect($this->signer->verify($token, 'rsvp:session:', prefix: true))
            ->toEqual(new SignedLink('42', 'rsvp:session:12'));
    });

    it('makes URL-safe tokens of a modest length', function () {
        $token = $this->signer->sign('42', 'rsvp:session:12345');

        expect($token)->toMatch('/^[A-Za-z0-9_-]+\.[A-Za-z0-9_-]+$/')
            ->and(strlen($token))->toBeLessThan(80);
    });

    it('keeps scopes with slashes and non-ASCII text intact', function () {
        $token = $this->signer->sign('42', 'files/ünïcode');

        expect($this->signer->verify($token, 'files/ünïcode'))
            ->toEqual(new SignedLink('42', 'files/ünïcode'));
    });
});

describe('scope checks', function () {
    it('refuses a link signed for another scope', function () {
        $token = $this->signer->sign('42', 'feed');

        expect($this->signer->verify($token, 'rsvp:session:', prefix: true))->toBeNull()
            ->and($this->signer->verify($token, 'feeds'))->toBeNull();
    });

    it('treats an exact scope as exact, not as a prefix', function () {
        $token = $this->signer->sign('42', 'rsvp:session:12');

        expect($this->signer->verify($token, 'rsvp:session:'))->toBeNull();
    });

    it('needs something after a prefix', function () {
        $token = $this->signer->sign('42', 'rsvp:session:');

        expect($this->signer->verify($token, 'rsvp:session:', prefix: true))->toBeNull();
    });

    it('needs the scope the route expects', function () {
        $this->signer->verify($this->signer->sign('42', 'feed'), '');
    })->throws(InvalidArgumentException::class);
});

describe('revocation', function () {
    it('stops a link working once the subject key changes', function () {
        $token = $this->signer->sign('42', 'feed');
        $other = $this->signer->sign('7', 'feed');

        $this->keys->keys['42'] = 'key-42-rotated';

        expect($this->signer->verify($token, 'feed'))->toBeNull()
            ->and($this->signer->verify($this->signer->sign('42', 'feed'), 'feed'))->not->toBeNull()
            ->and($this->signer->verify($other, 'feed'))->not->toBeNull();
    });

    it('refuses a subject that no longer has a key', function () {
        $token = $this->signer->sign('42', 'feed');

        unset($this->keys->keys['42']);

        expect($this->signer->verify($token, 'feed'))->toBeNull();
    });

    it('refuses a token signed under a different APP_SECRET', function () {
        $otherSigner = new LinkSigner(($this->makeConfig)(str_repeat('ab', 32)), $this->keys);

        expect($this->signer->verify($otherSigner->sign('42', 'feed'), 'feed'))->toBeNull();
    });

    it('will not sign for an unknown subject', function () {
        $this->signer->sign('99', 'feed');
    })->throws(InvalidArgumentException::class);

    it('will not sign an empty subject or scope', function (string $subject, string $scope) {
        $this->signer->sign($subject, $scope);
    })->throws(InvalidArgumentException::class)->with([
        'empty subject' => ['', 'feed'],
        'empty scope' => ['42', ''],
    ]);
});

describe('tampering', function () {
    it('refuses the token with any one character changed', function () {
        $token = $this->signer->sign('42', 'feed');

        for ($i = 0; $i < strlen($token); $i++) {
            if ($token[$i] === '.') {
                continue;
            }
            $changed = $token;
            $changed[$i] = $token[$i] === 'A' ? 'B' : 'A';

            expect($this->signer->verify($changed, 'feed'))->toBeNull("changed character {$i}");
        }
    });

    it("refuses one subject's MAC on another subject's payload", function () {
        [, $mac] = explode('.', $this->signer->sign('42', 'feed'));
        [$payload] = explode('.', $this->signer->sign('7', 'feed'));

        expect($this->signer->verify($payload . '.' . $mac, 'feed'))->toBeNull();
    });

    it('refuses a payload rewritten to another subject with the old MAC', function () {
        [, $mac] = explode('.', $this->signer->sign('42', 'feed'));
        $payload = ($this->encode)('["7","feed"]');

        expect($this->signer->verify($payload . '.' . $mac, 'feed'))->toBeNull();
    });
});

describe('garbage', function () {
    it('returns null rather than throwing', function (string $token) {
        expect($this->signer->verify($token, 'feed'))->toBeNull();
    })->with([
        'empty' => [''],
        'no separator' => ['abcdef'],
        'too many parts' => ['a.b.c'],
        'empty parts' => ['.'],
        'standard base64 characters' => ['ab+/.cd'],
        'padding' => ['YWJj=.YWJj'],
        'not JSON' => [rtrim(strtr(base64_encode('not json'), '+/', '-_'), '=') . '.AAAA'],
    ]);

    it('returns null for well-encoded payloads of the wrong shape', function (string $json) {
        $token = ($this->encode)($json) . '.' . ($this->encode)(str_repeat("\0", 16));

        expect($this->signer->verify($token, 'feed'))->toBeNull();
    })->with([
        'a scalar' => ['1'],
        'a string' => ['"feed"'],
        'an object' => ['{"subject":"42","scope":"feed"}'],
        'one item' => ['["42"]'],
        'three items' => ['["42","feed","x"]'],
        'a number for the subject' => ['[42,"feed"]'],
        'an array for the scope' => ['["42",["feed"]]'],
        'an empty subject' => ['["","feed"]'],
        'nested too deep' => ['[["42"],"feed"]'],
    ]);
});
