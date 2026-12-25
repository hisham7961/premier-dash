<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Goals;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * Where a goal would stand on its day if the past went on as it did. It comes from the one engine of forecasts
 * out of months that were read, and never from the target.
 */
final readonly class GoalForecast
{
    /** Further than this nobody can say anything out of a few years of months. */
    private const MOST_MONTHS = 24;

    public function __construct(private DatedNumbers $numbers) {}

    /**
     * @param  list<array{on: string, value: string|null}>  $months  what was read of each month, or for something that stands on a day each reading
     * @param  bool  $adds  the months of it add up. A share or a count of different people does not
     */
    public function of(array $months, string $over, CarbonImmutable $targetOn, CarbonImmutable $today, bool $adds, ?string $currency = null): Metric
    {
        $end = $over === GoalSpan::DAY ? $targetOn->startOfMonth() : GoalSpan::lastWholeMonth($targetOn)->startOfMonth();
        $length = GoalSpan::MONTHS[$over] ?? 1;

        if ($targetOn->isBefore($today)) {
            return Metric::missing(Unavailable::NOTHING_TO_COMPARE, 'Its day has passed, so what was reached is told and not what may come.', 'مضى موعده، فيُعرض ما تحقق لا ما قد يأتي.');
        }

        if ($length > 1 && ! $adds) {
            return Metric::missing(Unavailable::NOTHING_TO_COMPARE, 'Months of this figure do not add up, so nothing is worked out ahead over several of them.', 'أشهر هذا الرقم لا تُجمع، فلا يُحسب مقدماً على عدة أشهر.');
        }

        $ahead = self::monthsBetween($today->startOfMonth(), $end) + 1;

        if ($ahead > self::MOST_MONTHS) {
            return Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'Its day is more than two years away, which is further than the months on record can say.', 'موعده بعد أكثر من سنتين، وهذا أبعد مما تقوله الأشهر المسجلة.');
        }

        $outlook = $this->numbers->project($months, 'month', max(1, $ahead + 1), $today->toDateString(), DatedNumbers::LAST);

        if (! $outlook->isAvailable()) {
            return Metric::missing(Unavailable::INSUFFICIENT_HISTORY, $outlook->projection->reason ?? 'There are too few months on record to work anything out ahead.', $outlook->projection->reasonAr ?? 'الأشهر المسجلة أقل من أن يُحسب منها شيء مقدماً.');
        }

        $known = array_column($outlook->history->points, 'value', 'bucket') + array_column($outlook->projection->points, 'value', 'bucket');
        $sum = BigDecimal::zero();

        for ($at = 0; $at < $length; $at++) {
            $value = $known[$end->subMonthsNoOverflow($at)->toDateString()] ?? null;

            if ($value === null) {
                return Metric::missing(Unavailable::INSUFFICIENT_HISTORY, 'A month it takes is not on record.', 'شهر يلزمه غير مسجل.');
            }

            $sum = $sum->plus((string) $value);
        }

        $last = $length === 1 ? collect($outlook->projection->points)->firstWhere('bucket', $end->toDateString()) : null;

        $method = ForecastMethod::named((string) $outlook->projection->method, $outlook->projection->methodVersion());

        return Metric::estimated(
            $currency === null ? $sum : Money::of($sum, $currency),
            "Worked out from the months on record as if they went on the same way ({$method['en']}). It is no promise and not the target.",
            ['months_read' => $outlook->history->count(), 'method' => $outlook->projection->method, 'method_version' => $outlook->projection->methodVersion(), 'lower' => isset($last['lower']) ? (string) $last['lower'] : null, 'upper' => isset($last['upper']) ? (string) $last['upper'] : null],
            "محسوب من الأشهر المسجلة كأنها تمضي على حالها ({$method['ar']}). ليس وعداً وليس الهدف.",
        );
    }

    private static function monthsBetween(CarbonImmutable $from, CarbonImmutable $to): int
    {
        return ($to->year - $from->year) * 12 + $to->month - $from->month;
    }
}
