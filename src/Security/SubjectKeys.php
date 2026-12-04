<?php

declare(strict_types=1);

namespace SweetnLeo\Den\Security;

/**
 * Looks up the current key for a signed-link subject (usually a user).
 *
 * The app implements and binds this. Changing a subject's key revokes every
 * link signed for that subject, and only theirs.
 */
interface SubjectKeys
{
    /**
     * The subject's current key, or null if the subject is unknown or has none.
     */
    public function keyFor(string $subjectId): ?string;
}
