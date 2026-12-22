<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Models\LegalDocument;
use App\Models\LegalEntityRegistration;
use Carbon\CarbonImmutable;

/** Licences, registrations and papers that end within the year, by the dates their records state. */
final class RenewalWatcher implements Watcher
{
    public const AHEAD = 'renewals_fall_due_this_year';

    public function subject(): string
    {
        return MonitoringSubjects::RENEWALS;
    }

    public function look(Look $at): Sightings
    {
        $within = static fn ($query, string $day) => $query
            ->whereDate($day, '>=', $at->today)
            ->whereDate($day, '<', CarbonImmutable::parse($at->today)->addYear()->toDateString())
            ->orderBy($day)
            ->orderBy('id')
            ->pluck('id');

        $registrations = $within(
            LegalEntityRegistration::query()->where('legal_entity_id', $at->entityId())->active(),
            'effective_to',
        );
        $papers = $within(
            LegalDocument::query()->where('legal_entity_id', $at->entityId())->current()->withAuthoritativeExpiry(),
            'expires_on',
        );

        return (new Sightings)->saw(new Sighting(
            self::AHEAD,
            [...Sighting::records('legal_entity_registration', $registrations), ...Sighting::records('legal_document', $papers)],
            link: '/legal/calendar',
            lasts: false,
        ));
    }
}
