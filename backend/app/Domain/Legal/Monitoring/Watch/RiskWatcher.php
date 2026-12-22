<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Models\LegalRisk;

/** The risks nobody has closed, put in front of somebody once a quarter whatever their size. */
final class RiskWatcher implements Watcher
{
    public const OPEN = 'risks_are_still_open';

    public function subject(): string
    {
        return MonitoringSubjects::RISK;
    }

    public function look(Look $at): Sightings
    {
        $open = LegalRisk::query()
            ->where('legal_entity_id', $at->entityId())
            ->authoritative()
            ->stillOpen()
            ->orderBy('id')
            ->pluck('id');

        return (new Sightings)->saw(new Sighting(
            self::OPEN,
            Sighting::records('legal_risk', $open),
            link: '/legal/risks',
            lasts: false,
        ));
    }
}
