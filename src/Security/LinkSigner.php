<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Security;

use InvalidArgumentException;
use JsonException;
use SweetnLeo\Den\Config;

/**
 * Signs and verifies links that carry a subject and a scope, e.g. "member 42's calendar feed".
 *
 * A token is `base64url(["<subject>","<scope>"]) . "." . base64url(mac)`. The MAC is an
 * HMAC-SHA256 of the encoded payload, cut to 16 bytes, under a key built from APP_SECRET's
 * link key and the subject's current key. Nothing is stored: changing the subject's key in
 * SubjectKeys revokes their links, and changing APP_SECRET revokes everyone's.
 */
final readonly class LinkSigner
{
    /** Changing this label invalidates every link already sent. */
    private const string KEY_PURPOSE = 'den.signed-links';

    private const int MAC_BYTES = 16;

    private string $linkKey;

    public function __construct(
        Config $config,
        private SubjectKeys $subjectKeys,
    ) {
        $this->linkKey = $config->deriveKey(self::KEY_PURPOSE);
    }

    /**
     * @throws InvalidArgumentException if the subject or scope is empty, or the subject has no key
     * @throws JsonException
     */
    public function sign(string $subjectId, string $scope): string
    {
        if ($subjectId === '' || $scope === '') {
            throw new InvalidArgumentException('A signed link needs a subject and a scope');
        }

        $subjectKey = $this->subjectKey($subjectId);
        if ($subjectKey === null) {
            throw new InvalidArgumentException('Subject has no key to sign links with');
        }

        $payload = self::encode(json_encode(
            [$subjectId, $scope],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE,
        ));

        return $payload . '.' . self::encode($this->mac($payload, $subjectKey));
    }

    private function subjectKey(string $subjectId): ?string
    {
        $key = $this->subjectKeys->keyFor($subjectId);

        return $key === null || $key === '' ? null : $key;
    }

    private static function encode(string $bytes): string
    {
        return $bytes
                |> base64_encode(...)
                |> (fn ($x) => strtr($x, '+/', '-_'))
                |> (fn ($x) => rtrim($x, '='));
    }

    private function mac(string $payload, string $subjectKey): string
    {
        $key = hash_hmac('sha256', $subjectKey, $this->linkKey, true);

        return substr(hash_hmac('sha256', $payload, $key, true), 0, self::MAC_BYTES);
    }

    /**
     * Verify a token for a route that accepts exactly `$scope`, or, with `$prefix`, any scope
     * that starts with it and has something after it (e.g. "rsvp:session:" accepts
     * "rsvp:session:12"). Any failure gives null.
     */
    public function verify(string $token, string $scope, bool $prefix = false): ?SignedLink
    {
        if ($scope === '') {
            throw new InvalidArgumentException('Verification needs the scope the route expects');
        }

        $parts = explode('.', $token);
        if (count($parts) !== 2) {
            return null;
        }
        [$payload, $mac] = $parts;

        $link = self::decodePayload($payload);
        if ($link === null || !self::scopeMatches($link->scope, $scope, $prefix)) {
            return null;
        }

        $subjectKey = $this->subjectKey($link->subjectId);
        if ($subjectKey === null) {
            return null;
        }

        // Compared in encoded form, so a MAC spelled differently but decoding to
        // the same bytes still counts as a changed token.
        $expected = self::encode($this->mac($payload, $subjectKey));
        if (!hash_equals($expected, $mac)) {
            return null;
        }

        return $link;
    }

    private static function decodePayload(string $payload): ?SignedLink
    {
        $json = self::decode($payload);
        if ($json === null) {
            return null;
        }

        try {
            $data = json_decode($json, true, 2, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (
            !is_array($data)
            || !array_is_list($data)
            || count($data) !== 2
            || !is_string($data[0])
            || !is_string($data[1])
            || $data[0] === ''
            || $data[1] === ''
        ) {
            return null;
        }

        return new SignedLink($data[0], $data[1]);
    }

    private static function decode(string $text): ?string
    {
        if ($text === '' || preg_match('/[^A-Za-z0-9_-]/', $text) === 1) {
            return null;
        }

        $bytes = base64_decode(strtr($text, '-_', '+/'), true);

        return $bytes === false ? null : $bytes;
    }

    private static function scopeMatches(string $actual, string $expected, bool $prefix): bool
    {
        if (!$prefix) {
            return $actual === $expected;
        }

        return strlen($actual) > strlen($expected) && str_starts_with($actual, $expected);
    }
}
