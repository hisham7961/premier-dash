<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

/**
 * What the compliance centre has to say to the notification service.
 *
 * The two modules do not know each other: a notice engine that could read the legal records would
 * have to be trusted with them, and a calendar that wrote notices would be a second alerting path.
 * So the engine asks through this, and the answer is composed where both are visible.
 */
interface LegalNotices
{
    /**
     * Everything of one type that is worth saying now, one candidate per event and lead time.
     *
     * @return iterable<Candidate>
     */
    public function candidates(string $type, DetectionWindow $window): iterable;

    /**
     * Whether the matter behind an unanswered notice is still open.
     *
     * Asked before anybody is told a second time. A return filed yesterday, by a person who did
     * not think to press a button on the notice, is not something to escalate.
     *
     * @param  array<string, mixed>  $data  what the notice carried
     */
    public function stillStands(string $type, ?int $legalEntityId, array $data): bool;
}
