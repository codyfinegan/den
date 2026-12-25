<?php

declare(strict_types=1);

namespace Tests\Support;

use League\Route\Http\Exception\ForbiddenException;
use Nyholm\Psr7\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use RuntimeException;

/**
 * Test-only: answers with something other than JSON, or fails while trying to.
 */
final class ContentController
{
    public const string CALENDAR = "BEGIN:VCALENDAR\r\nVERSION:2.0\r\nEND:VCALENDAR\r\n";
    public const string HTML = '<!doctype html><p>Café & "quotes"</p>';

    /** The start of a PNG file: bytes that aren't valid UTF-8, a NUL, and both kinds of line ending. */
    public const string PNG = "\x89PNG\r\n\x1a\n\x00\x00\x00\rIHDR\xff";

    /**
     * @param array<string, string> $args
     */
    public function __invoke(ServerRequestInterface $request, array $args): ResponseInterface
    {
        return match ($args['kind']) {
            'calendar' => new Response(200, ['Content-Type' => 'text/calendar; charset=utf-8'], self::CALENDAR),
            'html' => new Response(200, ['Content-Type' => 'text/html; charset=utf-8'], self::HTML),
            'png' => new Response(200, [
                'Content-Type' => 'image/png',
                'Content-Disposition' => 'inline; filename="dot.png"',
            ], self::PNG),
            'untyped' => new Response(200, [], 'no type set'),
            'forbidden' => throw new ForbiddenException(),
            default => throw new RuntimeException('Could not read the file'),
        };
    }
}
