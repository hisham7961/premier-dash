<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\Feasibility\AmountBasis;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Domain\Strategy\Scoring\ScoreModel;
use App\Models\StrategyCapitalOption;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * The criteria by which options of several companies are laid beside one another.
 *
 * The same weights for every company, because a score by the weights one company approved for itself could not
 * stand beside one by those of another. Whoever compares may set them for this one comparison, and they are kept
 * with it. All of it rests on proportions, so nothing depends on the currency.
 */
final readonly class CapitalScore
{
    public const MODEL = 'group.capital';

    /** What counts, and how much of a hundred unless whoever compares says otherwise. */
    public const WEIGHTS = ['worth' => '30', 'worst_case' => '25', 'payback' => '20', 'certainty' => '15', 'law' => '10'];

    private const VERSION = 1;

    private const LEAST_KNOWN = '60';

    /** Paid back within a year is the whole of it, and after five years nothing of it. */
    private const SOON = 12;

    private const LATE = 60;

    private const CERTAIN = [AmountBasis::VERIFIED => 100, AmountBasis::QUOTED => 75, AmountBasis::OBSERVED => 50, AmountBasis::ASSUMED => 0];

    private const LAW = [LegalStanding::CLEAR => '100', LegalStanding::PARTLY_KNOWN => '50', LegalStanding::BLOCKED => '0'];

    /** @param  array<string, string>|null  $weights */
    public static function of(StrategyCapitalOption $option, OptionInFigures $in, LegalStanding|Said|null $law, ?array $weights = null): Score
    {
        return ScoreDesk::weigh(
            new ScoreModel(self::MODEL, $weights ?? self::WEIGHTS, self::LEAST_KNOWN, 'strategy_group.capital.score.parts', 'strategy_group.capital.score.name'), self::VERSION,
            array_intersect_key([
                'worth' => self::worth($in->figures?->base()->npv, $in->need),
                'worst_case' => $in->figures !== null && $in->figures->worst() === null ? Said::of('strategy_group.capital.no_worst_case') : self::worst($in->figures?->worst()?->npv, $in->need),
                'payback' => self::payback($in->figures?->base()->payback),
                'certainty' => self::certainty($in->restsOn($option)),
                'law' => match (true) {
                    $law === null => Said::of('strategy_group.capital.no_country'),
                    $law instanceof Said => $law,
                    default => self::LAW[$law->state] ?? $law->said(),
                },
            ], $weights ?? self::WEIGHTS),
            $law instanceof LegalStanding ? $law->blockers : [],
        );
    }

    /** What the plan is worth over what it takes: half as much again is all of it, half of it lost is nothing. */
    private static function worth(?Metric $worth, Metric $need): string|Said
    {
        $times = self::over($worth, $need);

        return $times instanceof Said ? $times : self::between($times->plus('0.5')->multipliedBy(100));
    }

    /** Nothing lost where it goes worse is all of it, everything lost is nothing. */
    private static function worst(?Metric $worth, Metric $need): string|Said
    {
        $times = self::over($worth, $need);

        return $times instanceof Said ? $times : self::between($times->plus(1)->multipliedBy(100));
    }

    private static function over(?Metric $worth, Metric $need): BigDecimal|Said
    {
        $asked = $need->decimal();

        return match (true) {
            $worth === null => Said::of('strategy_group.capital.no_plan'),
            $worth->money() === null => self::why($worth),
            $asked === null => self::why($need),
            // Nothing has to be put in, so there is nothing to measure against.
            BigDecimal::of($asked)->isZero() => Said::of('strategy_group.capital.takes_nothing'),
            default => BigDecimal::of($worth->money()->toDecimalString())->dividedBy($asked, 6, RoundingMode::HalfUp),
        };
    }

    private static function payback(?Metric $months): string|Said
    {
        if ($months === null) {
            return Said::of('strategy_group.capital.no_plan');
        }

        $known = $months->decimal();

        return match (true) {
            $known !== null => self::between(BigDecimal::of(self::LATE)->minus($known)->multipliedBy(100)->dividedBy(self::LATE - self::SOON, 6, RoundingMode::HalfUp)),
            // It was worked out, and the answer is that it does not.
            ($months->meta['why'] ?? null) === 'never_within_the_plan' => '0',
            ($months->meta['why'] ?? null) === 'nothing_was_out' => '100',
            default => self::why($months),
        };
    }

    /** @param  array<string, int>  $counted */
    private static function certainty(array $counted): string|Said
    {
        $all = array_sum($counted);
        $points = array_sum(array_map(static fn (string $basis, int $count): int => self::CERTAIN[$basis] * $count, array_keys($counted), $counted));

        return $all === 0 ? Said::of('strategy_group.capital.nobody_said') : self::between(BigDecimal::of($points)->dividedBy($all, 6, RoundingMode::HalfUp));
    }

    private static function between(BigDecimal $points): string
    {
        return (string) BigDecimal::max(0, BigDecimal::min(100, $points))->toScale(2, RoundingMode::HalfUp);
    }

    private static function why(Metric $missing): Said
    {
        ['en' => $en, 'ar' => $ar] = $missing->explained();

        return Said::of('strategy_group.capital.unknown_because', ['why' => ['en' => $en, 'ar' => $ar]]);
    }
}
