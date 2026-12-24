<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use Brick\Math\BigDecimal;

/**
 * What follows from the options side by side, or why nothing does.
 *
 * One is recommended only where it can be defended: nothing stands in its way, what it earns, whether the cash
 * covers it and the law of its countries are known, enough of the weights is known, no other could come before
 * it by what is not known of these three, and it leads the next one by more than a hair. Everything else is told
 * as "no recommendation can be defended yet", with what is missing.
 */
final readonly class Recommendation
{
    /** So many points ahead of the next, or the order is a matter of taste. */
    public const LEAST_LEAD = '5';

    /** Without these nothing is recommended, whatever they weigh. */
    private const HAS_TO_BE_KNOWN = [Criteria::LAW => 'law_is_open', Criteria::MONEY => 'money_is_open', Criteria::CASH => 'cash_is_open'];

    /**
     * @param  list<array<string, mixed>>  $matrix
     * @param  list<array<string, mixed>>  $sensitivity
     * @param  list<Said>  $why
     * @param  list<array{part: string, option: string|null, said: Said}>  $gaps
     * @param  list<string>  $restsOn
     */
    private function __construct(
        public ?string $option,
        public array $matrix,
        public array $sensitivity,
        public array $why,
        public array $gaps,
        public Confidence $confidence,
        public array $restsOn,
    ) {}

    /**
     * @param  list<Weighed>  $options
     * @param  bool  $isLessSure  recommendations of this kind were found wrong often enough
     */
    public static function from(array $options, ScoreModel $by, int $version, Packet $packet, bool $isLessSure = false): self
    {
        $matrix = $totals = $gaps = [];

        foreach ($options as $one) {
            $score = $one->score($by, $version);
            $matrix[] = [
                'key' => $one->key, 'name' => $one->name, 'is_nothing' => $one->isNothing, 'marks' => array_map(static fn (Mark $mark): array => $mark->toKept(), $one->marks),
                'score' => $score->value, 'coverage' => $score->coverage, 'lowest' => $one->ifUnknownWere('0', $by, $version), 'highest' => $one->ifUnknownWere('100', $by, $version),
                'blockers' => Said::allToKept($one->blockers()),
            ];

            foreach ($one->marks as $criterion => $mark) {
                if ($mark->value === null) {
                    $gaps[] = ['part' => $criterion, 'option' => $one->key, 'said' => $mark->why];
                }
            }

            if ($score->value !== null && $one->blockers() === []) {
                $totals[$one->key] = $score->value;
            }
        }

        foreach ($packet->missing as $one) {
            $gaps[] = ['part' => $one['part'], 'option' => null, 'said' => $one['said']];
        }

        $rests = array_values(array_unique(array_merge([], ...array_map(static fn (Weighed $one): array => $one->restsOn(), $options))));
        uasort($totals, static fn (string $a, string $b): int => bccomp($b, $a, 6));
        $best = array_key_first($totals);
        $named = array_combine(array_map(static fn (Weighed $one): string => $one->key, $options), $options);
        $sensitivity = self::sensitivity($options, $by, $version, $best);
        $none = static fn (Said ...$why): self => new self(null, $matrix, $sensitivity, array_values($why), $gaps, Confidence::of(Confidence::UNKNOWN, ...$why), $rests);

        if ($best === null) {
            return $none(Said::of('strategy_board.recommendation.nothing_can_be_weighed'));
        }

        // An option nobody could weigh may be the better one, unless something stands in its way.
        $unweighed = array_values(array_filter($options, static fn (Weighed $one): bool => ! isset($totals[$one->key]) && $one->blockers() === []));

        if ($unweighed !== []) {
            return $none(Said::of('strategy_board.recommendation.not_all_can_be_weighed', ['names' => implode(', ', array_map(static fn (Weighed $one): string => $one->name, $unweighed))]));
        }

        $open = static fn (Weighed $one): array => array_filter(self::HAS_TO_BE_KNOWN, static fn (string $criterion): bool => $one->marks[$criterion]->value === null, ARRAY_FILTER_USE_KEY);
        $lacks = $open($named[$best]);

        if ($lacks !== []) {
            return $none(...array_map(static fn (string $criterion, string $said): Said => Said::of('strategy_board.recommendation.'.$said, ['name' => $named[$best]->name, 'why' => $named[$best]->marks[$criterion]->why]), array_keys($lacks), array_values($lacks)));
        }

        $lowest = $named[$best]->ifUnknownWere('0', $by, $version);
        $mayComeFirst = static fn (string $key): bool => $key !== $best && bccomp($named[$key]->ifUnknownWere('100', $by, $version), $lowest, 2) >= 0;
        $rivals = array_values(array_filter(array_keys($totals), static fn (string $key): bool => $open($named[$key]) !== [] && $mayComeFirst($key)));

        if ($rivals !== []) {
            return $none(Said::of('strategy_board.recommendation.another_may_be_better', ['name' => $named[$best]->name, 'others' => implode(', ', array_map(static fn (string $key): string => $named[$key]->name, $rivals))]));
        }

        $second = array_keys($totals)[1] ?? null;
        $lead = $second === null ? null : bcsub($totals[$best], $totals[$second], 2);

        if ($lead !== null && bccomp($lead, self::LEAST_LEAD, 2) < 0) {
            return $none(Said::of('strategy_board.recommendation.too_close', ['first' => $named[$best]->name, 'second' => $named[$second]->name, 'lead' => $lead]));
        }

        $weak = array_filter($packet->facts, static fn (Fact $one): bool => ($one->more['is_backed'] ?? true) === false);
        $isUpset = array_any($sensitivity, static fn (array $one): bool => $one['first'] !== $best);
        $why = [];

        // What could turn it over: a weight, or what is not known yet.
        if ($isUpset) {
            $why[] = Said::of('strategy_board.recommendation.a_weight_turns_it');
        }

        if (array_any(array_keys($totals), $mayComeFirst)) {
            $why[] = Said::of('strategy_board.recommendation.the_unknown_may_turn_it');
        }

        if ($packet->missing !== []) {
            $why[] = Said::of('strategy_board.recommendation.a_part_failed');
        }

        if ($weak !== []) {
            $why[] = Said::of('strategy_board.recommendation.rests_on_assumptions', ['count' => count($weak)]);
        }

        $level = [Confidence::HIGH, Confidence::MEDIUM, Confidence::LOW][min(2, count($why))];

        if ($isLessSure) {
            $why[] = Said::of('strategy_board.recommendation.kind_was_wrong_before');
            $level = $level === Confidence::HIGH ? Confidence::MEDIUM : Confidence::LOW;
        }

        $stands = Said::of('strategy_board.recommendation.leads', $second === null
            ? ['name' => $named[$best]->name, 'score' => $totals[$best], 'second' => Said::of('strategy_board.recommendation.no_other'), 'lead' => $totals[$best]]
            : ['name' => $named[$best]->name, 'score' => $totals[$best], 'second' => $named[$second]->name, 'lead' => (string) $lead]);

        return new self($best, $matrix, $sensitivity, [$stands, ...$why], $gaps, Confidence::of($level, ...($why === [] ? [Said::of('strategy_board.recommendation.nothing_turns_it')] : $why)), $rests);
    }

    /**
     * Which option would lead if one criterion weighed nothing, half or double.
     *
     * @param  list<Weighed>  $options
     * @return list<array{criterion: string, weight: string, first: string|null, turns: bool}>
     */
    private static function sensitivity(array $options, ScoreModel $by, int $version, ?string $best): array
    {
        $told = [];

        foreach (array_keys($by->weights) as $criterion) {
            foreach (['0', '0.5', '2'] as $times) {
                $weights = $by->weights;
                $weights[$criterion] = (string) BigDecimal::of($weights[$criterion])->multipliedBy($times);
                $weights = array_filter($weights, static fn (string $one): bool => bccomp($one, '0', 6) > 0);

                if ($weights === []) {
                    continue;
                }

                $model = new ScoreModel($by->key, $weights, $by->leastCoverage, $by->words, $by->name);
                [$first, $most] = [null, null];

                foreach ($options as $one) {
                    $value = $one->blockers() !== [] ? null
                        : ScoreDesk::weigh($model, $version, array_map(static fn (Mark $mark): string|Said => $mark->value ?? $mark->why, array_intersect_key($one->marks, $weights)))->value;

                    if ($value !== null && ($most === null || bccomp($value, $most, 6) > 0)) {
                        [$first, $most] = [$one->key, $value];
                    }
                }

                $told[] = ['criterion' => $criterion, 'weight' => $times, 'first' => $first, 'turns' => $first !== $best];
            }
        }

        return $told;
    }
}
