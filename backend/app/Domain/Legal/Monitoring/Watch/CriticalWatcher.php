<?php

declare(strict_types=1);

namespace App\Domain\Legal\Monitoring\Watch;

use App\Domain\Legal\Risk\RiskVocabulary;
use App\Domain\Legal\Status\ConfirmedCritical;
use App\Models\LegalRisk;

/** What is confirmed and critical, and what is critical and still to be confirmed. */
final class CriticalWatcher implements Watcher
{
    public const CONFIRMED = 'something_critical_is_confirmed';

    public const POSSIBLE = 'something_critical_is_possible';

    public function __construct(private readonly ConfirmedCritical $critical) {}

    public function subject(): string
    {
        return MonitoringSubjects::CRITICAL_RISKS;
    }

    public function look(Look $at): Sightings
    {
        $confirmed = $this->critical->findings([$at->entityId()]);

        $possible = LegalRisk::query()
            ->where('legal_entity_id', $at->entityId())
            ->authoritative()
            ->stillOpen()
            ->where('severity', RiskVocabulary::CRITICAL)
            ->whereNotIn('determination', RiskVocabulary::SETTLED)
            ->orderBy('id')
            ->pluck('id');

        return (new Sightings)
            ->saw(new Sighting(
                self::CONFIRMED,
                array_map(
                    static fn (array $item): array => ['kind' => 'legal_'.$item['kind'], 'id' => $item['id']],
                    $confirmed['items'],
                ),
                link: $at->page('/legal/status'),
                howMany: $confirmed['count'],
            ))
            ->saw(new Sighting(self::POSSIBLE, Sighting::records('legal_risk', $possible), link: '/legal/risks'));
    }
}
