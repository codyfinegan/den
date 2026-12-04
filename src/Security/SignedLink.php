<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Security;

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
}
