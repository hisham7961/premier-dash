<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Detectors;

use App\Domain\Notifications\Candidate;
use App\Domain\Notifications\DetectionWindow;
use App\Domain\Notifications\NotificationTypes;
use Carbon\CarbonImmutable;
use Closure;

/**
 * The legal work itself is in trouble: a job gave up, the queue is not moving, or the budget the
 * assistants work from is nearly gone.
 *
 * For whoever keeps the platform running, who may be granted no company at all. So it says which kind of
 * work and how often, and never whose. What is watched and from how many is declared in one list, and
 * this only passes on what that list says is over.
 */
final class LegalWorkDetector implements Detector
{
    /** @param  Closure(CarbonImmutable): list<array{key: string, about: string, count: int, limit: int, title: array{en: string, ar: string}, body: array{en: string, ar: string}}>  $trouble */
    public function __construct(private readonly Closure $trouble) {}

    public function type(): string
    {
        return NotificationTypes::LEGAL_WORK_HEALTH;
    }

    public function detect(DetectionWindow $window): iterable
    {
        foreach (($this->trouble)($window->now) as $one) {
            yield new Candidate(
                type: $this->type(),
                companyId: null,
                dedupeKey: 'legal_work:'.$one['key'],
                severity: 'danger',
                title: $one['title']['en'],
                titleAr: $one['title']['ar'],
                body: $one['body']['en'],
                bodyAr: $one['body']['ar'],
                data: ['about' => $one['about'], 'count' => $one['count'], 'limit' => $one['limit']],
                deepLink: '/admin/errors',
                ageExempt: true,
                announceOnFirstRun: true,
            );
        }
    }
}
