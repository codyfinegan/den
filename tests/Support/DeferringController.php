<?php

declare(strict_types=1);

namespace Tests\Support;

use Psr\Http\Message\ServerRequestInterface;
use SweetnLeo\Den\Http\AfterResponse;
use SweetnLeo\Den\Mail\Mailer;
use SweetnLeo\Den\Mail\Message;

/**
 * Test-only: answers straight away and leaves an email on the after-response queue.
 */
final readonly class DeferringController
{
    public function __construct(
        private AfterResponse $afterResponse,
        private Mailer $mailer,
    ) {
    }

    /**
     * @return array{deferred: int}
     */
    public function __invoke(ServerRequestInterface $request): array
    {
        $this->afterResponse->defer(function (): void {
            $this->mailer->send(new Message(['later@example.test'], 'Deferred', 'Sent after the response', null));
        });

        return ['deferred' => $this->afterResponse->count()];
    }
}
