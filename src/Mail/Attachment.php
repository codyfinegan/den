<?php

declare(strict_types=1);

namespace Den\Mail;

final readonly class Attachment
{
    public function __construct(
        public string $filename,
        public string $contentType,
        public string $contents,
    ) {
    }
}
