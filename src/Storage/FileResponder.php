<?php

declare(strict_types=1);

namespace Den\Storage;

use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\Flysystem\UnableToRetrieveMetadata;
use League\Route\Http\Exception\NotFoundException;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * Builds the response that sends a stored file. It doesn't check permission: do that first, and take the
 * path from your own data, never from the URL.
 */
final class FileResponder
{
    /** Types a browser can show without running anything. Never add HTML or SVG: they can hold scripts. */
    private const array INLINE_TYPES = [
        'application/pdf',
        'image/avif',
        'image/gif',
        'image/jpeg',
        'image/png',
        'image/webp',
        'text/plain',
    ];

    public function __construct(
        private FilesystemOperator $filesystem,
        private ResponseFactoryInterface $responseFactory,
        private StreamFactoryInterface $streamFactory,
    ) {
    }

    /**
     * @param ?string $filename The name the user sees; defaults to the stored file's own.
     * @param bool $inline Show the file in the browser if its type is safe to; otherwise it downloads.
     * @throws NotFoundException if the file doesn't exist.
     * @throws FilesystemException if it exists but can't be read.
     */
    public function respond(
        ServerRequestInterface $request,
        string $path,
        ?string $filename = null,
        bool $inline = false,
    ): ResponseInterface {
        if (!$this->filesystem->fileExists($path)) {
            throw new NotFoundException();
        }

        try {
            $type = $this->filesystem->mimeType($path);
        } catch (UnableToRetrieveMetadata) {
            // Flysystem throws when it can't tell what a file is.
            $type = 'application/octet-stream';
        }

        $size = $this->filesystem->fileSize($path);
        $etag = '"' . hash('sha256', $path . '|' . $this->filesystem->lastModified($path) . '|' . $size) . '"';

        // no-cache lets the browser keep a copy but ask before using it, so the app's permission check always runs.
        // The 304 needs the type too, or the router labels it as JSON.
        $response = $this->responseFactory->createResponse()
            ->withHeader('Content-Type', $type)
            ->withHeader('X-Content-Type-Options', 'nosniff')
            ->withHeader('Cache-Control', 'private, no-cache')
            ->withHeader('ETag', $etag);

        if ($this->matches($request->getHeaderLine('If-None-Match'), $etag)) {
            return $response->withStatus(304);
        }

        $inline = $inline && in_array($type, self::INLINE_TYPES, true);

        return $response
            ->withHeader('Content-Length', (string) $size)
            ->withHeader('Content-Disposition', $this->disposition($inline, $filename ?? basename($path)))
            ->withBody($this->streamFactory->createStreamFromResource($this->filesystem->readStream($path)));
    }

    /**
     * If-None-Match is "*" or a comma-separated list of ETags, each of which may start with W/.
     */
    private function matches(string $ifNoneMatch, string $etag): bool
    {
        foreach (explode(',', $ifNoneMatch) as $candidate) {
            $candidate = trim($candidate);
            if ($candidate === '*' || preg_replace('#^W/#', '', $candidate) === $etag) {
                return true;
            }
        }

        return false;
    }

    /**
     * The name goes in twice: plain ASCII for old clients, then the real one encoded (RFC 6266).
     */
    private function disposition(bool $inline, string $filename): string
    {
        return sprintf(
            '%s; filename="%s"; filename*=UTF-8\'\'%s',
            $inline ? 'inline' : 'attachment',
            preg_replace('/[^A-Za-z0-9 ._-]+/', '_', $filename),
            rawurlencode($filename),
        );
    }
}
