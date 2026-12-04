<?php

declare(strict_types=1);

namespace Tests\Support;

use SweetnLeo\Den\Security\SubjectKeys;

/**
 * Subject keys held in an array, so a test can add, change or remove them.
 */
final class ArraySubjectKeys implements SubjectKeys
{
    /**
     * @param array<string, string> $keys subject id => key
     */
    public function __construct(
        public array $keys = [],
    ) {
    }

    public function keyFor(string $subjectId): ?string
    {
        return $this->keys[$subjectId] ?? null;
    }
}
