<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Grain;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use Carbon\CarbonImmutable;

/**
 * One payment to come: the column its day falls in, and what it is in the statement's currency.
 *
 * Shared by the schedules whose payments are on no document in the books, so that a scenario's duty
 * and a tax that falls due are laid out and converted in one way.
 */
final class DatedPayments
{
    public const IN_WINDOW = 'in_window';

    public const BEFORE = 'before_the_statement_begins';

    public const BEYOND = 'beyond_the_horizon';

    public const UNDATED = 'undated';

    /** How many times in a year something comes back that is paid every month, or every year. */
    private const TIMES_A_YEAR = ['month' => 12, 'year' => 1];

    public function __construct(private readonly CurrencyConverter $converter) {}

    /**
     * The days inside the statement on which something is paid, and the day to show for it.
     *
     * Paid once, it has one day. Paid every month or year it has one for each time it comes back, in a
     * shorter month on that month's last day, and what fell before the statement begins is left there.
     *
     * @return array{0: list<string>, 1: string|null} the day shown is the first inside, or the one it would fall on next
     */
    public static function days(?string $on, ?string $every, Horizon $horizon): array
    {
        if ($on === null) {
            return [[], null];
        }

        $first = CarbonImmutable::parse($on)->startOfDay();
        $inside = [];
        $day = $first;

        for ($times = 1; $day <= $horizon->to(); $times++) {
            if ($day >= $horizon->from) {
                $inside[] = $day->toDateString();
            }

            if ($every === null) {
                break;
            }

            // From the first day and not from the last, which a short month may have moved.
            $day = $every === 'month' ? $first->addMonthsNoOverflow($times) : $first->addYearsNoOverflow($times);
        }

        return [$inside, $inside[0] ?? $day->toDateString()];
    }

    /**
     * What so many payments come to of something whose amount is for a year.
     *
     * Multiplied first and divided once, so that twelve months of it are the year again.
     */
    public static function inPart(Money $year, int $times, string $every): Money
    {
        return $year->multipliedBy($times)->dividedBy(self::TIMES_A_YEAR[$every]);
    }

    public static function placement(?string $on, Horizon $horizon): string
    {
        if ($on === null) {
            return self::UNDATED;
        }

        $day = CarbonImmutable::parse($on)->startOfDay();

        return match (true) {
            $day < $horizon->from => self::BEFORE,
            $day > $horizon->to() => self::BEYOND,
            default => self::IN_WINDOW,
        };
    }

    public static function bucket(string $on, Horizon $horizon): string
    {
        return Grain::bucketStart($horizon->grain, CarbonImmutable::parse($on))->toDateString();
    }

    /**
     * An amount at today's rate, because no other day's exists yet, or why there is none.
     *
     * The top of a range is what is taken: a statement exists to show when the money could run short.
     */
    public function counted(Metric $amount, MetricContext $context, ?int $companyId, Horizon $horizon): Money|Metric
    {
        $money = $amount->isRange() ? $amount->high : $amount->money();

        if (! $money instanceof Money) {
            return $amount;
        }

        $currency = $context->reportingCurrency;

        if ($money->currency === $currency) {
            return $money;
        }

        $companies = $companyId === null ? $context->companyIds : [$companyId];

        if (count($companies) !== 1) {
            return Metric::unavailable(
                Unavailable::MISSING_EXCHANGE_RATE,
                'Each company keeps its own exchange rates. Choose one company to see this in the currency of the statement.',
                [],
                'لكل شركة أسعار صرفها. اختر شركة واحدة لترى هذا بعملة البيان.',
            );
        }

        try {
            return $this->converter->convert($money, $currency, $horizon->from, $companies[0]);
        } catch (MissingExchangeRateException) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
        }
    }
}
