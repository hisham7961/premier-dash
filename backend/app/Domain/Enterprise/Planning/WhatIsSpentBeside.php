<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Budgeting\BudgetMeasure;
use App\Domain\Budgeting\BudgetScope;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Budgeting\Versions\PlansInForce;
use App\Domain\Budgeting\Versions\PlanSubject;
use App\Domain\Enterprise\WhatIf\TellsTheOutlookOfBudgets;
use App\Domain\Legal\EntityBooks;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * What a company is seen to spend beside its goods, its advertising and its services, out of its approved budgets and where
 * they are going. The running costs of the books have the bills of advertising and services among them, so these are taken
 * off by their own budgets. Where a company has such costs and no budget of them nobody can take them off, and nothing is
 * told: a scenario would count them twice.
 */
final readonly class WhatIsSpentBeside implements TellsTheOutlookOfBudgets
{
    private const string ALL = 'operating_expenses';

    private const array COUNTED_ELSEWHERE = ['ad_spend', 'service_cost'];

    /** Whether a company has such costs is seen in its last months. */
    private const int MONTHS_BACK = 12;

    public function __construct(private Outlooks $outlooks, private Actuals $actuals, private EntityClock $clock) {}

    public function needs(): array
    {
        return array_values(array_unique([Permissions::ENTERPRISE_VIEW_TREASURY, Permissions::TARGETS_VIEW, ...array_merge(...array_map(BudgetMeasure::permissions(...), [self::ALL, ...self::COUNTED_ELSEWHERE]))]));
    }

    public function plannedCosts(User $reader, LegalEntity $company, DateRange $days, string $currency): Metric
    {
        $books = EntityBooks::verifiedCompanies($company);
        $holds = static fn (string $right): bool => CompanyAuthority::holdsForEntity($reader, $right, (int) $company->id);

        if ($books === [] || ! array_all($this->needs(), $holds)) {
            return self::notKnown('no_outlook');
        }

        $plans = array_values(array_filter(
            PlansInForce::of([(int) $company->id => $books], $days->startDate(), $days->endDate(), isWanted: static fn (PlanSubject $one): bool => $one->scope === BudgetScope::COMPANY && in_array($one->measure, [self::ALL, ...self::COUNTED_ELSEWHERE], true)),
            static fn (HeldPlan $one): bool => $one->isApproved() && ! $one->isBeside && $one->currency === $currency,
        ));
        $sum = Money::zero($currency);

        // Each set of books has a budget of its own, and one that has none leaves the whole unknown.
        foreach ($books as $book) {
            $its = $this->over($company, array_filter($plans, static fn (HeldPlan $one): bool => $one->subject->measure === self::ALL && $one->subject->company === $book), $days, $currency);

            if ($its === null) {
                return self::notKnown('no_outlook');
            }

            $sum = $sum->plus($its);
        }

        foreach (self::COUNTED_ELSEWHERE as $measure) {
            $its = $this->over($company, array_filter($plans, static fn (HeldPlan $one): bool => $one->subject->measure === $measure), $days, $currency);

            if ($its === null && $this->isSpentOn($company, $books, $measure, $currency)) {
                return self::notKnown('outlook_not_apart');
            }

            $sum = $its === null ? $sum : $sum->minus($its);
        }

        return $sum->isNegative() ? self::notKnown('outlook_not_apart') : Metric::estimated($sum, self::word('of_the_outlook', 'en'), [], self::word('of_the_outlook', 'ar'));
    }

    /**
     * What these plans are seen to come to in some days: of a period that is only partly in them, its share by the day.
     *
     * @param  array<HeldPlan>  $plans  of one figure and one set of books
     */
    private function over(LegalEntity $company, array $plans, DateRange $days, string $currency): ?Money
    {
        [$sum, $covered] = [Money::zero($currency), 0];

        foreach ($plans as $plan) {
            foreach ($this->outlooks->of($company, $plan) as $one) {
                $in = self::daysIn(max($one->planned->start, $days->startDate()), min($one->planned->end, $days->endDate()));

                if ($in === 0) {
                    continue;
                }

                $amount = $one->amount->money();

                if ($amount === null) {
                    return null;
                }

                $covered += $in;
                $sum = $sum->plus($amount->multipliedBy((string) $in)->dividedBy((string) self::daysIn($one->planned->start, $one->planned->end)));
            }
        }

        return $covered === $days->days() ? $sum : null;
    }

    /** @param  list<int>  $books */
    private function isSpentOn(LegalEntity $company, array $books, string $measure, string $currency): bool
    {
        $today = CarbonImmutable::parse($this->clock->today($company)->toDateString());
        $book = PlanSubject::bookOf($measure, null, $books);
        $months = $this->actuals->months(new PlanSubject((int) $company->id, $book, $measure, BudgetScope::COMPANY, PlanSubject::wholeKey($book)), $measure, $today->subMonths(self::MONTHS_BACK)->startOfMonth()->toDateString(), $today->toDateString(), $currency);

        return array_any($months, static fn (Metric $one): bool => $one->money()?->isPositive() === true);
    }

    private static function daysIn(string $from, string $to): int
    {
        return $from > $to ? 0 : (int) CarbonImmutable::parse($from)->diffInDays(CarbonImmutable::parse($to)) + 1;
    }

    private static function notKnown(string $why): Metric
    {
        return Metric::missing(Unavailable::NOBODY_RECORDED_IT, self::word($why, 'en'), self::word($why, 'ar'));
    }

    private static function word(string $key, string $locale): string
    {
        return (string) __('enterprise_whatif.ground.'.$key, locale: $locale);
    }
}
