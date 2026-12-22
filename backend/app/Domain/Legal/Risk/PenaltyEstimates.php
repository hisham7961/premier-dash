<?php

declare(strict_types=1);

namespace App\Domain\Legal\Risk;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\EntityClock;
use App\Domain\Legal\Obligations\FactEvidence;
use App\Domain\Legal\Rules\LawOfAPlace;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RuleVerdict;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Money\Money;
use App\Models\LegalPenaltyEstimate;
use App\Models\LegalRisk;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * What the approved penalty rules say a breach could cost.
 *
 * The figure is asked of a rule version that was in force on the day of the breach and of nothing
 * else. A draft, a withdrawn text, another country's rule or one whose own condition the company
 * does not meet each refuse with the reason, because a figure from any of them would look exactly
 * like one from the law.
 *
 * What comes out is an estimate, and goes on the risk as one. A penalty an authority has imposed or
 * the business has agreed is a number somebody stated, and nothing here writes over it.
 */
final class PenaltyEstimates
{
    private const BASIS = 'What an approved rule charges for the days given. Nobody has imposed it.';

    private const BASIS_AR = 'ما تفرضه قاعدة معتمدة عن الأيام المذكورة، ولم يفرضه أحد.';

    /** What an estimate's working holds that is the company's own and not the law's. */
    private const WORKING = ['base', 'base_currency', 'late_from', 'late_until', 'days_late', 'times', 'periods', 'reached_the_cap'];

    public function __construct(
        private readonly LawOfAPlace $rules,
        private readonly RiskRegister $register,
    ) {}

    /**
     * Every penalty rule that governed on the day, with what each needs before it can be worked out.
     *
     * @return array{governed_on: string|null, governed_by: string|null, rules: list<array<string, mixed>>, contested: list<string>}
     */
    public function rulesFor(LegalRisk $risk, ?string $lateFrom = null): array
    {
        [$on, $why] = $this->dayOf($risk, $lateFrom);

        if ($risk->jurisdiction_id === null) {
            return ['governed_on' => null, 'governed_by' => null, 'rules' => [], 'contested' => []];
        }

        $found = $this->rules->governingOn((int) $risk->jurisdiction_id, $on->toDateString(), [RuleOutcome::PENALTY]);
        $rules = [];

        foreach ($found['governing'] as [$rule, $version]) {
            $version->loadMissing(['packVersion.pack', 'sourceVersions']);

            [$schedule, $problems] = PenaltySchedule::read(is_array($version->outcome) ? $version->outcome : []);
            $verdict = $this->ask($risk, $version, $on);

            $rules[] = [
                ...RuleCitation::of($rule, $version, (int) $risk->jurisdiction_id),
                'applies' => $verdict->answer,
                'waiting_for' => self::waitingFor($verdict, $version),
                'terms' => $schedule?->terms(),
                'needs' => $schedule === null ? null : [
                    'base' => $schedule->needsABase(),
                    'dates' => $schedule->needsDates(),
                    'times' => $schedule->needsACount(),
                ],
                'problems' => RiskProblems::explain($problems),
            ];
        }

        return [
            'governed_on' => $on->toDateString(),
            'governed_by' => $why,
            'rules' => $rules,
            'contested' => array_values(array_unique(array_map(
                static fn (array $row): string => (string) $row['rule_key'],
                $found['ambiguous'],
            ))),
        ];
    }

    /**
     * Work one rule out for one risk, keep it, and put the figure on the risk as an estimate.
     *
     * @param  array{late_from?: string|null, late_until?: string|null, times?: int|null, base_amount?: string|null, base_currency?: string|null}  $measures
     * @return array{0: LegalPenaltyEstimate|null, 1: list<string>}
     */
    public function estimate(LegalRisk $risk, int $versionId, array $measures, User $by): array
    {
        $standing = $this->standingProblems($risk);

        if ($standing !== []) {
            return [null, $standing];
        }

        $version = LegalRuleVersion::query()
            ->with(['rule', 'packVersion.pack', 'sourceVersions'])
            ->find($versionId);

        if (! $version instanceof LegalRuleVersion || ! $version->rule instanceof LegalRule) {
            return [null, ['unknown:legal_rule_version_id']];
        }

        [$on] = $this->dayOf($risk, $measures['late_from'] ?? null);
        $refused = $this->whyItCannotPrice($risk, $version, $on);

        if ($refused !== []) {
            return [null, $refused];
        }

        [$charged, $problems] = $this->workOut($version, $measures);

        if ($charged === null) {
            return [null, $problems];
        }

        return [DB::transaction(function () use ($risk, $version, $measures, $charged, $on, $by): LegalPenaltyEstimate {
            /** @var LegalPenaltyEstimate $estimate */
            $estimate = LegalPenaltyEstimate::query()->create([
                'legal_risk_id' => (int) $risk->id,
                'legal_entity_id' => (int) $risk->legal_entity_id,
                'legal_rule_version_id' => (int) $version->id,
                'governed_on' => $on->toDateString(),
                'late_from' => $charged['working']['late_from'],
                'late_until' => $charged['working']['late_until'],
                'times' => $charged['working']['times'],
                'base_amount' => $charged['working']['base'] === null ? null : (string) ($measures['base_amount'] ?? null),
                'base_currency' => $charged['working']['base_currency'],
                'low' => $charged['low']->toResponseString(),
                'high' => $charged['high']->toResponseString(),
                'currency' => $charged['low']->currency,
                'working' => $charged['working'],
                'method_version' => PenaltySchedule::METHOD,
                'recorded_at' => CarbonImmutable::now(),
                'recorded_by' => $by->id,
            ]);

            $this->register->priceFrom($risk, $estimate, $version, $by);

            return $estimate;
        }), []];
    }

    /**
     * Every estimate made for this risk, newest first, each worked out again from the rule it names.
     *
     * @return list<array{estimate: LegalPenaltyEstimate, reproduces: bool|null}>
     */
    public function historyOf(LegalRisk $risk): array
    {
        return LegalPenaltyEstimate::query()
            ->where('legal_risk_id', $risk->id)
            ->with(['ruleVersion.rule', 'ruleVersion.packVersion.pack', 'ruleVersion.sourceVersions', 'recorder:id,name'])
            ->orderByDesc('id')
            ->get()
            ->map(fn (LegalPenaltyEstimate $estimate): array => [
                'estimate' => $estimate,
                'reproduces' => $this->reproduces($estimate),
            ])
            ->all();
    }

    /**
     * What one estimate came to and what it was worked out from, for a reader who may see amounts.
     *
     * @return array<string, mixed>
     */
    public static function figures(LegalPenaltyEstimate $estimate): array
    {
        $working = is_array($estimate->working) ? $estimate->working : [];
        $currency = (string) $estimate->currency;

        [$low, $high] = [Money::of((string) $estimate->low, $currency), Money::of((string) $estimate->high, $currency)];
        $isRange = $low->compareTo($high) !== 0;

        return [
            'figure' => $isRange
                ? Metric::range($low, $high, self::BASIS, [], self::BASIS_AR)
                : Metric::estimated($low, self::BASIS, [], self::BASIS_AR),
            'base_figure' => filled($working['base'] ?? null)
                ? Metric::ok(Money::of((string) $working['base'], (string) $working['base_currency']))
                : null,
            'low' => $low->toResponseString(),
            'high' => $high->toResponseString(),
            'is_range' => $isRange,
            'currency' => $currency,
            ...array_replace(array_fill_keys(self::WORKING, null), Arr::only($working, self::WORKING)),
        ];
    }

    /**
     * Whether the version this names, asked the same thing today, gives the same figure.
     *
     * Null where the way a schedule is read has changed since. That is a difference in this
     * platform's arithmetic and not in the law, and calling it either answer would be wrong.
     */
    public function reproduces(LegalPenaltyEstimate $estimate): ?bool
    {
        if ((string) $estimate->method_version !== PenaltySchedule::METHOD || $estimate->ruleVersion === null) {
            return null;
        }

        [$again] = $this->workOut($estimate->ruleVersion, [
            'late_from' => $estimate->late_from?->toDateString(),
            'late_until' => $estimate->late_until?->toDateString(),
            'times' => $estimate->times,
            'base_amount' => $estimate->base_amount === null ? null : (string) $estimate->base_amount,
            'base_currency' => $estimate->base_currency,
        ]);

        return $again !== null
            && $again['low']->compareTo(Money::of((string) $estimate->low, (string) $estimate->currency)) === 0
            && $again['high']->compareTo(Money::of((string) $estimate->high, (string) $estimate->currency)) === 0;
    }

    /**
     * The day whose law prices this breach, and what makes it that day.
     *
     * @return array{0: CarbonImmutable, 1: string}
     */
    public function dayOf(LegalRisk $risk, ?string $lateFrom): array
    {
        if ($lateFrom !== null && $lateFrom !== '') {
            return [CarbonImmutable::parse($lateFrom), 'the_date_it_was_due'];
        }

        $due = $risk->obligation?->due_on;

        if ($due !== null) {
            return [CarbonImmutable::parse($due->toDateString()), 'the_duty_it_breaches'];
        }

        return $risk->detected_on === null
            ? [(new EntityClock)->date($risk->loadMissing('legalEntity')->legalEntity), 'today']
            : [CarbonImmutable::parse($risk->detected_on->toDateString()), 'the_day_it_was_found'];
    }

    /** @return list<string> */
    private function standingProblems(LegalRisk $risk): array
    {
        return [
            ...($risk->isClosed() ? ['the_risk_is_closed'] : []),
            ...($risk->jurisdiction_id === null ? ['a_penalty_needs_a_jurisdiction'] : []),
            ...(in_array((string) $risk->penalty_basis, [RiskVocabulary::IMPOSED, RiskVocabulary::AGREED], true)
                ? ['a_stated_penalty_is_not_estimated']
                : []),
        ];
    }

    /** @return list<string> */
    private function whyItCannotPrice(LegalRisk $risk, LegalRuleVersion $version, CarbonImmutable $on): array
    {
        $rule = $version->rule;

        if ((string) $rule?->kind !== RuleOutcome::PENALTY) {
            return ['not_a_penalty_rule'];
        }

        if (! in_array((string) $version->status, [LegalRuleVersion::ACTIVE, LegalRuleVersion::SUPERSEDED], true)) {
            // Named, because "cannot be used" would leave the reader wondering whether the law was
            // wrong or merely unread. It was never approved, and approving it is somebody's job.
            return ['not_an_approved_rule:'.$version->status];
        }

        $found = $this->rules->governingOn((int) $risk->jurisdiction_id, $on->toDateString(), [RuleOutcome::PENALTY]);

        foreach ($found['ambiguous'] as $contested) {
            if (in_array((int) $version->id, array_map(intval(...), $contested['version_ids']), true)) {
                return ['two_versions_claim_the_day'];
            }
        }

        $governs = array_filter(
            $found['governing'],
            static fn (array $pair): bool => (int) $pair[1]->id === (int) $version->id,
        );

        if ($governs === []) {
            return [in_array((int) $version->packVersion?->pack?->jurisdiction_id, LawOfAPlace::reaching((int) $risk->jurisdiction_id), true)
                ? 'not_in_force_on:'.$on->toDateString()
                : 'another_jurisdictions_rule'];
        }

        return $this->ask($risk, $version, $on)->isNo() ? ['this_rule_does_not_apply'] : [];
    }

    /**
     * @param  array<string, mixed>  $measures
     * @return array{0: array{low: Money, high: Money, working: array<string, mixed>}|null, 1: list<string>}
     */
    private function workOut(LegalRuleVersion $version, array $measures): array
    {
        [$schedule, $problems] = PenaltySchedule::read(is_array($version->outcome) ? $version->outcome : []);

        if ($schedule === null) {
            return [null, $problems];
        }

        $date = static fn (mixed $value): ?CarbonImmutable => blank($value) ? null : CarbonImmutable::parse((string) $value)->startOfDay();
        $given = blank($measures['base_amount'] ?? null) ? null : (string) $measures['base_amount'];

        if ($given !== null && $schedule->needsABase() && blank($measures['base_currency'] ?? null)) {
            return [null, ['missing:base_currency']];
        }

        // Only what the rule asks for is kept. An amount typed beside a rule that charges by the day
        // would otherwise sit on the record as though it had been used.
        return $schedule->charge(
            $given === null || ! $schedule->needsABase() ? null : Money::of($given, (string) $measures['base_currency']),
            $schedule->needsDates() ? $date($measures['late_from'] ?? null) : null,
            $schedule->needsDates() ? $date($measures['late_until'] ?? null) : null,
            $schedule->needsACount() && isset($measures['times']) ? (int) $measures['times'] : null,
        );
    }

    private function ask(LegalRisk $risk, LegalRuleVersion $version, CarbonImmutable $on): RuleVerdict
    {
        $entity = $risk->legalEntity;

        if ($entity === null) {
            return RuleVerdict::couldNotBeEvaluated();
        }

        [$evidence] = FactEvidence::gather($entity, is_array($version->inputs) ? $version->inputs : [], $on);

        try {
            return $version->evaluate($evidence);
        } catch (Throwable) {
            return RuleVerdict::couldNotBeEvaluated();
        }
    }

    /**
     * What a rule turns on that nobody has recorded, by name and never by value.
     *
     * @return list<array{input: string, label: string, label_ar: string}>
     */
    public static function waitingFor(RuleVerdict $verdict, LegalRuleVersion $version): array
    {
        $declared = is_array($version->inputs) ? $version->inputs : [];

        return $verdict->isUnknown() ? array_values(array_map(static function (string $input) use ($declared): array {
            [$en, $ar] = SuppositionName::called($input, is_array($declared[$input] ?? null) ? $declared[$input] : []);

            return ['input' => $input, 'label' => $en, 'label_ar' => $ar];
        }, $verdict->missing)) : [];
    }
}
