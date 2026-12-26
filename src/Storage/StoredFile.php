<?php

declare(strict_types=1);

namespace Den\Storage;

/**
 * What UploadStore saved, for the app to keep in its own table.
 */
final readonly class StoredFile
{
    /**
     * @param string $path Where the file is in storage. Pass this to FileResponder to send it back.
     * @param string $name The name the client gave it: only for display, never as a path.
     * @param string $type Detected from the file's contents.
     * @param int $size In bytes.
     */
    public function __construct(
        public string $path,
        public string $name,
        public string $type,
        public int $size,
    ) {
    }
}
