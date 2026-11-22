<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use Psr\Http\Message\ServerRequestInterface;
use SweetnLeo\Den\Auth\Session;

final class MeController
{
    public function __construct(
        private readonly SessionResponder $sessionResponder,
    ) {
    }

    /**
     * @param array<string, string> $args
     */
    public function __invoke(ServerRequestInterface $request, array $args): object
    {
        $session = Session::fromRequest($request);
        return $this->sessionResponder->respond($session);
    }
}
