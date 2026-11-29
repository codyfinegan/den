<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Auth\Http;

use League\Route\Http\Exception;
use League\Route\Http\Exception\UnauthorizedException;
use Psr\Clock\ClockInterface;
use Psr\Http\Message\ResponseFactoryInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use SweetnLeo\Den\Auth\CredentialsRepository;
use SweetnLeo\Den\Auth\Identity;
use SweetnLeo\Den\Auth\LoginThrottle;
use SweetnLeo\Den\Auth\SessionCookieService;
use SweetnLeo\Den\Auth\SessionRepository;
use SweetnLeo\Den\Database\Database;

final class LoginController
{
    public function __construct(
        private CredentialsRepository $credentialsRepository,
        private SessionRepository $sessionRepository,
        private SessionCookieService $sessionCookieService,
        private ResponseFactoryInterface $responseFactory,
        private LoginThrottle $loginThrottle,
        private SessionResponder $sessionResponder,
        private Database $database,
        private ClockInterface $clock,
    ) {
    }

    /**
     * @param array<string, string> $args
     * @throws Exception
     * @throws UnauthorizedException
     * @throws \JsonException
     */
    public function __invoke(ServerRequestInterface $request, array $args): ResponseInterface
    {
        $email = $request->getParsedBody()['email'] ?? null;
        $password = $request->getParsedBody()['password'] ?? null;
        $ipAddress = $request->getServerParams()['REMOTE_ADDR'] ?? null;
        $now = $this->clock->now()->getTimestamp();

        // Fail if we're missing a field
        if (empty($email) || empty($password) || !is_string($email) || !is_string($password)) {
            $this->loginThrottle->recordFailure(now: $now, ip: $ipAddress);
            throw new UnauthorizedException();
        }

        if ($this->loginThrottle->tooManyAttempts($email, $ipAddress, $now)) {
            throw new Exception(
                429,
                'Too Many Requests',
                headers: ['Retry-After' => (string)LoginThrottle::WINDOW]
            );
        }

        // Look up the user hash
        $credentials = $this->credentialsRepository->findCredentialsByEmail($email);

        $userId = $credentials['id'];
        $userEmail = $credentials['email'];
        $passwordHash = $credentials['password_hash'];

        // Now verify the password
        if (!password_verify($password, $passwordHash)) {
            $this->loginThrottle->recordFailure(now: $now, email: $email, ip: $ipAddress);
            throw new UnauthorizedException();
        }

        // Load bearing
        if ($userId < 0) {
            throw new UnauthorizedException();
        }

        $identity = new Identity($userId, $userEmail);
        [$body, $rawToken] = $this->database->transaction(
            function () use ($identity, $now, $request, $passwordHash, $userId, $password) {
                $oldToken = $this->sessionCookieService->getCookieFromRequest($request);
                if (is_string($oldToken) && $oldToken !== '') {
                    $this->sessionRepository->destroyByHash(hash('sha256', $oldToken));
                }

                // Does the hash need updating
                if (password_needs_rehash($passwordHash, PASSWORD_DEFAULT)) {
                    $this->credentialsRepository->updateHash($userId, $password);
                }

                $this->credentialsRepository->touchLastLoginAt($userId, $now);
                $newSession = $this->sessionRepository->create($identity, $now);
                return [$this->sessionResponder->respond($newSession->session), $newSession->rawToken];
            }
        );

        $this->loginThrottle->clear($email);
        $this->loginThrottle->prune($now);
        $this->sessionRepository->purgeExpired($now);

        $response = $this->responseFactory->createResponse(200);
        $response = $this->sessionCookieService->withSessionCookie($response, $rawToken)
            ->withHeader('Content-Type', 'application/json')
            ->withHeader('Cache-Control', 'no-store');
        $response->getBody()->write(json_encode($body, JSON_THROW_ON_ERROR));

        return $response;
    }
}
