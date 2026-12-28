<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Budgeting\Versions\PlansInForce;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Carbon\CarbonImmutable;

/**
 * The month in which the days asked about end, against the budget for advertising that stands in the budgets of the product.
 *
 * What is held against a plan is what the companies of that plan spent. Those that advertise and have none are left out of
 * it and named.
 */
final readonly class MonthOfMoney
{
    public const MEASURE = 'ad_spend';

    public function __construct(private AdAccounts $accounts, private CurrencyConverter $rates) {}

    /** @return array{pace: Pace, first: string, last: string, on: ?string, plans: list<HeldPlan>, by_day: array<string, array<string, Metric>>, without: ?array{en: string, ar: string}} */
    public function of(AdFigures $figures): array
    {
        $end = $figures->days()->end;
        [$first, $last] = [$end->startOfMonth()->toDateString(), $end->endOfMonth()->toDateString()];
        $isKept = $figures->isKeptFrom(Permissions::TARGETS_VIEW);
        $plans = $isKept ? [] : $this->plans($figures->companies(), $first, $last);
        $all = $figures->companies();
        $figures = $plans === [] ? $figures : $figures->ofCompanies(array_values(array_intersect($all, array_keys($plans))));
        $advertise = array_column($this->accounts->of($all), 'company');
        $without = array_values(array_intersect(array_diff($all, $figures->companies()), $advertise));
        $told = array_filter(array_column($this->accounts->of($figures->companies()), 'to'));
        // What the last day told counts too, though it may still be corrected: money that is spent is spent.
        $on = $told === [] ? null : min(max($told), $last);
        $isBegun = $on !== null && $on >= $first;
        $none = Metric::unavailable($told === [] ? Unavailable::NO_SOURCE_TELLS_IT : Unavailable::DATA_NOT_AVAILABLE);
        // The last seven days may begin in the month before: both are read as one row of days and put together from it.
        $week = $isBegun ? CarbonImmutable::parse($on)->subDays(6)->toDateString() : null;
        $days = $isBegun ? self::days($figures, min($first, $week), $on) : [];
        $since = static fn (string $from): array => array_filter($days, static fn (string $day): bool => $day >= $from, ARRAY_FILTER_USE_KEY);
        $sum = static fn (array $these): Metric => $these === [] ? $none : Pooled::sum(array_column($these, self::MEASURE));
        $spent = $isBegun ? $sum($since($first)) : $none;
        $lately = $isBegun ? Pooled::ratio($sum($since($week)), Metric::ok(7)) : $none;

        return [
            'pace' => Pace::of($isKept ? Metric::unavailable(Unavailable::NOT_PERMITTED) : $this->together($plans = array_merge(...array_values($plans)), $figures->currency(), $first, $last), $spent, $lately, $first, $last, $on ?? BusinessTime::today()->subDay()->toDateString()),
            'first' => $first, 'last' => $last, 'on' => $isBegun ? $on : null, 'plans' => $plans, 'by_day' => $isBegun ? $since($first) : [], 'without' => $without === [] ? null : array_map(static fn (string $locale): string => NamedCompanies::of($without)->map(static fn (LegalEntity $one): string => $one->displayName($locale))->implode($locale === 'ar' ? '، ' : ', '), ['en' => 'en', 'ar' => 'ar']),
        ];
    }

    /**
     * What each day cost. A page about a few weeks draws its own days, clicks beside them, and where this month lies
     * within them they are the same days: they are asked for as it asks for them, and so once.
     *
     * @return array<string, array<string, Metric>>
     */
    private static function days(AdFigures $figures, string $from, string $to): array
    {
        $its = $figures->days();
        $isWithin = $its->startDate() <= $from && $its->endDate() >= $to && $its->days() <= 42;
        $days = ($isWithin ? $figures : $figures->during($from, $to))->course($isWithin ? [self::MEASURE, 'ad_clicks'] : [self::MEASURE]);

        return array_filter($days, static fn (string $day): bool => $day >= $from && $day <= $to, ARRAY_FILTER_USE_KEY);
    }

    /**
     * The plans for the whole of a company's advertising that lie within this month. One for a year says nothing of a
     * month, and one for a part is no plan for the whole.
     *
     * @param  list<int>  $companies
     * @return array<int, list<HeldPlan>> by the company
     */
    private function plans(array $companies, string $first, string $last): array
    {
        $books = NamedCompanies::of($companies)->map(static fn (LegalEntity $one): array => EntityBooks::verifiedCompanies($one))->all();
        // What was approved in a version, and what stands on the page of budgets without one.
        $plans = array_filter(PlansInForce::of($books, $first, $last), static fn (HeldPlan $one): bool => $one->subject->measure === self::MEASURE && $one->subject->scope === BudgetScope::COMPANY && $one->periodType === 'month' && ! $one->isBeside);
        $by = [];

        foreach ($plans as $one) {
            $by[$one->subject->entity][] = $one;
        }

        return $by;
    }

    /** @param  list<HeldPlan>  $plans */
    private function together(array $plans, string $currency, string $on, string $until): Money|Metric
    {
        $sum = null;

        foreach ($plans as $one) {
            $amount = $one->total($one->within($on, $until));

            try {
                $amount = $amount->currency === $currency ? $amount : $this->rates->convert($amount, $currency, CarbonImmutable::parse($on), $one->subject->company);
            } catch (MissingExchangeRateException) {
                return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE);
            }

            $sum = $sum === null ? $amount : $sum->plus($amount);
        }

        return $sum ?? Metric::unavailable(Unavailable::NO_TARGET_SET);
    }
}
