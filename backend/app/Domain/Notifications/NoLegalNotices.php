<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/** An installation with no compliance centre behind the bell: nothing to say, nothing to escalate. */
final class NoLegalNotices implements LegalNotices
{
    public function candidates(string $type, DetectionWindow $window): iterable
    {
        return [];
    }

    public function stillStands(string $type, ?int $legalEntityId, array $data): bool
    {
        return false;
    }
}
