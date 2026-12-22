<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Risk\PenaltyExposure;
use App\Domain\Legal\Risk\RiskDisclosure;
use App\Models\LegalRisk;
use App\Models\LegalRiskEvidence;

/**
 * What an open risk might still cost, and what an authority has already set.
 *
 * The register's own engine works both out for each company: it takes one penalty where the law lets
 * only one of several apply, and leaves out what a model proposed. They are two figures. One is a
 * possibility and the other is owed.
 */
final readonly class PenaltiesInScope
{
    /** Every risk still open, however long ago somebody noticed it. */
    private const SINCE = '1900-01-01';

    public function __construct(private PenaltyExposure $exposure, private GroupMoney $group) {}

    /** @return array{possible: Metric, imposed: Metric, companies: array<int, array{possible: Metric, imposed: Metric}>} */
    public function of(TowerScope $scope): array
    {
        $disclosure = new RiskDisclosure(exposure: $scope->seesExposure, parties: false);
        $companies = [];

        foreach ($scope->everyone as $id => $entity) {
            $read = $this->exposure->for($entity, self::SINCE, $scope->dayOf($entity), $disclosure, $scope->placeId);

            $companies[(int) $id] = ['possible' => $read['potential'], 'imposed' => $read['imposed']];
        }

        $on = $scope->now->toDateString();
        $references = self::references($scope);

        return [
            'possible' => $this->group->of(
                $scope, array_map(static fn (array $one): Metric => $one['possible'], $companies),
                AmountState::POSSIBLE_PENALTY, $on, TowerWords::pair('penalties.basis'),
                // A company with no priced risk has nothing to add. One without a currency has an
                // amount nobody can state.
                [Unavailable::NOT_YET_MEASURED],
                ['references' => $references],
                [Unavailable::NOT_YET_MEASURED => 'penalties.none_priced'],
            ),
            'imposed' => $this->group->of(
                $scope, array_map(static fn (array $one): Metric => $one['imposed'], $companies),
                AmountState::IMPOSED, $on, null, [Unavailable::NOT_YET_MEASURED],
                ['references' => $references],
                [Unavailable::NOT_YET_MEASURED => 'penalties.none_imposed'],
            ),
            'companies' => $companies,
        ];
    }

    /** @return array<string, array<string, mixed>> */
    private static function references(TowerScope $scope): array
    {
        if (! $scope->seesExposure) {
            return References::of([
                References::JURISDICTIONS => array_keys($scope->places()),
                References::OBLIGATIONS => null, References::EVIDENCE => null, References::RULE_VERSIONS => null,
            ]);
        }

        $risks = $scope->narrow(LegalRisk::query()->whereIn('legal_entity_id', $scope->everybodysIds()))->stillOpen()->authoritative()
            ->where(static fn ($priced) => $priced->whereNotNull('penalty_amount')->orWhereNotNull('penalty_low'))
            ->orderByDesc('id')->get(['id', 'jurisdiction_id', 'legal_obligation_id', 'legal_rule_version_id', 'penalty_rule_version_id']);
        $ids = static fn (string ...$columns): array => array_values(array_filter(array_merge(
            ...array_map(static fn (string $column): array => $risks->pluck($column)->all(), $columns),
        )));

        return References::of([
            References::JURISDICTIONS => $ids('jurisdiction_id'),
            References::OBLIGATIONS => $ids('legal_obligation_id'),
            References::EVIDENCE => LegalRiskEvidence::query()->whereIn('legal_risk_id', $risks->modelKeys())->orderByDesc('id')->pluck('id')->all(),
            References::RULE_VERSIONS => $ids('legal_rule_version_id', 'penalty_rule_version_id'),
        ]);
    }
}
