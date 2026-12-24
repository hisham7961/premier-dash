<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Board;

use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Models\StrategyDecisionVersion;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;

/**
 * What each option is worth on each criterion, from 0 to 100, by rules over the packet alone.
 *
 * Fifty is "leaving things as they are", which is what the option that changes nothing stands at. What the
 * packet does not know is said to be unknown and is never fifty.
 */
final class Criteria
{
    public const MODEL = 'board.options';

    public const MONEY = 'money';

    public const CASH = 'cash';

    public const LAW = 'law';

    public const GOALS = 'goals';

    public const ABILITY = 'ability';

    public const REACTION = 'reaction';

    public const RISK = 'risk';

    public const ALL = [self::MONEY, self::CASH, self::LAW, self::GOALS, self::ABILITY, self::REACTION, self::RISK];

    /** What each weighs until a company says otherwise. */
    public const WEIGHTS = [self::MONEY => '25', self::CASH => '15', self::LAW => '15', self::GOALS => '15', self::ABILITY => '10', self::REACTION => '10', self::RISK => '10'];

    private const AS_IT_IS = '50';

    private const OF_ABILITY = ['enough' => '50', 'tight' => '25', 'not_enough' => '0'];

    private const OF_REACTION = ['none' => '50', 'mild' => '40', 'strong' => '15'];

    private const OF_RISK = ['low' => '45', 'medium' => '30', 'high' => '10'];

    /** The weights a question was given, with why, go before those of the company. */
    public static function by(StrategyDecisionVersion $version, ScoreModel $inForce): ScoreModel
    {
        $weights = array_filter([...$inForce->weights, ...$version->weights], static fn (string $one): bool => bccomp($one, '0', 6) > 0);

        return $version->weights === [] || $weights === [] ? $inForce : new ScoreModel($inForce->key, $weights, $inForce->leastCoverage, $inForce->words, $inForce->name);
    }

    /** @return list<Weighed> one per option, in the order they were written */
    public static function weigh(Packet $packet, StrategyDecisionVersion $version): array
    {
        return array_map(static function (array $option) use ($packet): Weighed {
            if ($option['is_nothing'] ?? false) {
                return new Weighed($option['key'], $option['name'], true, array_map(
                    static fn (): Mark => new Mark(self::AS_IT_IS, Said::of('strategy_board.marks.nothing')), array_flip(self::ALL),
                ));
            }

            return new Weighed($option['key'], $option['name'], false, [
                self::MONEY => self::money($packet, $option),
                self::CASH => self::cash($packet, $option),
                self::LAW => self::law($packet, $option),
                self::GOALS => self::goals($packet, $option),
                self::ABILITY => self::stated('ability', self::OF_ABILITY, $option['ability'] ?? null),
                self::REACTION => self::stated('reaction', self::OF_REACTION, $option['reaction'] ?? null),
                self::RISK => self::risk($option),
            ]);
        }, $version->options);
    }

    /** @param  array<string, mixed>  $option */
    private static function money(Packet $packet, array $option): Mark
    {
        $project = $packet->get('money.'.$option['key']);
        $lever = $packet->get('whatif.'.$option['key']);

        if ($project !== null && ($base = $project->more['base'] ?? null) !== null) {
            $rests = [$project->key];

            return match (true) {
                bccomp($base, '0', 6) < 0 => new Mark('10', Said::of('strategy_board.marks.money.loses'), $rests),
                bccomp($base, '0', 6) === 0 => new Mark(self::AS_IT_IS, Said::of('strategy_board.marks.money.even'), $rests),
                ! $project->more['has_worst'] => new Mark('70', Said::of('strategy_board.marks.money.earns_without_a_worst'), $rests),
                $project->more['worst'] === null => new Mark(null, Said::of('strategy_board.marks.money.worst_is_unknown'), $rests),
                bccomp($project->more['worst'], '0', 6) >= 0 => new Mark('100', Said::of('strategy_board.marks.money.earns_in_the_worst'), $rests),
                default => new Mark('70', Said::of('strategy_board.marks.money.loses_in_the_worst'), $rests),
            };
        }

        // A project that was written out and cannot be worked out is not told by the lever beside it.
        $isCostAlone = ($project?->more['measure'] ?? null) === 'cost';

        if ($project !== null && ! $isCostAlone) {
            return new Mark(null, Said::of('strategy_board.marks.money.unknown'), [$project->key]);
        }

        if ($isCostAlone && ($change = $lever?->more['change'] ?? null) !== null) {
            return self::moneyLessCost($project, $lever, $change);
        }

        if ($lever !== null && ($change = $lever->more['change'] ?? null) !== null) {
            return match (bccomp($change, '0', 6)) {
                1 => new Mark('75', Said::of('strategy_board.marks.money.more_profit'), [$lever->key]),
                -1 => new Mark('25', Said::of('strategy_board.marks.money.less_profit'), [$lever->key]),
                default => new Mark(self::AS_IT_IS, Said::of('strategy_board.marks.money.even'), [$lever->key]),
            };
        }

        return new Mark(null, Said::of('strategy_board.marks.money.'.($project === null && $lever === null ? 'nobody_worked_it_out' : 'unknown')), array_values(array_filter([$project?->key, $lever?->key])));
    }

    /** What a lever would have brought in twelve months, less what the option costs. */
    private static function moneyLessCost(Fact $cost, Fact $lever, string $change): Mark
    {
        $rests = [$cost->key, $lever->key];

        if (($lever->more['currency'] ?? null) !== $cost->more['currency']) {
            return new Mark(null, Said::of('strategy_board.marks.money.cost_is_not_in_it'), $rests);
        }

        return match (bccomp(bcadd($change, $cost->more['lowest_cash'], 6), '0', 6)) {
            1 => new Mark('75', Said::of('strategy_board.marks.money.more_than_it_costs'), $rests),
            -1 => new Mark('25', Said::of('strategy_board.marks.money.less_than_it_costs'), $rests),
            default => new Mark(self::AS_IT_IS, Said::of('strategy_board.marks.money.as_much_as_it_costs'), $rests),
        };
    }

    /** How much of the cash there is would be left at the lowest point. @param  array<string, mixed>  $option */
    private static function cash(Packet $packet, array $option): Mark
    {
        $project = $packet->get('money.'.$option['key']);
        $cash = $packet->get('figure.cash');
        $lowest = $project?->more['lowest_cash'] ?? null;

        if ($lowest === null) {
            return new Mark(null, Said::of('strategy_board.marks.cash.nobody_worked_it_out'), $project === null ? [] : [$project->key]);
        }

        if (bccomp($lowest, '0', 6) >= 0) {
            return new Mark(self::AS_IT_IS, Said::of('strategy_board.marks.cash.takes_none'), [$project->key]);
        }

        // What the company allowed itself is asked before what it has.
        foreach ($packet->facts as $limit) {
            if (($limit->more['kind'] ?? null) === 'budget' && isset($limit->more['amount']) && $limit->more['currency'] === $project->more['currency'] && bccomp(ltrim($lowest, '-'), $limit->more['amount'], 6) > 0) {
                return new Mark('0', $why = Said::of('strategy_board.marks.cash.over_the_budget'), [$project->key, $limit->key], $why);
            }
        }

        $rests = $cash === null ? [$project->key] : [$project->key, $cash->key];
        $money = $cash?->isKnown() ? $cash->metric?->money() : null;

        if ($money === null || $money->currency !== $project->more['currency']) {
            return new Mark(null, Said::of($money === null ? 'strategy_board.marks.cash.unknown' : 'strategy_board.marks.cash.other_currency'), $rests);
        }

        $has = BigDecimal::of($cash->metric->decimal());
        $left = $has->plus($lowest);

        if ($left->isNegative() || ! $has->isPositive()) {
            return new Mark('0', $why = Said::of('strategy_board.marks.cash.not_enough'), $rests, $why);
        }

        $share = BigRational::of($left)->dividedBy($has);

        return match (true) {
            $share->isGreaterThanOrEqualTo('1/2') => new Mark('40', Said::of('strategy_board.marks.cash.half_is_left'), $rests),
            $share->isGreaterThanOrEqualTo('1/4') => new Mark('25', Said::of('strategy_board.marks.cash.a_quarter_is_left'), $rests),
            default => new Mark('10', Said::of('strategy_board.marks.cash.little_is_left'), $rests),
        };
    }

    /** @param  array<string, mixed>  $option */
    private static function law(Packet $packet, array $option): Mark
    {
        $countries = $option['countries'] ?? [];

        if ($countries === []) {
            return new Mark(null, Said::of('strategy_board.marks.law.no_country'));
        }

        $rests = $conditions = $unknown = [];

        foreach ($countries as $country) {
            $law = $packet->get('law.'.$country);

            if ($law !== null) {
                $rests[] = $law->key;
            }

            if ($law?->more['state'] === LegalStanding::BLOCKED) {
                $why = Said::of('strategy_board.marks.law.blocked', ['country' => $country]);

                return new Mark('0', $why, $rests, $why);
            }

            if ($law?->more['state'] !== LegalStanding::CLEAR) {
                $unknown[] = $country;
            } elseif ($law->more['conditions'] !== []) {
                $conditions[] = $country;
            }
        }

        return match (true) {
            $unknown !== [] => new Mark(null, Said::of('strategy_board.marks.law.open', ['countries' => implode(', ', $unknown)]), $rests),
            $conditions !== [] => new Mark('35', Said::of('strategy_board.marks.law.with_conditions', ['countries' => implode(', ', $conditions)]), $rests),
            default => new Mark(self::AS_IT_IS, Said::of('strategy_board.marks.law.clear'), $rests),
        };
    }

    /** @param  array<string, mixed>  $option */
    private static function goals(Packet $packet, array $option): Mark
    {
        $goals = array_values(array_filter($packet->in(['profile']), static fn (Fact $one): bool => str_starts_with($one->key, 'goal.') && $one->isKnown()));

        if ($goals === []) {
            return new Mark(null, Said::of('strategy_board.marks.goals.none_known'));
        }

        $keys = array_map(static fn (Fact $one): string => $one->key, $goals);
        $served = count(array_intersect($keys, array_map(static fn (string $one): string => 'goal.'.$one, $option['serves'] ?? [])));
        $value = (string) BigRational::of(50 * $served)->dividedBy(count($keys))->plus(50)->toScale(2, RoundingMode::HalfUp);

        return new Mark($value, Said::of('strategy_board.marks.goals.serves', ['served' => $served, 'of' => count($keys)]), $keys);
    }

    /**
     * What the writer said about it, with why.
     *
     * @param  array<string, string>  $worth
     * @param  array{state: string, because?: string|null}|null  $said
     */
    private static function stated(string $criterion, array $worth, ?array $said): Mark
    {
        $state = $said['state'] ?? 'unknown';

        return isset($worth[$state])
            ? new Mark($worth[$state], Said::of('strategy_board.marks.'.$criterion.'.'.$state, ['because' => (string) ($said['because'] ?? '')]))
            : new Mark(null, Said::of('strategy_board.marks.'.$criterion.'.unknown'));
    }

    /** The gravest risk that was written down: how likely it is and how much it would do. @param  array<string, mixed>  $option */
    private static function risk(array $option): Mark
    {
        $risks = $option['risks'] ?? [];

        if ($risks === []) {
            return new Mark(null, Said::of('strategy_board.marks.risk.none_written'));
        }

        $grade = static fn (string $one): int => (int) array_search($one, ['low', 'medium', 'high'], true);
        usort($risks, static fn (array $a, array $b): int => self::gravity($b, $grade) <=> self::gravity($a, $grade));
        $worst = ['low', 'medium', 'high'][self::gravity($risks[0], $grade)];

        return new Mark(self::OF_RISK[$worst], Said::of('strategy_board.marks.risk.'.$worst, ['text' => $risks[0]['text']]));
    }

    /**
     * @param  array{likelihood: string, effect: string}  $risk
     * @param  callable(string): int  $grade
     */
    private static function gravity(array $risk, callable $grade): int
    {
        $sum = $grade($risk['likelihood']) + $grade($risk['effect']);

        return $sum >= 3 ? 2 : ($sum === 2 ? 1 : 0);
    }
}
