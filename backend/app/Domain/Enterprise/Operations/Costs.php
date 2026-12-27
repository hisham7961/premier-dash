<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Process\CostPerOutcome;
use App\Domain\Money\Money;
use Brick\Math\BigDecimal;
use Brick\Math\BigRational;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * What one finished case of a process costs: what the steps themselves are told to cost, and beside it its part of what
 * the company says the process costs in a month whatever is done.
 */
final class Costs
{
    public static function of(LookedAt $look, DateRange $days): ?CostPerOutcome
    {
        $told = $look->mined?->told;

        if ($told === null) {
            return null;
        }

        $fixed = $look->agreed?->definition['fixed'] ?? null;
        $finished = $look->mined->cases('ended_here');
        $costs = [];

        if ($told['costs'] !== []) {
            $costs[] = ['kind' => CostPerOutcome::VARIABLE, 'amount' => self::told($told['costs'], $finished, $look->mined->cases())];
        }

        if ($fixed !== null) {
            $costs[] = ['kind' => CostPerOutcome::FIXED, 'amount' => Metric::ok(Money::of((string) self::months($days)->multipliedBy($fixed['amount'])->toScale(6, RoundingMode::HalfUp), $fixed['currency']))];
        }

        $currencies = array_unique(array_filter([...array_keys($told['costs']), $fixed['currency'] ?? null]));

        return count($currencies) > 1
            ? CostPerOutcome::of([['kind' => CostPerOutcome::VARIABLE, 'amount' => self::inSeveral()], ['kind' => CostPerOutcome::FIXED, 'amount' => self::inSeveral()]], $finished)
            : CostPerOutcome::of($costs, $finished);
    }

    /**
     * What each case with a cost had, for as many as were finished. Where not every case is told with one, that is said.
     *
     * @param  array<string, array{amount: string, cases: int}>  $costs
     */
    private static function told(array $costs, int $finished, int $all): Metric
    {
        if (count($costs) > 1) {
            return self::inSeveral();
        }

        $currency = array_key_first($costs);
        ['amount' => $amount, 'cases' => $with] = $costs[$currency];
        $sum = Money::fromDatabase((string) BigDecimal::of($amount)->multipliedBy($finished)->dividedBy($with, 6, RoundingMode::HalfUp), $currency);

        return $with === $all ? Metric::ok($sum) : Metric::estimated($sum, "Of {$with} of {$all} cases it is told what they cost.", [], "الكلفة معروفة لعدد {$with} من أصل {$all} حالة.");
    }

    private static function inSeveral(): Metric
    {
        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE, 'The costs are told in several currencies and are not added up.', 'الكلفة مسجّلة بعدة عملات ولا تُجمع.');
    }

    /** How many months these days are, a part of one by its days, up to today. */
    private static function months(DateRange $days): BigRational
    {
        [$sum, $end] = [BigRational::zero(), min($days->endDate(), CarbonImmutable::now()->toDateString())];

        for ($month = CarbonImmutable::parse($days->startDate())->startOfMonth(); $month->toDateString() <= $end; $month = $month->addMonth()) {
            $from = max($month->toDateString(), $days->startDate());
            $to = min($month->endOfMonth()->toDateString(), $end);
            $sum = $sum->plus(BigRational::of((int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1)->dividedBy($month->daysInMonth));
        }

        return $sum;
    }
}
