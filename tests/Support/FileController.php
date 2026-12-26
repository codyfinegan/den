<?php

declare(strict_types=1);

namespace Tests\Support;

use Den\Storage\FileResponder;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Test-only: sends the stored file named in the URL. A real app looks the path up in its own data instead.
 */
final class FileController
{
    public function __construct(private FileResponder $files)
    {
    }

    /**
     * @param array<string, string> $args
     */
    public function __invoke(ServerRequestInterface $request, array $args): ResponseInterface
    {
        return $this->files->respond($request, $args['path']);
    }
}
