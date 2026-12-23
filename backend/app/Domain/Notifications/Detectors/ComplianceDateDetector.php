<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use Carbon\CarbonImmutable;
use Closure;

/**
 * A date in a compliance register is near, or has passed: a permit, a visa, a trademark, a breach.
 *
 * What is due is worked out by the registers and handed in, already in words that name nobody. Whoever
 * was let into the entity is told of it. A company the entity is confirmed to be is only where the
 * notice is filed, so an entity that has none is watched like every other.
 */
final class ComplianceDateDetector implements Detector
{
    use ReadsVerifiedLinks;

    /** @param  Closure(CarbonImmutable): iterable<array{key: string, matter: string, asked_before: list<string>, holder: int|null, entity: int, days: int, title: string, title_ar: string, body: string, body_ar: string, link: string, data: array<string, mixed>, requires: string|null}>  $due */
    public function __construct(private readonly Closure $due) {}

    public function type(): string
    {
        return NotificationTypes::LEGAL_DEADLINE_APPROACHING;
    }

    public function detect(DetectionWindow $window): iterable
    {
        $companies = $this->companiesByEntity();

        foreach (($this->due)($window->now) as $date) {
            yield new Candidate(
                type: $this->type(),
                companyId: $companies[$date['entity']] ?? null,
                dedupeKey: $date['key'],
                severity: $date['days'] <= 7 ? 'danger' : 'warning',
                title: $date['title'],
                titleAr: $date['title_ar'],
                body: $date['body'],
                bodyAr: $date['body_ar'],
                data: $date['data'],
                deepLink: $date['link'],
                days: $date['days'],
                daysComparison: 'at_most',
                ageExempt: true,
                announceOnFirstRun: true,
                legalEntityId: $date['entity'],
                // A register only some may open is announced to them and to nobody else.
                alsoRequires: $date['requires'] === null ? [] : [$date['requires']],
                matter: $date['matter'],
                askedBefore: $date['asked_before'],
                firstTo: $date['holder'] === null ? [] : [$date['holder']],
            );
        }
    }
}
