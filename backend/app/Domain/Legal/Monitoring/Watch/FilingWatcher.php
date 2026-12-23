<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Models\LegalObligation;
use Carbon\CarbonImmutable;

/** What falls due once a year, seen together at the start of it. */
final class FilingWatcher implements Watcher
{
    public const AHEAD = 'annual_filings_fall_due_this_year';

    public const NO_DATE = 'an_annual_filing_has_no_date';

    public function subject(): string
    {
        return MonitoringSubjects::FILINGS;
    }

    public function look(Look $at): Sightings
    {
        $annual = LegalObligation::query()
            ->where('legal_entity_id', $at->entityId())
            ->where('recurrence', 'annual')
            // A limit measured over a year comes round once a year too, and nothing is filed for it.
            ->exceptToRegister()
            ->where('applicability', '!=', 'no')
            ->whereNotIn('lifecycle_state', LegalObligation::FILED_STATES)
            ->orderBy('due_on')
            ->orderBy('id');

        $ahead = $annual->clone()
            ->whereDate('due_on', '>=', $at->today)
            ->whereDate('due_on', '<', CarbonImmutable::parse($at->today)->addYear()->toDateString());

        return (new Sightings)
            ->saw(new Sighting(self::AHEAD, Sighting::records('legal_obligation', $ahead->pluck('id')), link: '/legal/calendar', lasts: false))
            ->saw(new Sighting(self::NO_DATE, Sighting::records('legal_obligation', $annual->clone()->exceptUntold()->whereNull('due_on')->pluck('id')), link: '/legal/status', lasts: false));
    }
}
