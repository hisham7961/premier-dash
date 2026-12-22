<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Models\LegalObligation;

/** Duties whose period is over and whose standing is still open. */
final class DutyWatcher implements Watcher
{
    public const STILL_PENDING = 'a_duty_is_open_after_its_period_ended';

    public const NO_ANSWER = 'a_duty_cannot_be_judged';

    public function subject(): string
    {
        return MonitoringSubjects::OBLIGATIONS;
    }

    public function look(Look $at): Sightings
    {
        $open = LegalObligation::query()
            ->where('legal_entity_id', $at->entityId())
            ->where('applicability', '!=', 'no')
            ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES)
            ->whereDate('period_end', '<', $at->today)
            ->orderBy('period_end')
            ->orderBy('id');

        $of = static fn (array $statuses): array => Sighting::records(
            'legal_obligation',
            $open->clone()->whereIn('compliance_status', $statuses)->pluck('id'),
        );

        return (new Sightings)
            ->saw(new Sighting(
                self::STILL_PENDING,
                $of([LegalObligation::PENDING, LegalObligation::UNDER_REVIEW, LegalObligation::AT_RISK]),
                link: $at->page('/legal/status'),
            ))
            ->saw(new Sighting(
                self::NO_ANSWER,
                $of([LegalObligation::UNKNOWN]),
                link: $at->page('/legal/status'),
            ));
    }
}
