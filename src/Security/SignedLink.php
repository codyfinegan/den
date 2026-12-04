<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Security;

use LogicException;
use Psr\Http\Message\ServerRequestInterface;

/**
 * What a verified signed link vouches for: this subject, for this scope.
 */
final readonly class SignedLink
{
    public function __construct(
        public string $subjectId,
        public string $scope,
    ) {
    }

    /**
     * The link SignedLinkMiddleware verified for this request.
     *
     * @throws LogicException if the route doesn't use SignedLinkMiddleware
     */
    public static function fromRequest(ServerRequestInterface $request): self
    {
        return self::tryFromRequest($request)
            ?? throw new LogicException('Route is missing SignedLinkMiddleware');
    }

    public static function tryFromRequest(ServerRequestInterface $request): ?self
    {
        $link = $request->getAttribute(self::class);

        return $link instanceof self ? $link : null;
    }
}
