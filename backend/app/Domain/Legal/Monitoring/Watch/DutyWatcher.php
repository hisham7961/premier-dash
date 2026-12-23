<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Models\LegalObligation;

/** Duties whose period is over and whose standing is still open. */
final class DutyWatcher implements Watcher
{
    public const STILL_PENDING = 'a_duty_is_open_after_its_period_ended';

    public const NO_ANSWER = 'a_duty_cannot_be_judged';

    /** One matter for the company, however many duties of earlier periods it is about. */
    public const NOTHING_RECORDED = 'nothing_is_recorded_about_earlier_duties';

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
            $open->clone()->exceptUntold()->whereIn('compliance_status', $statuses)->pluck('id'),
        );
        $untold = LegalObligation::query()
            ->where('legal_entity_id', $at->entityId())
            ->where('lifecycle_state', '!=', LegalObligation::CLOSED)
            ->untold()->orderBy('period_end')->orderBy('id')->pluck('id');

        return (new Sightings)
            ->saw(new Sighting(
                self::STILL_PENDING,
                $of([LegalObligation::PENDING, LegalObligation::UNDER_REVIEW, LegalObligation::AT_RISK]),
                link: '/legal/status',
            ))
            ->saw(new Sighting(
                self::NO_ANSWER,
                $of([LegalObligation::UNKNOWN]),
                link: '/legal/status',
            ))
            ->saw(new Sighting(
                self::NOTHING_RECORDED,
                Sighting::records('legal_obligation', $untold),
                link: '/legal/status?due=nothing_recorded',
            ));
    }
}
