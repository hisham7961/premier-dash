<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\Budget;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/** The month in which the days asked about end, against the budget for advertising that stands in the budgets of the product. */
final readonly class MonthOfMoney
{
    public const MEASURE = 'ad_spend';

    public function __construct(private AdAccounts $accounts, private CurrencyConverter $rates) {}

    /** @return array{pace: Pace, first: string, last: string, on: ?string, plans: list<Budget>, by_day: array<string, array<string, Metric>>} */
    public function of(AdFigures $figures): array
    {
        $end = $figures->days()->end;
        [$first, $last] = [$end->startOfMonth()->toDateString(), $end->endOfMonth()->toDateString()];
        $told = array_filter(array_column($this->accounts->of($figures->companies()), 'to'));
        // What the last day told counts too, though it may still be corrected: money that is spent is spent.
        $on = $told === [] ? null : min(max($told), $last);
        $plans = $this->plans($figures->companies(), $first, $last);
        $isBegun = $on !== null && $on >= $first;
        $none = Metric::unavailable($told === [] ? Unavailable::NO_SOURCE_TELLS_IT : Unavailable::DATA_NOT_AVAILABLE);
        // The last seven days may begin in the month before: both are read as one row of days and put together from it.
        $week = $isBegun ? CarbonImmutable::parse($on)->subDays(6)->toDateString() : null;
        $days = $isBegun ? $figures->during(min($first, $week), $on)->course([self::MEASURE]) : [];
        $since = static fn (string $from): array => array_filter($days, static fn (string $day): bool => $day >= $from, ARRAY_FILTER_USE_KEY);
        $sum = static fn (array $these): Metric => $these === [] ? $none : Pooled::sum(array_column($these, self::MEASURE));
        $spent = $isBegun ? $sum($since($first)) : $none;
        $lately = $isBegun ? Pooled::ratio($sum($since($week)), Metric::ok(7)) : $none;

        return [
            'pace' => Pace::of($this->together($plans, $figures->currency(), $first), $spent, $lately, $first, $last, $on ?? BusinessTime::today()->subDay()->toDateString()),
            'first' => $first, 'last' => $last, 'on' => $isBegun ? $on : null, 'plans' => $plans, 'by_day' => $isBegun ? $since($first) : [],
        ];
    }

    /**
     * The plans for the whole of a company's advertising that lie within this month. One for a year says nothing of a
     * month, and one for a part is no plan for the whole.
     *
     * @param  list<int>  $companies
     * @return list<Budget>
     */
    private function plans(array $companies, string $first, string $last): array
    {
        $books = array_merge([], ...LegalEntity::query()->whereKey($companies)->get()->map(static fn (LegalEntity $one): array => EntityBooks::verifiedCompanies($one))->all());

        return $books === [] ? [] : Budget::query()->whereIn('company_id', $books)->where('measure', self::MEASURE)->where('scope', 'company')->where('period_type', 'month')
            ->where('period_start', '>=', $first)->where('period_end', '<=', $last)->orderBy('company_id')->orderBy('id')->get()->all();
    }

    /** @param  list<Budget>  $plans */
    private function together(array $plans, string $currency, string $on): ?Money
    {
        $sum = null;

        foreach ($plans as $one) {
            $amount = Money::fromDatabase($one->amount, trim($one->currency_code));

            try {
                $amount = $amount->currency === $currency ? $amount : $this->rates->convert($amount, $currency, CarbonImmutable::parse($on), (int) $one->company_id);
            } catch (MissingExchangeRateException) {
                return null;
            }

            $sum = $sum === null ? $amount : $sum->plus($amount);
        }

        return $sum;
    }
}
