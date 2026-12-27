<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What the difference between a plan and what happened is made of. A part stands here only where both of its sides are
 * known. The parts and what is left without an explanation are the difference again, to the last decimal.
 */
final class DifferenceParts
{
    /** What of the plan is for days that have not come yet. */
    public const DAY = 'day';

    /** Another rate than the plan was made with. */
    public const RATE = 'rate';

    /** More or fewer pieces than planned, at the planned price. */
    public const NUMBER = 'number';

    /** Other pieces than planned: more of the dear ones and fewer of the cheap ones, or the other way round. */
    public const MIX = 'mix';

    /** Each piece dearer or cheaper than planned. */
    public const PRICE = 'price';

    public const REST = 'not_explained';

    private const SCALE = 10;

    /**
     * @param  Money  $planned  for the whole of the periods
     * @param  Money  $actual  so far, in the same currency
     * @param  array{passed: int, all: int}  $days
     * @param  ?Money  $atPlanRates  what happened, at the rates of the plan. Null where one of them is not known.
     * @param  ?array{planned: string, actual: string}  $pieces  planned for the whole of the periods, and counted so far
     * @param  list<array{planned: string, pieces: string, counted: string}>  $kinds  the same by kind, where the kinds are the whole
     * @return list<array{part: string, amount: Metric}>
     */
    public static function of(Money $planned, Money $actual, array $days, ?Money $atPlanRates = null, ?array $pieces = null, array $kinds = []): array
    {
        $share = $days['all'] < 1 ? BigDecimal::one() : BigDecimal::of($days['passed'])->dividedBy($days['all'], self::SCALE * 2, RoundingMode::HalfUp);
        $expected = $planned->amount->multipliedBy($share);
        $rest = $actual->amount->minus($planned->amount);
        $parts = [];
        $told = static function (string $part, BigDecimal $amount) use (&$parts, &$rest): void {
            $amount = $amount->toScale(self::SCALE, RoundingMode::HalfUp);
            $amount->isZero() || $parts[$part] = $amount;
            $rest = $rest->minus($amount);
        };

        $told(self::DAY, $expected->minus($planned->amount));
        $atPlanRates === null || $told(self::RATE, $actual->amount->minus($atPlanRates->amount));

        if ($pieces !== null && BigDecimal::of($pieces['planned'])->isPositive()) {
            $price = $planned->amount->dividedBy($pieces['planned'], self::SCALE * 2, RoundingMode::HalfUp);
            $counted = BigDecimal::of($pieces['actual']);
            $told(self::NUMBER, $counted->minus($share->multipliedBy($pieces['planned']))->multipliedBy($price));
            $atPlanned = $price->multipliedBy($counted);

            if (count($kinds) > 1 && self::areTheWhole($kinds, $planned, $pieces)) {
                $byKind = array_reduce($kinds, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus(BigDecimal::of($one['planned'])->multipliedBy($one['counted'])->dividedBy($one['pieces'], self::SCALE * 2, RoundingMode::HalfUp)), BigDecimal::zero());
                $told(self::MIX, $byKind->minus($atPlanned));
                $atPlanned = $byKind;
            }

            // Without the rates of the plan, what a piece cost more and what the rate did are one amount, and nobody can part them.
            $atPlanRates === null || $told(self::PRICE, $atPlanRates->amount->minus($atPlanned));
        }

        $rest = $rest->toScale(self::SCALE, RoundingMode::HalfUp);
        $rest->abs()->isLessThan('0.000001') || $parts[self::REST] = $rest;

        return array_map(static fn (string $part, BigDecimal $amount): array => ['part' => $part, 'amount' => $part === self::DAY
            ? Metric::estimated(Money::of($amount, $planned->currency), 'The plan spread evenly over its days.', [], 'الخطة موزعة بالتساوي على أيامها.') : Metric::ok(Money::of($amount, $planned->currency))], array_keys($parts), $parts);
    }

    /**
     * @param  list<array{planned: string, pieces: string, counted: string}>  $kinds
     * @param  array{planned: string, actual: string}  $pieces
     */
    private static function areTheWhole(array $kinds, Money $planned, array $pieces): bool
    {
        $sum = static fn (string $key): BigDecimal => array_reduce($kinds, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one[$key]), BigDecimal::zero());

        return array_all($kinds, static fn (array $one): bool => BigDecimal::of($one['pieces'])->isPositive()) && $sum('planned')->isEqualTo($planned->amount) && $sum('pieces')->isEqualTo($pieces['planned']) && $sum('counted')->isEqualTo($pieces['actual']);
    }
}
