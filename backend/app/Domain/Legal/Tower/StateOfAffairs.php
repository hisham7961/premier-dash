<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Governance\GovernanceActKind;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\LegalGovernanceAct;
use App\Models\LegalGovernanceActRegistration;
use App\Models\LegalRisk;

/**
 * How well the legal affairs of these companies are looked after: what is done in time and what is
 * left lying.
 *
 * Not the share of duties met, which asks whether the law was obeyed. A company can have met every
 * duty and still have an expired licence, a decision nobody registered and a case nobody answered.
 *
 * Every input is a count off a register. None of them is another score, so nothing is counted once
 * here and again inside something this rests on. A confirmed breach is shown above this whatever it
 * comes to.
 */
final class StateOfAffairs
{
    public const DUTIES = 'dated_duties_in_time';

    public const RISKS = 'serious_risks_settled';

    public const LICENCES = 'licences_in_date';

    public const DECISIONS = 'decisions_registered';

    public const CASES = 'open_cases_in_time';

    /** Out of ten. What an authority can act on weighs most. */
    public const WEIGHTS = [self::DUTIES => 3, self::RISKS => 3, self::LICENCES => 2, self::DECISIONS => 1, self::CASES => 1];

    /** Where each is put right. */
    private const PAGES = [
        self::DUTIES => '/legal/status', self::RISKS => '/legal/risks', self::LICENCES => '/legal/entities/:id',
        self::DECISIONS => '/legal/governance', self::CASES => '/legal/cases',
    ];

    /**
     * @param  array<int, array<string, mixed>>  $licences  as {@see LicencesInScope} counted them
     * @param  array<int, array{open: int, late: int, undated: int}>  $cases  as {@see CasesInScope} counted them
     * @param  array<string, list<int>>  $off  the companies a part is turned off for, by what it is read from here
     * @return array{figure: Metric, companies: array<int, Metric>}
     */
    public function of(TowerScope $scope, DutiesInScope $duties, array $licences, array $cases, array $off = []): array
    {
        $ids = $scope->everybodysIds();
        $dated = static fn (object $duty): bool => $duty->applicability === 'yes' && $duty->due_on !== null;
        $undecided = static fn (object $duty): bool => $duty->applicability === 'unknown';
        [$serious, $settled] = self::risks($scope->without($off[self::RISKS] ?? []));
        // A decision is the company's own, wherever it was registered.
        $decisions = self::decisions($scope->without($off[self::DECISIONS] ?? [])->ids());
        $companies = [];

        foreach ($ids as $id) {
            $case = $cases[$id] ?? ['open' => 0, 'late' => 0, 'undated' => 0];
            $companies[$id] = [
                self::input(
                    self::DUTIES,
                    $duties->count($dated, $id) - $duties->count($duties->isLate(...), $id),
                    $duties->count($dated, $id),
                    $duties->count($undecided, $id),
                ),
                self::input(self::RISKS, $settled[$id] ?? 0, $serious[$id] ?? 0),
                self::input(
                    self::LICENCES,
                    $licences[$id]['on_record'] - $licences[$id]['not_recorded'] - $licences[$id]['expired'],
                    $licences[$id]['on_record'] - $licences[$id]['not_recorded'],
                    $licences[$id]['not_recorded'],
                ),
                self::input(self::DECISIONS, $decisions[$id]['registered'] ?? 0, $decisions[$id]['required'] ?? 0, $decisions[$id]['unknown'] ?? 0),
                self::input(
                    self::CASES,
                    $case['open'] - $case['undated'] - $case['late'],
                    $case['open'] - $case['undated'],
                    $case['undated'],
                ),
            ];
        }

        return [
            'figure' => Scorecard::of(Scorecard::added($companies), 'affairs', [
                'pages' => array_map(static fn (string $page): string => str_replace('/:id', '', $page), self::pages($licences)),
                'references' => $duties->referencesOf($duties->isLate(...)),
            ]),
            'companies' => array_combine(array_keys($companies), array_map(
                static fn (int $id, array $inputs): Metric => Scorecard::of($inputs, 'affairs', [
                    'pages' => array_map(static fn (string $page): string => (string) RecordPage::of(str_replace(':id', (string) $id, $page), $id), self::pages([$licences[$id]])),
                ], worded: false),
                array_keys($companies),
                $companies,
            )),
        ];
    }

    /**
     * Where each is put right for some companies. Where only what their products are sold under has run
     * out, that is not on the page of a company.
     *
     * @param  array<int, array<string, mixed>>  $licences
     * @return array<string, string>
     */
    private static function pages(array $licences): array
    {
        $expired = static fn (string $whose): int => array_sum(array_column(array_column($licences, $whose), 'expired'));

        return $expired('own') === 0 && $expired('of_products') > 0 ? [...self::PAGES, self::LICENCES => '/legal/products'] : self::PAGES;
    }

    /** @return array{id: string, weight: int, met: int, of: int, unknown: int} */
    private static function input(string $id, int $met, int $of, int $unknown = 0): array
    {
        return ['id' => $id, 'weight' => self::WEIGHTS[$id], 'met' => $met, 'of' => $of, 'unknown' => $unknown];
    }

    /**
     * High and critical risks somebody stands behind, and those of them that were put right or
     * accepted. One taken back was never a risk.
     *
     * @return array{0: array<int, int>, 1: array<int, int>}
     */
    private static function risks(TowerScope $scope): array
    {
        $serious = $scope->narrow(LegalRisk::query()->authoritative()->whereIn('legal_entity_id', $scope->everybodysIds()))
            ->whereIn('severity', [RiskVocabulary::CRITICAL, RiskVocabulary::HIGH])
            ->where('remediation_state', '<>', RiskVocabulary::WITHDRAWN);
        $count = static fn ($risks): array => $risks->groupBy('legal_entity_id')
            ->selectRaw('legal_entity_id, count(*) as risks')->pluck('risks', 'legal_entity_id')->map(static fn ($n): int => (int) $n)->all();

        return [$count($serious->clone()), $count($serious->clone()->whereIn('remediation_state', RiskVocabulary::CLOSED_STATES))];
    }

    /**
     * Of the decisions the law wants registered, how many are. One nobody has said it of is not known.
     *
     * @param  list<int>  $ids
     * @return array<int, array{required: int, registered: int, unknown: int}>
     */
    private static function decisions(array $ids): array
    {
        $acts = LegalGovernanceAct::query()->whereIn('legal_entity_id', $ids)
            ->where('record_state', LegalGovernanceAct::RECORDED)->get(['id', 'legal_entity_id', 'kind']);
        $said = LegalGovernanceActRegistration::query()->whereIn('legal_governance_act_id', $acts->modelKeys())
            ->whereNull('withdrawn_at')->get(['id', 'legal_governance_act_id', 'legal_entity_id', 'requirement', 'outcome', 'withdrawn_at'])
            ->groupBy('legal_governance_act_id');
        $counts = [];

        foreach ($acts as $act) {
            $rows = $said->get($act->id) ?? collect();
            $registered = $rows->contains(static fn (LegalGovernanceActRegistration $row): bool => $row->isStanding());
            $requirement = match (true) {
                $rows->contains('requirement', GovernanceActKind::REGISTRATION_REQUIRED) || $registered => GovernanceActKind::REGISTRATION_REQUIRED,
                $rows->contains('requirement', GovernanceActKind::REGISTRATION_NOT_REQUIRED) => GovernanceActKind::REGISTRATION_NOT_REQUIRED,
                $rows->isEmpty() => GovernanceActKind::defaultRequirement((string) $act->kind),
                default => GovernanceActKind::REGISTRATION_UNKNOWN,
            };

            if ($requirement === GovernanceActKind::REGISTRATION_NOT_REQUIRED) {
                continue;
            }

            $id = (int) $act->legal_entity_id;
            $counts[$id] ??= ['required' => 0, 'registered' => 0, 'unknown' => 0];
            $counts[$id][$requirement === GovernanceActKind::REGISTRATION_REQUIRED ? 'required' : 'unknown']++;
            $counts[$id]['registered'] += $registered ? 1 : 0;
        }

        return $counts;
    }
}
