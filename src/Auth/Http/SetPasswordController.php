<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use League\Route\Http\Exception;
use League\Route\Http\Exception\BadRequestException;
use League\Route\Http\Exception\UnprocessableEntityException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SweetnLeo\Den\Auth\CredentialsRepository;
use SweetnLeo\Den\Auth\PasswordTokenRepository;
use SweetnLeo\Den\Auth\RateLimit;
use SweetnLeo\Den\Auth\RateLimiter;
use SweetnLeo\Den\Auth\SessionCookieService;
use SweetnLeo\Den\Auth\SessionRepository;
use SweetnLeo\Den\Database\Database;

/**
 * POST {token, password}: uses a link from RequestPasswordLinkController (or an app's invite) to
 * set the password, signs the member out everywhere else, and signs them in here, like login.
 */
final readonly class SetPasswordController
{
    public const int MIN_LENGTH = 10;

    /** Bounds the work of hashing. Bcrypt only uses the first 72 bytes. */
    public const int MAX_BYTES = 1000;

    public function __construct(
        private PasswordTokenRepository $passwordTokenRepository,
        private CredentialsRepository $credentialsRepository,
        private SessionRepository $sessionRepository,
        private SessionCookieService $sessionCookieService,
        private SessionResponder $sessionResponder,
        private RateLimiter $rateLimiter,
        private ResponseFactoryInterface $responseFactory,
        private Database $database,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, string> $args
     * @throws Exception
     * @throws \JsonException
     * @throws \Throwable
     */
    public function __invoke(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $body = $request->getParsedBody();
        $token = is_array($body) ? ($body['token'] ?? null) : null;
        $password = is_array($body) ? ($body['password'] ?? null) : null;

        if (!is_string($token) || $token === '') {
            throw new BadRequestException('A token is required');
        }
        // Validate before consuming the token, so a rejected password doesn't use up the link.
        if (!is_string($password) || mb_strlen($password) < self::MIN_LENGTH) {
            throw new UnprocessableEntityException(
                sprintf('Password must be at least %d characters', self::MIN_LENGTH)
            );
        }
        if (strlen($password) > self::MAX_BYTES) {
            throw new UnprocessableEntityException('Password is too long');
        }

        $now = $this->clock->now()->getTimestamp();

        // One atomic UPDATE: two requests with the same token can't both get past this.
        $userId = $this->passwordTokenRepository->consume($token, $now);
        $identity = $userId === null ? null : $this->credentialsRepository->findIdentityById($userId);
        if ($identity === null) {
            throw new BadRequestException('This link has expired or was already used');
        }

        [$responseBody, $rawToken] = $this->database->transaction(function () use ($identity, $password, $now) {
            $this->credentialsRepository->updateHash($identity->id, $password);
            // Whoever knew the old password is signed out everywhere.
            $this->sessionRepository->destroyAllForUser($identity->id);
            $this->credentialsRepository->touchLastLoginAt($identity->id, $now);
            $newSession = $this->sessionRepository->create($identity, $now);

            return [$this->sessionResponder->respond($newSession->session), $newSession->rawToken];
        });

        // A member locked out by failed logins can sign in again straight away.
        $this->rateLimiter->clear(RateLimit::loginEmail(), strtolower(trim($identity->email)));

        $response = $this->responseFactory->createResponse(200);
        $response = $this->sessionCookieService->withSessionCookie($response, $rawToken)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
        $response->getBody()->write(json_encode($responseBody, JSON_THROW_ON_ERROR));

        return $response;
    }
}
