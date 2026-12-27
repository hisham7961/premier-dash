<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;

/**
 * How the money of a month goes against its plan.
 *
 * Pure. It says where the month stands and where it would end if the last days went on. That is no forecast: nobody
 * asked what the days to come are like, and a feast in the last week makes it wrong.
 */
final readonly class Pace
{
    /** Out of a hundred of what should be spent by now. */
    public const AWAY = 10;

    /** Days gone before anything is said of the pace. */
    public const LEAST_DAYS = 3;

    public const NO_PLAN = 'no_plan';

    public const TOO_EARLY = 'too_early';

    public const UNKNOWN = 'unknown';

    public const BEHIND = 'behind';

    public const ON_PLAN = 'on_plan';

    public const AHEAD = 'ahead';

    public const SPENT = 'spent';

    private function __construct(
        public string $state, public Metric $planned, public Metric $spent, public Metric $byNow, public Metric $left, public Metric $aDayLeft, public Metric $wouldEnd, public int $gone, public int $of,
    ) {}

    /**
     * @param  Metric  $spent  from the first day of the month to `$on`
     * @param  Metric  $lately  what a day of the last week cost
     * @param  string  $on  the last whole day
     */
    public static function of(?Money $planned, Metric $spent, Metric $lately, string $first, string $last, string $on): self
    {
        $of = self::apart($first, $last) + 1;
        $gone = $on < $first ? 0 : min($of, self::apart($first, $on) + 1);
        $money = $spent->money();
        $wouldEnd = $gone >= $of ? $spent : ($money === null || $lately->money() === null ? Metric::missingAs($money === null ? $spent : $lately)
            : Metric::ok($money->plus($lately->money()->multipliedBy($of - $gone)))->asSureAs($spent, $lately)
                ->doubted('If the days that are left cost what the last seven did.', 'إذا كلّفت الأيام المتبقية ما كلّفته الأيام السبعة الأخيرة.'));

        if ($planned === null) {
            $none = Metric::unavailable(Unavailable::NO_TARGET_SET);

            return new self(self::NO_PLAN, $none, $spent, $none, $none, $none, $wouldEnd, $gone, $of);
        }

        $byNow = $planned->multipliedBy($gone)->dividedBy($of);
        $left = $money === null ? null : $planned->minus($money);

        return new self(
            match (true) {
                $money === null => self::UNKNOWN,
                ! $left->isPositive() && ! $planned->isZero() => self::SPENT,
                $gone < self::LEAST_DAYS => self::TOO_EARLY,
                $money->compareTo($byNow->multipliedBy(100 + self::AWAY)->dividedBy(100)) > 0 => self::AHEAD,
                $money->compareTo($byNow->multipliedBy(100 - self::AWAY)->dividedBy(100)) < 0 => self::BEHIND,
                default => self::ON_PLAN,
            },
            Metric::ok($planned), $spent, Metric::ok($byNow), $left === null ? Metric::missingAs($spent) : Metric::ok($left)->asSureAs($spent),
            match (true) {
                $left === null => Metric::missingAs($spent),
                $gone >= $of || ! $left->isPositive() => Metric::unavailable(Unavailable::NO_ACTIVITY),
                default => Metric::ok($left->dividedBy($of - $gone))->asSureAs($spent),
            }, $wouldEnd, $gone, $of,
        );
    }

    private static function apart(string $one, string $other): int
    {
        return (int) CarbonImmutable::parse($one, 'UTC')->diffInDays(CarbonImmutable::parse($other, 'UTC'), true);
    }
}
