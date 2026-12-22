<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tower;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\RecordPage;
use App\Domain\Legal\Risk\RiskMoney;
use App\Models\LegalCase;
use App\Models\LegalCaseRisk;
use App\Models\LegalRisk;

/**
 * The cases still open: what each is, where, how far it has got, what comes next and what it may cost.
 *
 * What a case is called and who the other side is belong to its own page, which asks for a permission
 * of its own. An exposure nobody recorded is unknown and never nought.
 */
final class CasesInScope
{
    /** @return array{figure: Metric, companies: array<int, array{open: int, late: int, undated: int}>} */
    public function of(TowerScope $scope): array
    {
        $companies = array_fill_keys($scope->everybodysIds(), ['open' => 0, 'late' => 0, 'undated' => 0]);
        $recorded = $scope->narrow(LegalCase::query()->authoritative()->whereIn('legal_entity_id', $scope->everybodysIds()));

        if (! $recorded->clone()->exists()) {
            [$en, $ar] = TowerWords::pair('cases.none_on_record');

            return ['figure' => Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, $en, ['cases' => []], $ar), 'companies' => $companies];
        }

        $rows = $this->everyOpen($scope);

        foreach ($rows as $row) {
            $id = $row['company']['id'];
            $companies[$id]['open']++;
            $companies[$id]['late'] += $row['is_late'] ? 1 : 0;
            $companies[$id]['undated'] += $row['next_on'] === null ? 1 : 0;
        }

        return ['figure' => Metric::ok(count($rows), [
            'late' => array_sum(array_column($companies, 'late')),
            'without_a_next_date' => array_sum(array_column($companies, 'undated')),
            'closed' => $recorded->clone()->count() - count($rows),
            'cases' => array_map(
                static fn (array $row): array => array_diff_key($row, ['risk_ids' => 1, 'duty_ids' => 1, 'rule_version_ids' => 1]),
                array_slice($rows, 0, References::CAP),
            ),
            'cases_are_capped_at' => References::CAP,
            'references' => References::of([
                References::JURISDICTIONS => array_values(array_filter(array_column(array_column($rows, 'place'), 'id'))),
                References::OBLIGATIONS => array_merge(...array_column($rows, 'duty_ids') ?: [[]]),
                References::RULE_VERSIONS => array_merge(...array_column($rows, 'rule_version_ids') ?: [[]]),
            ]),
        ]), 'companies' => $companies];
    }

    /**
     * Every one that is open, the soonest to act on first.
     *
     * @return list<array<string, mixed>>
     */
    public function everyOpen(TowerScope $scope): array
    {
        return $scope->narrow(LegalCase::query()->authoritative()->whereIn('legal_entity_id', $scope->everybodysIds()))
            ->stillOpen()
            ->with(['jurisdiction', 'riskLinks.risk'])
            ->orderByRaw('coalesce(action_deadline, hearing_on) asc nulls last')
            ->orderBy('id')
            ->get()
            ->map(static function (LegalCase $case) use ($scope): array {
                $entity = $scope->everyone[(int) $case->legal_entity_id];
                $today = $scope->dayOf($entity);
                [$next, $is] = self::next($case, $today);

                return [
                    'id' => (int) $case->id,
                    'type' => (string) $case->type,
                    'stage' => (string) $case->stage,
                    'forum' => (string) $case->forum,
                    'place' => TowerScope::placed($case->jurisdiction),
                    'next_on' => $next,
                    'next_is' => $is,
                    'is_late' => $next !== null && $next < $today,
                    'exposure' => self::exposure($case, $scope),
                    'company' => TowerScope::named($entity),
                    'link' => (string) RecordPage::of(RecordPage::about($case), (int) $entity->id),
                    'risk_ids' => $case->riskLinks->pluck('legal_risk_id')->map(intval(...))->all(),
                    'duty_ids' => $case->riskLinks->pluck('risk.legal_obligation_id')->filter()->map(intval(...))->values()->all(),
                    'rule_version_ids' => $case->riskLinks->pluck('risk.legal_rule_version_id')->filter()->map(intval(...))->values()->all(),
                ];
            })->all();
    }

    /**
     * What has to happen next: the answer that is due, or the hearing. A day that has gone by is
     * still what comes next for an answer nobody gave, and is not for a hearing that was held.
     *
     * @return array{0: ?string, 1: ?string}
     */
    private static function next(LegalCase $case, string $today): array
    {
        $hearing = $case->hearing_on?->toDateString();
        $dates = array_filter([
            'answer' => $case->action_deadline?->toDateString(),
            'hearing' => $hearing !== null && $hearing >= $today ? $hearing : null,
        ]);

        if ($dates === []) {
            return [null, null];
        }

        asort($dates);

        return [reset($dates), array_key_first($dates)];
    }

    /**
     * What the risks behind it may cost, each its own amount: two of them may be alternatives, and
     * which one applies is for the register to say.
     *
     * @return list<Metric>
     */
    private static function exposure(LegalCase $case, TowerScope $scope): array
    {
        if (! $scope->seesExposure) {
            [$en, $ar] = TowerWords::pair('money.not_permitted');

            return [Metric::unavailable(Unavailable::NOT_PERMITTED, $en, [], $ar)];
        }

        $risks = $case->riskLinks->map(static fn (LegalCaseRisk $link): ?LegalRisk => $link->risk)
            ->filter(static fn (?LegalRisk $risk): bool => $risk !== null && ! $risk->isProposal());

        $priced = $risks->filter(static fn (LegalRisk $risk): bool => $risk->hasPenalty());

        if ($priced->isEmpty()) {
            [$en, $ar] = TowerWords::pair('cases.no_exposure');

            return [Metric::unavailable(Unavailable::NOBODY_RECORDED_IT, $en, [], $ar)];
        }

        return $priced->map(static fn (LegalRisk $risk): Metric => RiskMoney::penalty($risk)
            ->withMeta(AmountState::said($risk->isImposedPenalty() ? AmountState::IMPOSED : AmountState::POSSIBLE_PENALTY)))
            ->values()->all();
    }
}
