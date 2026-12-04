<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use League\Route\Http\Exception;
use League\Route\Http\Exception\UnprocessableEntityException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SweetnLeo\Den\Auth\CredentialsRepository;
use SweetnLeo\Den\Auth\PasswordLinkMailer;
use SweetnLeo\Den\Auth\PasswordTokenRepository;
use SweetnLeo\Den\Auth\RateLimit;
use SweetnLeo\Den\Auth\RateLimiter;
use SweetnLeo\Den\Http\AfterResponse;

/**
 * POST {email}: emails a set-password link if the address belongs to a member.
 *
 * The answer is the same 202 whether or not it does. Creating the token and sending the email
 * happen after the response, so the response time doesn't give membership away either.
 */
final readonly class RequestPasswordLinkController
{
    public function __construct(
        private CredentialsRepository $credentialsRepository,
        private PasswordTokenRepository $passwordTokenRepository,
        private PasswordLinkMailer $passwordLinkMailer,
        private RateLimiter $rateLimiter,
        private AfterResponse $afterResponse,
        private ResponseFactoryInterface $responseFactory,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, string> $args
     * @throws Exception
     * @throws \JsonException
     */
    public function __invoke(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = $request->getParsedBody();
        $email = is_array($body) ? ($body['email'] ?? null) : null;
        if (!is_string($email) || filter_var(trim($email), FILTER_VALIDATE_EMAIL) === false) {
            // Says nothing about who is a member, so it can be an honest error.
            throw new UnprocessableEntityException('A valid email is required');
        }

        $now = $this->clock->now()->getTimestamp();
        $emailKey = strtolower(trim($email));
        $ipAddress = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $ipAddress = is_string($ipAddress) && $ipAddress !== '' ? $ipAddress : null;
        $emailLimit = RateLimit::passwordEmail();
        $ipLimit = RateLimit::passwordIp();

        // Checked and counted for every address, known or not, so a 429 reveals nothing either.
        if ($this->rateLimiter->tooMany($emailLimit, $emailKey, $now)) {
            throw $this->tooManyRequests($emailLimit);
        }
        if ($ipAddress !== null && $this->rateLimiter->tooMany($ipLimit, $ipAddress, $now)) {
            throw $this->tooManyRequests($ipLimit);
        }
        $this->rateLimiter->hit($emailLimit, $emailKey, $now);
        if ($ipAddress !== null) {
            $this->rateLimiter->hit($ipLimit, $ipAddress, $now);
        }

        $identity = $this->credentialsRepository->findIdentityByEmail(trim($email));
        if ($identity !== null) {
            $this->afterResponse->defer(function () use ($identity, $now): void {
                $lifetime = PasswordTokenRepository::RESET_LIFETIME;
                $token = $this->passwordTokenRepository->create($identity->id, $lifetime, $now);
                $this->passwordLinkMailer->send($identity, $token, $lifetime);
            });
        }

        $response = $this->responseFactory->createResponse(202)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
        $response->getBody()->write(json_encode(['status' => 'sent'], JSON_THROW_ON_ERROR));

        return $response;
    }

    private function tooManyRequests(RateLimit $limit): Exception
    {
        return new Exception(429, 'Too Many Requests', headers: ['Retry-After' => (string) $limit->window]);
    }
}
