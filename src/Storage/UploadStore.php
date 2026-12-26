<?php

declare(strict_types=1);

namespace Den\Storage;

use League\Flysystem\FilesystemException;
use League\Flysystem\FilesystemOperator;
use League\MimeTypeDetection\FinfoMimeTypeDetector;
use League\Route\Http\Exception as HttpException;
use League\Route\Http\Exception\BadRequestException;
use League\Route\Http\Exception\UnsupportedMediaException;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Checks an uploaded file and saves it under a random name. It doesn't check permission: do that first.
 * Call it outside any database transaction, then save the result.
 */
final class UploadStore
{
    /** How much of the file to read when detecting its type. */
    private const int SAMPLE_BYTES = 64 * 1024;

    private const int MAX_NAME_LENGTH = 255;

    public function __construct(
        private FilesystemOperator $filesystem,
        private FinfoMimeTypeDetector $mimeTypeDetector,
    ) {
    }

    /**
     * @param string $field The form field holding the file; one file per field.
     * @param list<string> $allowedTypes MIME types, such as "image/png". CSV files are detected as "text/plain".
     * @throws HttpException 400 for a missing or partial file, 413 for one that's too large, 415 for the wrong type.
     * @throws FilesystemException if the file can't be saved.
     */
    public function store(
        ServerRequestInterface $request,
        string $field,
        int $maxBytes,
        array $allowedTypes,
    ): StoredFile {
        $file = $this->uploadedFile($request, $field);

        $size = $file->getSize();
        if ($size === null) {
            throw new RuntimeException("Upload \"{$field}\" has no size");
        }
        if ($size > $maxBytes) {
            throw $this->tooLarge();
        }

        // Look only at the bytes: the client chose the filename and Content-Type.
        $stream = $file->getStream();
        $type = $this->mimeTypeDetector->detectMimeTypeFromBuffer($stream->read(self::SAMPLE_BYTES));
        if ($type === null || !in_array($type, $allowedTypes, true)) {
            throw new UnsupportedMediaException();
        }

        $extension = $this->mimeTypeDetector->lookupExtension($type);
        $path = 'uploads/' . bin2hex(random_bytes(16)) . ($extension === null ? '' : '.' . $extension);

        $stream->rewind();
        try {
            $this->filesystem->writeStream($path, $stream->detach());
        } catch (FilesystemException $exception) {
            $this->discard($path);
            throw $exception;
        }

        return new StoredFile($path, $this->displayName($file), $type, $size);
    }

    /**
     * The field's file, once PHP has received it in full.
     */
    private function uploadedFile(ServerRequestInterface $request, string $field): UploadedFileInterface
    {
        $file = $request->getUploadedFiles()[$field] ?? null;

        if ($file === null && $this->isOverPostLimit($request)) {
            throw $this->tooLarge();
        }
        // An array means several files were sent in one field.
        if (!$file instanceof UploadedFileInterface) {
            throw new BadRequestException();
        }

        $error = $file->getError();

        return match ($error) {
            UPLOAD_ERR_OK => $file,
            UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => throw $this->tooLarge(),
            UPLOAD_ERR_PARTIAL, UPLOAD_ERR_NO_FILE => throw new BadRequestException(),
            default => throw new RuntimeException("PHP could not receive upload \"{$field}\" (upload error {$error})"),
        };
    }

    /**
     * PHP drops the whole body of a request over post_max_size, so its files just look missing.
     */
    private function isOverPostLimit(ServerRequestInterface $request): bool
    {
        $limit = ini_parse_quantity((string) ini_get('post_max_size'));

        return $limit > 0 && (int) $request->getHeaderLine('Content-Length') > $limit;
    }

    private function tooLarge(): HttpException
    {
        return new HttpException(413, 'Content Too Large');
    }

    /**
     * Remove what a failed write left behind.
     */
    private function discard(string $path): void
    {
        try {
            $this->filesystem->delete($path);
        } catch (FilesystemException) {
            // The failed write is the error worth reporting.
        }
    }

    /**
     * The client's filename, made safe to return as JSON: invalid UTF-8 would break json_encode().
     */
    private function displayName(UploadedFileInterface $file): string
    {
        $name = mb_substr(mb_scrub($file->getClientFilename() ?? '', 'UTF-8'), 0, self::MAX_NAME_LENGTH, 'UTF-8');

        return $name === '' ? 'file' : $name;
    }
}
