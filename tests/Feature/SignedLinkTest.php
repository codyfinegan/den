<?php

declare(strict_types=1);

use Nyholm\Psr7\ServerRequest;
use SweetnLeo\Den\Security\Http\SignedLinkMiddleware;
use SweetnLeo\Den\Security\LinkSigner;
use SweetnLeo\Den\Security\SignedLink;

beforeEach(function () {
    $this->subjectKeys->keys = ['42' => 'key-42', '7' => 'key-7'];
    $this->signer = $this->app->container()->get(LinkSigner::class);
});

describe('a valid link', function () {
    it('reaches the handler with its subject and scope', function () {
        $token = $this->signer->sign('42', 'feed');

        $response = $this->send('GET', "/signed/feed/{$token}");

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response))->toBe(['subjectId' => '42', 'scope' => 'feed']);
    });

    it('passes a prefix route with the full scope', function () {
        $token = $this->signer->sign('7', 'rsvp:session:12');

        $response = $this->send('POST', "/signed/rsvp/{$token}");

        expect($response->getStatusCode())->toBe(200)
            ->and($this->json($response))->toBe(['subjectId' => '7', 'scope' => 'rsvp:session:12']);
    });

    it('needs no session cookie or CSRF token', function () {
        $token = $this->signer->sign('7', 'rsvp:session:12');

        expect($this->send('POST', "/signed/rsvp/{$token}", cookies: [])->getStatusCode())->toBe(200);
    });
});

describe('a bad link is a plain 404', function () {
    it('refuses a link signed for another scope', function () {
        $feed = $this->signer->sign('42', 'feed');
        $rsvp = $this->signer->sign('42', 'rsvp:session:12');

        expect($this->send('POST', "/signed/rsvp/{$feed}")->getStatusCode())->toBe(404)
            ->and($this->send('GET', "/signed/feed/{$rsvp}")->getStatusCode())->toBe(404);
    });

    it('refuses a token with one character changed', function () {
        $token = $this->signer->sign('42', 'feed');
        $changed = substr($token, 0, -1) . ($token[-1] === 'A' ? 'B' : 'A');

        expect($this->send('GET', "/signed/feed/{$changed}")->getStatusCode())->toBe(404);
    });

    it("refuses a link once the subject's key changes", function () {
        $token = $this->signer->sign('42', 'feed');

        $this->subjectKeys->keys['42'] = 'key-42-rotated';

        expect($this->send('GET', "/signed/feed/{$token}")->getStatusCode())->toBe(404);
    });

    it('refuses a subject that no longer has a key', function () {
        $token = $this->signer->sign('42', 'feed');

        unset($this->subjectKeys->keys['42']);

        expect($this->send('GET', "/signed/feed/{$token}")->getStatusCode())->toBe(404);
    });

    it('refuses garbage, including tokens that look empty', function (string $token) {
        $response = $this->send('GET', '/signed/feed/' . rawurlencode($token));

        expect($response->getStatusCode())->toBe(404)
            ->and($this->json($response))->toBe(['status_code' => 404, 'reason_phrase' => 'Not Found']);
    })->with([
        'zero' => ['0'],
        'not a token' => ['hello'],
        'two dots' => ['a.b.c'],
    ]);
});

describe('wiring mistakes', function () {
    beforeEach(function () {
        // The strategy logs unexpected exceptions; keep them out of the test output.
        $this->errorLog = ini_set('error_log', '/dev/null');
    });

    afterEach(function () {
        ini_set('error_log', (string) $this->errorLog);
    });

    it('fails loudly when the route has no {token} placeholder', function () {
        expect($this->send('GET', '/signed/no-placeholder')->getStatusCode())->toBe(500);
    });

    it('fails loudly when a controller reads a link the route never verified', function () {
        $token = $this->signer->sign('42', 'feed');

        expect($this->send('GET', "/signed/unguarded/{$token}")->getStatusCode())->toBe(500);
    });

    it('refuses to build the middleware without a scope', function () {
        new SignedLinkMiddleware($this->signer, '');
    })->throws(InvalidArgumentException::class);
});

describe('reading the link from a request', function () {
    it('gives null, or throws, when no link is attached', function () {
        $request = new ServerRequest('GET', '/');

        expect(SignedLink::tryFromRequest($request))->toBeNull()
            ->and(fn () => SignedLink::fromRequest($request))
            ->toThrow(LogicException::class, 'Route is missing SignedLinkMiddleware');
    });

    it('ignores an attribute of the wrong type', function () {
        $request = new ServerRequest('GET', '/')->withAttribute(SignedLink::class, 'forged');

        expect(SignedLink::tryFromRequest($request))->toBeNull();
    });

    it('returns the attached link', function () {
        $link = new SignedLink('42', 'feed');
        $request = new ServerRequest('GET', '/')->withAttribute(SignedLink::class, $link);

        expect(SignedLink::fromRequest($request))->toBe($link);
    });
});
