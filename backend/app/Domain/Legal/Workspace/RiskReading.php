<?php

declare(strict_types=1);

namespace App\Domain\Legal\Workspace;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Risk\PenaltyExposure;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Domain\Legal\Risk\RiskMoney;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\LegalEntity;
use App\Models\LegalRisk;
use Carbon\CarbonImmutable;

/**
 * What an entity is exposed to, with what may be charged kept apart from what was.
 *
 * The register's own open rows and the exposure the risk page shows. The two amounts are never added,
 * because one of them is an estimate and the other is a debt. A risk is told by its number and the
 * rule behind it: its title is what somebody typed, and it may name a person.
 */
final readonly class RiskReading
{
    public function __construct(private PenaltyExposure $exposure, private EntityClock $clock) {}

    /**
     * @return array{
     *     as_of: string,
     *     from: string,
     *     to: string,
     *     risks: list<array{risk: LegalRisk, potential: ?Metric, imposed: ?Metric}>,
     *     proposals: int,
     *     exposure: array<string, mixed>,
     *     may_read_amounts: bool,
     * }
     */
    public function of(LegalEntity $entity, RiskDisclosure $disclosure): array
    {
        $today = $this->clock->today($entity)->toDateString();
        $from = CarbonImmutable::parse($today)->startOfYear()->toDateString();
        $open = static fn () => LegalRisk::query()
            ->where('legal_entity_id', $entity->id)
            ->whereNotIn('remediation_state', RiskVocabulary::CLOSED_STATES);

        $risks = $open()->authoritative()
            ->with(['jurisdiction:id,name,name_ar', 'ruleVersion.rule', 'penaltyRuleVersion.rule'])
            ->orderByDesc('detected_on')->orderByDesc('id')
            ->get()
            ->sortBy(static fn (LegalRisk $risk): int => array_search($risk->severity, RiskVocabulary::SEVERITIES, true))
            ->map(static function (LegalRisk $risk) use ($disclosure): array {
                $amount = $disclosure->exposure ? RiskMoney::penalty($risk) : null;
                $imposed = $risk->isImposedPenalty();

                return ['risk' => $risk, 'potential' => $imposed ? null : $amount, 'imposed' => $imposed ? $amount : null];
            });

        return [
            'as_of' => $today,
            'from' => $from,
            'to' => $today,
            'risks' => array_values($risks->all()),
            // What a model put forward and nobody has read. Counted, and never listed as a risk.
            'proposals' => $open()->proposals()->count(),
            'exposure' => $this->exposure->for($entity, $from, $today, $disclosure),
            'may_read_amounts' => $disclosure->exposure,
        ];
    }
}
