<?php

declare(strict_types=1);

namespace App\Domain\Budgeting;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Business\ExpenseCategory;
use App\Domain\Business\ExpenseClassification;
use App\Domain\Business\RevenueCategory;
use App\Domain\Business\RevenueClassification;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\InvalidAnalyticsQuery;
use App\Domain\Intelligence\QueryEngine;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Budget;
use App\Models\User;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;

/**
 * Actual against plan — V3 §37's seven answers.
 *
 * §37 asks for "actual versus budget; variance; percentage achievement; budget consumption;
 * remaining budget; forecast year-end performance; overspending alerts". All seven come from here,
 * and every one of them is built on a figure this engine did not compute.
 *
 * ## The actual is not recomputed
 *
 * A budget's actual is read through `QueryEngine`, with the measure's own metric id and the scope's
 * own dimension — the identical path the explorer screen takes. So a marketing budget's actual is
 * the same number the expense breakdown publishes for marketing, to the fils, and an owner moving
 * between the two screens never finds two answers to one question. This is the §36 principle
 * applied again: the simulator reads its baseline from `FinanceMetrics` rather than recomputing it,
 * for exactly the same reason.
 *
 * It also means every refusal the engine can make arrives intact. A month before the imported
 * history reads `before_coverage` and not a 100% underspend; a company out of scope reads
 * `no_company_in_scope`; a measure the role does not open is never queried at all.
 *
 * ## Achievement and consumption are the same division, read opposite ways
 *
 * §37 names both. They are `actual ÷ budget`, and which word applies depends on whether the figure
 * is something to reach or something not to exceed — `BudgetMeasure::direction()`, read from the
 * metric registry. Publishing both keys for every budget would be two names for one number;
 * publishing the one that means something, and saying which it is, is the honest form.
 *
 * ## Nothing here is a forecast of the future except where it says so
 *
 * The year-end figure is a straight-line run rate and is published as `Metric::estimated` with a
 * basis that says so in both languages. §58 forbids fabricating forecasts, and a run rate offered
 * as a prediction would be one. Below a month of elapsed history it is withheld entirely, because
 * a fortnight extrapolated over a year is arithmetic rather than information.
 */
final class BudgetProgress
{
    /**
     * How many budget rows one call will measure.
     *
     * Each subject group costs one grouped query, so the real cost is the number of groups and not
     * the number of rows; a year of monthly budgets for one subject is twelve rows and one query.
     * The cap is here so that a pathological page — a hundred subjects at once — is refused by name
     * rather than served slowly.
     */
    public const MAX_BUDGETS = 240;

    /** A year-end run rate needs at least this much of the year behind it. */
    private const MIN_ELAPSED_DAYS_FOR_RUN_RATE = 28;

    private const RUN_RATE_BASIS = 'Straight-line run rate: the year to date, scaled to the whole year. Not a forecast of future trading, and not an accounting figure.';

    private const RUN_RATE_BASIS_AR = 'وتيرة خطية: ما تحقق من العام حتى تاريخه، موسَّعاً على العام كله. وليس تنبؤاً بالنشاط القادم ولا رقماً محاسبياً.';

    public function __construct(
        private readonly QueryEngine $engine,
        private readonly CurrencyConverter $converter,
    ) {}

    /**
     * Measure each budget against what actually happened.
     *
     * Budgets are grouped by subject and year, and each group is answered with one grained query.
     * Returned as a list of groups rather than a flat list of rows, because the year-end figure is
     * a property of the group and not of any one month in it.
     *
     * @param  list<Budget>  $budgets
     * @return array{groups: list<array<string, mixed>>, warnings: list<array<string, string>>}
     */
    public function measure(array $budgets, MetricContext $context, ?User $user): array
    {
        $warnings = [[
            'code' => 'a_budget_is_a_plan_and_not_a_record',
            'message' => 'Budget figures are this platform\'s own management plan. They are never written to Odoo and are never added to an accounting figure.',
            'message_ar' => 'أرقام الميزانية خطة إدارية خاصة بهذه المنصة. لا تُكتب إلى أودو أبداً ولا تُضاف إلى أي رقم محاسبي.',
        ]];

        if (count($budgets) > self::MAX_BUDGETS) {
            return [
                'groups' => [],
                'warnings' => [...$warnings, [
                    'code' => 'too_many_budgets_to_measure_at_once',
                    'message' => sprintf('At most %d budgets can be measured in one answer. Narrow the period or the company.', self::MAX_BUDGETS),
                    'message_ar' => sprintf('يمكن قياس %d ميزانية على الأكثر في إجابة واحدة. ضيّق الفترة أو الشركة.', self::MAX_BUDGETS),
                ]],
            ];
        }

        $groups = [];
        $grouped = $this->group($budgets);
        $years = $this->wholeYears($budgets);

        foreach ($grouped as $key => $members) {
            $groups[] = $this->answerGroup($members, $years[$key] ?? $members, $context, $user);
        }

        return ['groups' => $groups, 'warnings' => $warnings];
    }

    /** What happened in a year so far, read as a budget would be, for a subject that has none yet. */
    public function toDate(BudgetSubject $subject, int $year, MetricContext $context, ?User $user): Metric
    {
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, BusinessTime::zone());
        $today = BusinessTime::today();

        return $this->refusal($subject, $context, $user)
            ?? ($today->lessThan($start) ? self::notBegun() : null)
            ?? self::withoutAccounts($subject->companyId, $subject->scope, $subject->memberKey)
            ?? $this->actualBetween($subject, $start, $today->min($start->endOfYear()->startOfDay()), $context, $user);
    }

    /**
     * Every budget of the years the asked ones stand in, keyed as `group()` keys them.
     *
     * A reader looking at September is handed September's budget, and the plan of the year is still
     * all twelve. Which periods are listed is the reader's choice; what the year comes to is not.
     * Read under the model's own company scope, for the subjects asked about and no others.
     *
     * @param  list<Budget>  $budgets
     * @return array<string, list<Budget>>
     */
    private function wholeYears(array $budgets): array
    {
        if ($budgets === []) {
            return [];
        }

        $years = array_map(static fn (Budget $budget): int => $budget->period_start->year, $budgets);
        $among = static fn (string $column): array => array_values(array_unique(
            array_map(static fn (Budget $budget): string => (string) $budget->{$column}, $budgets),
        ));

        $all = Budget::query()
            ->whereIn('company_id', $among('company_id'))
            ->whereIn('measure', $among('measure'))
            ->whereIn('scope', $among('scope'))
            ->whereIn('member_key', $among('member_key'))
            ->whereIn('period_type', $among('period_type'))
            ->whereBetween('period_start', [min($years).'-01-01', max($years).'-12-31'])
            ->get()
            ->all();

        return $this->group($all);
    }

    /**
     * Budgets that can be answered with one query, keyed by what makes them one subject.
     *
     * The year is part of the key so that every group sits inside one calendar year, which is what
     * lets the group carry a year-end figure at all.
     *
     * @param  list<Budget>  $budgets
     * @return array<string, list<Budget>>
     */
    private function group(array $budgets): array
    {
        $groups = [];

        foreach ($budgets as $budget) {
            $key = implode('|', [
                $budget->company_id,
                $budget->measure,
                $budget->scope,
                $budget->member_key,
                $budget->period_type,
                $budget->period_start->year,
            ]);

            $groups[$key][] = $budget;
        }

        foreach ($groups as $key => $members) {
            usort($members, static fn (Budget $a, Budget $b): int => $a->period_start <=> $b->period_start);
            $groups[$key] = $members;
        }

        return $groups;
    }

    /**
     * @param  list<Budget>  $budgets  the periods asked about
     * @param  list<Budget>  $wholeYear  every period budgeted in the year they stand in
     * @return array<string, mixed>
     */
    private function answerGroup(array $budgets, array $wholeYear, MetricContext $context, ?User $user): array
    {
        $first = $budgets[0];
        $measure = (string) $first->measure;
        $subject = BudgetSubject::of(
            (int) $first->company_id,
            $measure,
            (string) $first->scope,
            (string) $first->member_key,
        );

        $identity = [
            'company_id' => (int) $first->company_id,
            /*
             * Only when the caller eager-loaded it. Reaching for the relation here would lazy-load
             * one company per group — which the application forbids outright in development, and
             * which would be a query per row in production. The endpoints load it; a caller that
             * does not gets the id and no name, which a screen already has.
             */
            'company' => $first->relationLoaded('company') ? $first->company?->displayName() : null,
            'measure' => $measure,
            'scope' => (string) $first->scope,
            'member_key' => (string) $first->member_key,
            'member_label' => $first->member_label,
            'member_label_ar' => $subject->memberLabelAr() ?? $first->member_label,
            'period_type' => (string) $first->period_type,
            'fiscal_year' => (int) $first->period_start->year,
            'direction' => BudgetMeasure::direction($measure),
            'measure_label' => BudgetMeasure::definition($measure)->label,
            'measure_label_ar' => BudgetMeasure::definition($measure)->labelAr,
            'currency' => $context->reportingCurrency,
        ];

        $refusal = $this->refusal($subject, $context, $user);

        if ($refusal !== null) {
            return [
                'subject' => $identity,
                'periods' => array_map(
                    fn (Budget $budget): array => $this->withheldPeriod($budget, $refusal),
                    $budgets,
                ),
                'year' => $this->withheldYear($wholeYear, $refusal),
            ];
        }

        $unknown = self::withoutAccounts($subject->companyId, $subject->scope, $subject->memberKey);
        $actuals = $unknown === null ? $this->actuals($subject, $budgets, $context, $user) : [];

        $periods = array_map(
            fn (Budget $budget): array => $this->period(
                $budget,
                $actuals[$this->bucketKeyFor($budget)] ?? $unknown ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE),
                $context,
            ),
            $budgets,
        );

        return [
            'subject' => $identity,
            'periods' => $periods,
            'year' => $this->year($subject, $wholeYear, $context, $user, $unknown),
        ];
    }

    /**
     * Why nothing can be said of a kind of expense or of revenue, or null where it can.
     *
     * The books know a kind only by the accounts an owner gave it. Until one is given, no line is of
     * that kind, and a nought beside the plan would read as money saved, or as nothing sold.
     */
    public static function withoutAccounts(int $company, string $scope, string $kind): ?Metric
    {
        return match (true) {
            $scope === BudgetScope::EXPENSE_CATEGORY
                && ExpenseCategory::isGivenByHand($kind) && ! ExpenseClassification::hasAccounts($company, $kind) => Metric::missing(
                    Unavailable::ACCOUNTS_NOT_CLASSIFIED,
                    'No account of the books was given to '.mb_strtolower(ExpenseCategory::catalogue()[$kind]['label']).' yet, so what was spent is not known.',
                    'لم يُحدَّد بعد أي حساب في الدفاتر لبند '.ExpenseCategory::catalogue()[$kind]['label_ar'].'، فما أُنفق عليه غير معروف.',
                ),
            $scope === BudgetScope::REVENUE_CATEGORY
                && RevenueCategory::isGivenByHand($kind) && ! RevenueClassification::hasAccounts($company, $kind) => Metric::missing(
                    Unavailable::ACCOUNTS_NOT_CLASSIFIED,
                    'No account of the books was given to '.mb_strtolower(RevenueCategory::catalogue()[$kind]['label']).' yet, so what was earned is not known.',
                    'لم يُحدَّد بعد أي حساب في الدفاتر لبند '.RevenueCategory::catalogue()[$kind]['label_ar'].'، فما تحقق منه غير معروف.',
                ),
            default => null,
        };
    }

    private static function notBegun(): Metric
    {
        return Metric::unavailable(Unavailable::NO_ACTIVITY, 'This year has not begun.', detailAr: 'لم تبدأ هذه السنة بعد.');
    }

    /**
     * Why this subject cannot be measured for this reader, if it cannot.
     *
     * The permission on the measure is checked before any query is built, so a reader without it
     * never reaches the engine and never learns from a timing difference that the budget exists.
     * The extra permission a payroll category carries is checked the same way.
     */
    private function refusal(BudgetSubject $subject, MetricContext $context, ?User $user): ?Metric
    {
        if (! $context->hasCompanies()) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! in_array($subject->companyId, $context->companyIds, true)) {
            return Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! BudgetMeasure::isReadableBy($user, $subject->measure)) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        $extra = $subject->extraPermission();

        if ($extra !== null && ! ($user?->hasPermission($extra) ?? $context->can($extra))) {
            return Metric::unavailable(Unavailable::NOT_PERMITTED);
        }

        return null;
    }

    /**
     * One grained query over the group's whole span, read back as bucket => actual.
     *
     * The grain is the budgets' own period type, so each budget's period is exactly one bucket.
     * `QueryEngine` fills the axis itself, which is why a month with no postings comes back as a
     * measured nought inside the imported history and as `before_coverage` outside it — the one
     * distinction a budget comparison cannot afford to get wrong, because an unread month looks
     * identical to a month that spent nothing.
     *
     * @param  list<Budget>  $budgets
     * @return array<string, Metric>
     */
    private function actuals(BudgetSubject $subject, array $budgets, MetricContext $context, ?User $user): array
    {
        $start = CarbonImmutable::parse($budgets[0]->period_start->toDateString(), BusinessTime::zone());
        $end = CarbonImmutable::parse(
            end($budgets)->period_end->toDateString(),
            BusinessTime::zone(),
        );

        $range = DateRange::of($start, $end, (string) $budgets[0]->period_type);
        $scoped = $context->withRange($range)->withCompanies([$subject->companyId]);

        try {
            $query = AnalyticsQuery::asked([
                'metrics' => [$subject->measure],
                'dimensions' => [],
                'grain' => (string) $budgets[0]->period_type,
                'filters' => $subject->filters(),
                // Every bucket is wanted, and the group cannot hold more than a year of them.
                'limit' => AnalyticsQuery::MAX_LIMIT,
                // The totals row would be a second statement over the same rows, and nothing here
                // reads it: the year figure is asked separately, over a different period.
                'totals' => false,
            ], $user, $scoped);
        } catch (InvalidAnalyticsQuery $e) {
            return [];
        }

        $result = $this->engine->run($query, $scoped);
        $actuals = [];

        foreach ($result->rows as $row) {
            if ($row->bucket === null) {
                continue;
            }

            $actuals[(string) $row->bucket] = $row->metrics[$subject->measure]
                ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        return $actuals;
    }

    /** The bucket `QueryEngine` publishes for this budget's period. */
    private function bucketKeyFor(Budget $budget): string
    {
        return CarbonImmutable::parse($budget->period_start->toDateString(), BusinessTime::zone())
            ->startOfDay()
            ->toDateTimeString();
    }

    /**
     * One period's answer: §37's first five figures.
     *
     * @return array<string, mixed>
     */
    private function period(Budget $budget, Metric $actual, MetricContext $context): array
    {
        $direction = BudgetMeasure::direction((string) $budget->measure);
        $planned = $this->planned($budget, $context);
        $shape = self::shapeOf($budget);

        $row = [
            'id' => (int) $budget->id,
            'budget_plan_id' => $budget->budget_plan_id === null ? null : (int) $budget->budget_plan_id,
            'period' => $shape,
            'note' => $budget->note,
            'budget_version_id' => $budget->budget_version_id === null ? null : (int) $budget->budget_version_id,
            'alert_at_percent' => (int) $budget->alert_at_percent,
            'set_in' => [
                'amount' => (string) $budget->amount,
                'currency' => (string) $budget->currency_code,
            ],
            'budget' => $planned,
            'actual' => $actual,
        ];

        return [...$row, ...Compared::of($planned, $actual, $direction, $shape, (int) $budget->alert_at_percent)];
    }

    /**
     * The budget amount in the reader's reporting currency.
     *
     * Converted at the period's start, which is the rate that was current when the plan was made.
     * A budget set in dirhams for a dinar-reporting owner is the one case where this matters, and
     * a missing rate is reported rather than guessed — §58 again.
     */
    private function planned(Budget $budget, MetricContext $context): Metric
    {
        $sum = new MoneySum($context->reportingCurrency, $this->converter);

        $sum->add(
            (string) $budget->amount,
            (string) $budget->currency_code,
            CarbonImmutable::parse($budget->period_start->toDateString(), BusinessTime::zone()),
            (int) $budget->company_id,
        );

        if (! $sum->isComplete()) {
            return Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary(), [], $sum->failureSummaryAr());
        }

        return Metric::ok($sum->total());
    }

    /** @return array<string, mixed> */
    private static function shapeOf(Budget $budget): array
    {
        return Compared::shape((string) $budget->period_type, $budget->period_start->toDateString(), $budget->period_end->toDateString());
    }

    /**
     * The year's plan, what has happened against it, and where a run-rate would end it.
     *
     * §37's "forecast year-end performance". One extra query, over the year to date rather than
     * over the budgets' own periods — a year-to-date figure is not the sum of the months already
     * read, because the current month is only part read.
     *
     * @param  list<Budget>  $budgets
     * @param  Metric|null  $unknown  why what was spent cannot be read, where it cannot
     * @return array<string, mixed>
     */
    private function year(BudgetSubject $subject, array $budgets, MetricContext $context, ?User $user, ?Metric $unknown): array
    {
        $fiscalYear = (int) $budgets[0]->period_start->year;
        $direction = BudgetMeasure::direction($subject->measure);
        $yearStart = CarbonImmutable::create($fiscalYear, 1, 1, 0, 0, 0, BusinessTime::zone());
        $yearEnd = $yearStart->endOfYear()->startOfDay();
        $today = BusinessTime::today();

        $planned = new MoneySum($context->reportingCurrency, $this->converter);

        foreach ($budgets as $budget) {
            $planned->add(
                (string) $budget->amount,
                (string) $budget->currency_code,
                CarbonImmutable::parse($budget->period_start->toDateString(), BusinessTime::zone()),
                (int) $budget->company_id,
            );
        }

        $plan = $planned->isComplete()
            ? Metric::ok($planned->total(), ['periods' => count($budgets)])
            : Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $planned->failureSummary(), [], $planned->failureSummaryAr());

        $asOf = $today->greaterThan($yearEnd) ? $yearEnd : $today;
        $elapsedDays = $today->lessThan($yearStart) ? 0 : (int) $yearStart->diffInDays($asOf) + 1;
        $yearDays = (int) $yearStart->diffInDays($yearEnd) + 1;

        $shape = [
            'fiscal_year' => $fiscalYear,
            'start' => $yearStart->toDateString(),
            'end' => $yearEnd->toDateString(),
            'days_total' => $yearDays,
            'days_elapsed' => $elapsedDays,
            'periods_budgeted' => count($budgets),
        ];

        if ($elapsedDays === 0) {
            $notYet = self::notBegun();

            return [
                ...$shape,
                'budget' => $plan,
                'actual_to_date' => $notYet,
                $direction === BudgetMeasure::DIRECTION_EARN ? 'achievement_percent' : 'consumption_percent' => $notYet,
                'remaining' => $plan,
                'forecast' => $notYet,
                'forecast_variance' => $notYet,
                'forecast_favourable' => null,
            ];
        }

        $actual = $unknown ?? $this->actualBetween($subject, $yearStart, $asOf, $context, $user);

        if (! $plan->isAvailable() || ! $actual->isAvailable()) {
            $because = Compared::because($plan, $actual);

            return [
                ...$shape,
                'budget' => $plan,
                'actual_to_date' => $actual,
                $direction === BudgetMeasure::DIRECTION_EARN ? 'achievement_percent' : 'consumption_percent' => $because,
                'remaining' => $because,
                'forecast' => $because,
                'forecast_variance' => $because,
                'forecast_favourable' => null,
            ];
        }

        /** @var Money $planMoney */
        $planMoney = $plan->money();
        /** @var Money $actualMoney */
        $actualMoney = $actual->money();

        $forecast = $this->runRate($actualMoney, $elapsedDays, $yearDays)->asSureAs($actual);
        $forecastMoney = $forecast->money();

        return [
            ...$shape,
            'budget' => $plan,
            'actual_to_date' => $actual,
            $direction === BudgetMeasure::DIRECTION_EARN ? 'achievement_percent' : 'consumption_percent' => Compared::ratio($actualMoney, $planMoney)->asSureAs($plan, $actual),
            'remaining' => Metric::ok($planMoney->minus($actualMoney))->asSureAs($plan, $actual),
            'forecast' => $forecast,
            'forecast_variance' => $forecastMoney === null
                ? Compared::withhold($forecast)
                : Metric::ok($forecastMoney->minus($planMoney), ['basis' => $forecast->meta['basis'] ?? null])
                    ->asSureAs($plan, $forecast),
            'forecast_favourable' => $forecastMoney === null ? null : Compared::isFavourable($direction, $forecastMoney->minus($planMoney)),
        ];
    }

    /**
     * The year to date, scaled to the whole year.
     *
     * Withheld below a month of elapsed history: a fortnight multiplied by twenty-six is not a
     * forecast, and `insufficient_history` says exactly that rather than publishing a figure an
     * owner would act on.
     */
    private function runRate(Money $actual, int $elapsedDays, int $yearDays): Metric
    {
        if ($elapsedDays < self::MIN_ELAPSED_DAYS_FOR_RUN_RATE) {
            return Metric::unavailable(
                Unavailable::INSUFFICIENT_HISTORY,
                sprintf(
                    'Only %d of %d days of the year have passed. A run rate needs at least %d.',
                    $elapsedDays,
                    $yearDays,
                    self::MIN_ELAPSED_DAYS_FOR_RUN_RATE,
                ),
                detailAr: sprintf(
                    'أيام السنة %d، وما مضى منها %d فقط. ويلزم مضيّ %d يوماً على الأقل لحساب وتيرة خطية.',
                    $yearDays,
                    $elapsedDays,
                    self::MIN_ELAPSED_DAYS_FOR_RUN_RATE,
                ),
            );
        }

        if ($elapsedDays >= $yearDays) {
            return Metric::ok($actual, ['basis' => 'whole_year']);
        }

        $value = $actual->amount
            ->multipliedBy((string) $yearDays)
            ->dividedBy((string) $elapsedDays, Money::SCALE, RoundingMode::HalfUp);

        return Metric::estimated(
            Money::of((string) $value, $actual->currency),
            self::RUN_RATE_BASIS,
            ['basis' => 'straight_line', 'days_elapsed' => $elapsedDays, 'days_total' => $yearDays],
            self::RUN_RATE_BASIS_AR,
        );
    }

    /** One ungrained figure over an arbitrary window, for the year-to-date reading. */
    private function actualBetween(
        BudgetSubject $subject,
        CarbonImmutable $start,
        CarbonImmutable $end,
        MetricContext $context,
        ?User $user,
    ): Metric {
        $range = DateRange::of($start, $end, 'year_to_date');
        $scoped = $context->withRange($range)->withCompanies([$subject->companyId]);

        try {
            $query = AnalyticsQuery::asked([
                'metrics' => [$subject->measure],
                'dimensions' => [],
                'filters' => $subject->filters(),
                'limit' => 1,
                'totals' => true,
            ], $user, $scoped);
        } catch (InvalidAnalyticsQuery $e) {
            return Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
        }

        $result = $this->engine->run($query, $scoped);

        return $result->totals[$subject->measure] ?? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE);
    }

    /**
     * @param  list<Budget>  $budgets
     * @return array<string, mixed>
     */
    private function withheldYear(array $budgets, Metric $refusal): array
    {
        $direction = BudgetMeasure::direction((string) $budgets[0]->measure);
        $yearStart = CarbonImmutable::create((int) $budgets[0]->period_start->year, 1, 1, 0, 0, 0, BusinessTime::zone());

        return [
            'fiscal_year' => (int) $budgets[0]->period_start->year,
            'start' => $yearStart->toDateString(),
            'end' => $yearStart->endOfYear()->startOfDay()->toDateString(),
            'days_total' => (int) $yearStart->diffInDays($yearStart->endOfYear()->startOfDay()) + 1,
            'days_elapsed' => 0,
            'periods_budgeted' => count($budgets),
            'budget' => $refusal,
            'actual_to_date' => $refusal,
            $direction === BudgetMeasure::DIRECTION_EARN ? 'achievement_percent' : 'consumption_percent' => $refusal,
            'remaining' => $refusal,
            'forecast' => $refusal,
            'forecast_variance' => $refusal,
            'forecast_favourable' => null,
        ];
    }

    /** @return array<string, mixed> */
    private function withheldPeriod(Budget $budget, Metric $refusal): array
    {
        $direction = BudgetMeasure::direction((string) $budget->measure);

        return [
            'id' => (int) $budget->id,
            'budget_plan_id' => $budget->budget_plan_id === null ? null : (int) $budget->budget_plan_id,
            'period' => self::shapeOf($budget),
            'note' => null,
            'budget_version_id' => null,
            'alert_at_percent' => (int) $budget->alert_at_percent,
            'set_in' => null,
            'budget' => $refusal,
            'actual' => $refusal,
            'variance' => $refusal,
            'variance_percent' => $refusal,
            $direction === BudgetMeasure::DIRECTION_EARN ? 'achievement_percent' : 'consumption_percent' => $refusal,
            'remaining' => $refusal,
            'expected_to_date' => $refusal,
            'favourable' => null,
            'status' => 'unknown',
        ];
    }
}
