<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Legal\Obligations\EntityVerdict;
use App\Domain\Legal\Rules\RuleExpression;
use App\Domain\Legal\Rules\RuleOutcome;
use App\Domain\Legal\Rules\RulesInForce;
use App\Models\Jurisdiction;
use App\Models\LegalEntity;
use App\Models\LegalRule;
use App\Models\LegalRuleVersion;
use Carbon\CarbonImmutable;

/**
 * Which kinds of cost the approved rules let an entity's tax on profit be reduced by, day by day.
 *
 * A rule is read for the days it governed, replaced versions included, so a year whose law has
 * since changed is answered by the law it had. The rules of the place are read with those of
 * everything the place is part of.
 *
 * A rule with a condition is asked month by month, by what was on record on the last day of each.
 * An entity that came under a rule in June has no cost of January put forward by it.
 *
 * What nobody can settle is named and never applied: two versions that claim one day, a condition
 * that turns on what nobody recorded.
 */
final readonly class DeductibleCostsInForce
{
    public function __construct(private RulesInForce $rules = new RulesInForce) {}

    /** @return array{costs: list<DeductibleCost>, not_settled: list<LegalRule>} */
    public function during(LegalEntity $entity, string $from, string $to): array
    {
        /** @var array<int, array{0: LegalRule, 1: LegalRuleVersion, 2: non-empty-list<array{0: string, 1: string}>}> $covering */
        $covering = [];
        $notSettled = [];

        foreach ($this->placesOf($entity) as $place) {
            foreach ($this->rules->stretchesOf((int) $place->id, $from, $to, [RuleOutcome::DEDUCTIBLE_COST]) as $stretch) {
                foreach ($stretch['ambiguous'] as $clash) {
                    $notSettled[] = $clash['rule_id'];
                }

                foreach ($stretch['governing'] as [$rule, $version]) {
                    foreach (self::askedOver($version, $stretch['from'], $stretch['to']) as $days) {
                        $verdict = EntityVerdict::of($entity, $version, $days[1]);

                        if ($verdict->isNo()) {
                            continue;
                        }

                        if (! $verdict->isYes() || RuleOutcome::problemsWith(RuleOutcome::DEDUCTIBLE_COST, $version->outcome) !== []) {
                            $notSettled[] = (int) $rule->id;

                            continue;
                        }

                        $covering[(int) $version->id] = [$rule, $version, self::joined($covering[(int) $version->id][2] ?? [], $days)];
                    }
                }
            }
        }

        return [
            'costs' => array_map(self::stated(...), array_values($covering)),
            'not_settled' => LegalRule::query()->whereKey(array_unique($notSettled))->orderBy('id')->get()->all(),
        ];
    }

    /** @return list<Jurisdiction> */
    private function placesOf(LegalEntity $entity): array
    {
        return $entity->jurisdiction?->lineage() ?? [];
    }

    /**
     * The stretches one answer each is good for. A rule that asks nothing has one answer.
     *
     * @return non-empty-list<array{0: string, 1: string}>
     */
    private static function askedOver(LegalRuleVersion $version, string $from, string $to): array
    {
        if (RuleExpression::inputsRead($version->expression) === []) {
            return [[$from, $to]];
        }

        $months = [];

        for ($first = CarbonImmutable::parse($from); $first->toDateString() <= $to; $first = $first->startOfMonth()->addMonth()) {
            $months[] = [$first->toDateString(), min($first->endOfMonth()->toDateString(), $to)];
        }

        return $months;
    }

    /**
     * @param  list<array{0: string, 1: string}>  $held  in order
     * @param  array{0: string, 1: string}  $next  later than all of them
     * @return non-empty-list<array{0: string, 1: string}>
     */
    private static function joined(array $held, array $next): array
    {
        $last = array_key_last($held);

        if ($last !== null && CarbonImmutable::parse($held[$last][1])->addDay()->toDateString() === $next[0]) {
            $held[$last][1] = $next[1];

            return $held;
        }

        return [...$held, $next];
    }

    /** @param  array{0: LegalRule, 1: LegalRuleVersion, 2: non-empty-list<array{0: string, 1: string}>}  $covering */
    private static function stated(array $covering): DeductibleCost
    {
        [$rule, $version, $days] = $covering;
        $outcome = (array) $version->outcome;

        return new DeductibleCost(
            ruleVersionId: (int) $version->id,
            cost: (string) $outcome['scope'],
            title: ['en' => $rule->titleIn('en'), 'ar' => $rule->titleIn('ar')],
            evidence: ['en' => (string) $outcome['evidence'], 'ar' => (string) $outcome['evidence_ar']],
            restriction: isset($outcome['restriction'])
                ? ['en' => (string) $outcome['restriction'], 'ar' => (string) $outcome['restriction_ar']]
                : null,
            days: $days,
        );
    }
}
