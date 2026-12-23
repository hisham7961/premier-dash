<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Definition;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Kpi\InventoryMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\BudgetProgress;
use App\Domain\Business\Subscriptions\RenewalSchedule;
use App\Domain\Business\Subscriptions\SubscriptionCohorts;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Intelligence\Abc\AbcEngine;
use App\Domain\Intelligence\Abc\AbcEntry;
use App\Domain\Intelligence\Abc\AbcRanking;
use App\Domain\Intelligence\Abc\AbcThresholds;
use App\Domain\Intelligence\AnalyticsQuery;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\Forecast\Outlook;
use App\Domain\Intelligence\Forecast\Projection;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Reorder\ReorderEngine;
use App\Domain\Intelligence\Reorder\ReorderRecommendation;
use App\Domain\Intelligence\WhatIf\ScenarioComparison;
use App\Domain\Intelligence\WhatIf\ScenarioLibrary;
use App\Domain\Quality\Finding;
use App\Domain\Quality\QualityCenter;
use App\Domain\Quality\QualityScope;
use App\Models\AiBenchmarkCase;
use App\Models\Budget;
use App\Models\ReconciliationCheck;
use App\Models\SyncCompletenessCheck;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The rows of a report whose figures do not come from the mirror.
 *
 * `RecordSource` lists records Odoo sent: orders, invoices, stock. These are the other kind —
 * an engine's answer (the subscription bridge, the quality checks, budget variance) or this
 * platform's own record of what it did (a reconciliation pass, a completeness check, a model
 * evaluation). They are reports in the same Centre, with the same filters, the same columns,
 * the same export, because the owner should not have to learn which of their questions happens
 * to be answered by a table and which by an engine.
 *
 * Two rules hold throughout, and they are the reason this is a class rather than a few
 * closures. Every query filters on `company_id` against the scope the request resolved, not
 * against anything the caller passed — a report is not a way around the company boundary. And
 * no figure is computed here: each method asks the engine that owns the figure, so a variance
 * in a report equals the variance on the budget screen rather than resembling it.
 */
final class EngineRows
{
    /** The states of a figure that is printed where the row also says how sure it is. */
    private const STATED = ['ok', 'estimated'];

    /** Buckets projected past the measured history, for the outlook report. */
    private const FORECAST_HORIZON = 6;

    /** Days of cash timeline the report prints: the middle of the screen's three presets. */
    private const CASH_HORIZON_DAYS = 60;

    public function __construct(
        private readonly CompanyContext $companies,
        private readonly BudgetProgress $budgets,
        private readonly AbcEngine $abc,
        private readonly ReorderEngine $reorder,
        private readonly InventoryMetrics $inventory,
        private readonly Outlook $outlook,
        private readonly CashFlowEngine $cash,
        private readonly ScenarioLibrary $scenarios,
        private readonly ScenarioComparison $comparison,
    ) {}

    /**
     * Contracts Odoo expects to bill next.
     *
     * The window is forward-looking and deliberately ignores the period on the page: a renewal
     * due next week is due next week whichever month is being read. `RenewalSchedule` is the same
     * detector the dashboard panel and the assistant's tool use.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function subscriptionRenewals(array $filters): array
    {
        $window = RenewalSchedule::make()->dueWithin(
            $this->companies->ids(),
            RenewalSchedule::MAX_DAYS,
            (string) ($filters['currency'] ?? ''),
        );

        return array_map(
            static fn (array $row): array => [
                'id' => $row['order_id'],
                'due_on' => $row['due_on'],
                'days_until' => $row['days_until'],
                'customer_name' => $row['customer_name'],
                'order_name' => $row['order_name'],
                'plan_name' => $row['plan_name'],
                'subscription_state' => $row['subscription_state'],
                'recurring_monthly' => $row['recurring_monthly'],
                'recurring_currency' => $row['recurring_currency'],
                'ends_on' => $row['ends_on'],
            ],
            /*
             * The backlog first, then the window, which keeps "soonest first" across both.
             * `RenewalSchedule::dueWithin()` now partitions what bills before today from what
             * bills inside the window, and this report's own description promises the ones
             * whose date has already passed — so reading only `renewals` would have dropped
             * every overdue row out of the file while the description still named them.
             */
            [...($window['overdue_renewals'] ?? []), ...($window['renewals'] ?? [])],
        );
    }

    /**
     * The recurring-revenue bridge and the four retention rates, as a list of figures.
     *
     * A bridge is six amounts that must add up, which is a shape a report's rows cannot carry;
     * printed as one figure per row, with the identity stated in the methodology, it stays
     * readable in a spreadsheet and in a PDF. An uncovered window reports every figure as
     * unavailable with the reason rather than as nought.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function subscriptionMovement(array $filters): array
    {
        $range = DateRange::of($filters['from'], $filters['to']);
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);
        $bridge = SubscriptionMovement::make()->bridge($context, $range);

        $currency = (string) ($bridge['currency'] ?? $filters['currency'] ?? '');
        $available = (bool) ($bridge['available'] ?? false);
        $reason = $bridge['reason'] ?? null;

        // The reason an uncovered window gives, in both languages. `reason` is a code the
        // coverage engine writes; the sentence beside it is what a reader needs.
        $reasonEn = $bridge['detail'] ?? $reason;
        $reasonAr = $bridge['detail_ar'] ?? $reason;

        // What no rate could convert is in none of the figures, and each of them says so.
        $measured = ($bridge['is_complete'] ?? true) ? 'ok' : 'partial';
        $shortOf = $bridge['incomplete'] ?? null;
        $shortOfAr = $bridge['incomplete_ar'] ?? null;

        /*
         * The figure is a code, not a sentence: `StatusLabels::BRIDGE_FIGURE` holds the words,
         * so the Arabic export says «الإيراد المتكرر في البداية» where the English says
         * "Recurring revenue at the start" instead of both saying the English.
         */
        $money = static fn (string $id): array => [
            'id' => $id,
            'figure' => $id,
            'state' => $available ? $measured : 'unavailable',
            'value' => $available ? ($bridge[$id] ?? null) : null,
            'currency' => $currency,
            'unit' => $currency,
            'reason' => $available ? $shortOf : $reasonEn,
            'reason_ar' => $available ? $shortOfAr : $reasonAr,
        ];

        $rows = [
            $money('opening'),
            $money('new'),
            $money('expansion'),
            $money('contraction'),
            $money('churned'),
            $money('closing'),
        ];

        /*
         * The rates are plain strings or nulls, which is what `SubscriptionMovement` publishes
         * and has always published. This block used to read each one as an array of
         * `{state, value, reason}`, so `is_array()` was false every time and all four printed as
         * `unavailable` with value null and — because `$available` is true — no reason at all, on
         * every COVERED window. The only case any test asserted was an uncovered one, where the
         * same code happens to give the right answer.
         *
         * Three ways a rate can be empty, and the row now says which: the window was not covered
         * at all; the four rates were withheld because too many renewals could not be matched to
         * a successor, which is the owner's decision of 2026-12-19 and whose `rates_reason` names
         * the counts; or the rate's own denominator was nought.
         */
        $rates = is_array($bridge['rates'] ?? null) ? $bridge['rates'] : [];
        $withheld = ($bridge['rates_withheld'] ?? false) === true;

        foreach (['gross_revenue_retention', 'net_revenue_retention', 'revenue_churn', 'customer_churn'] as $id) {
            $value = $rates[$id] ?? null;

            [$why, $whyAr] = match (true) {
                ! $available => [$reasonEn, $reasonAr],
                $withheld => [$bridge['rates_reason'] ?? null, $bridge['rates_reason_ar'] ?? null],
                default => [
                    'No subscription was billing at the start of the period, so there is no opening book to measure retention against.',
                    'لم يكن أي اشتراك يُفوتر في بداية المدة، فلا دفتر افتتاح يُقاس عليه الاحتفاظ.',
                ],
            };

            $rows[] = [
                'id' => $id,
                'figure' => $id,
                'state' => $value === null ? 'unavailable' : $measured,
                'value' => $value,
                'currency' => '',
                'unit' => '%',
                'reason' => $value === null ? $why : $shortOf,
                'reason_ar' => $value === null ? $whyAr : $shortOfAr,
            ];
        }

        return $rows;
    }

    /**
     * Cohort retention, one row per cohort per month after it started.
     *
     * A month before this platform began observing is `unobserved`, never a retention of nought:
     * the two look nothing alike to a business and are never printed alike.
     *
     * @return list<array<string, mixed>>
     */
    public function subscriptionRetention(): array
    {
        $answer = SubscriptionCohorts::retention($this->companies->ids(), SubscriptionCohorts::HORIZON_MONTHS);
        $rows = [];

        foreach ($answer['cohorts'] ?? [] as $cohort) {
            foreach ($cohort['periods'] ?? [] as $period) {
                $observed = (bool) ($period['observed'] ?? false);
                $retained = $period['retention_percent'] ?? null;

                $rows[] = [
                    'id' => $cohort['cohort'].':'.($period['offset'] ?? ''),
                    'cohort' => $cohort['cohort'],
                    'subscriptions' => $cohort['subscriptions'],
                    'customers' => $cohort['customers'],
                    'month' => $period['offset'] ?? null,
                    // The percentage, or nothing at all. An unobserved month carries no figure
                    // rather than a nought, and the state column beside it says which it is.
                    'retained' => $retained === null ? null : $retained.'%',
                    'state' => $observed ? 'observed' : 'unobserved',
                ];
            }
        }

        return $rows;
    }

    /**
     * Each budget against the figure it is measured by.
     *
     * `BudgetProgress` is the screen's own engine, and it is given the reader so that a budget
     * about a figure their role does not open is withheld with its reason rather than measured.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function budgetVariance(array $filters, User $user): array
    {
        $range = DateRange::of($filters['from'], $filters['to']);
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);

        $budgets = Budget::query()
            ->with('company')
            ->where('period_start', '<=', $range->endDate())
            ->where('period_end', '>=', $range->startDate())
            ->orderBy('company_id')
            ->orderBy('measure')
            ->orderBy('period_start')
            ->limit(BudgetProgress::MAX_BUDGETS)
            ->get()
            ->all();

        $answer = $this->budgets->measure($budgets, $context, $user);
        $rows = [];

        foreach ($answer['groups'] ?? [] as $group) {
            $subject = is_array($group['subject'] ?? null) ? $group['subject'] : [];

            foreach ($group['periods'] ?? [] as $period) {
                $rows[] = [
                    'id' => ($subject['measure'] ?? '').':'.($subject['member_key'] ?? '').':'.($period['period']['start'] ?? ''),
                    'company' => $subject['company'] ?? null,
                    'measure' => $subject['measure_label'] ?? ($subject['measure'] ?? null),
                    'measure_ar' => $subject['measure_label_ar'] ?? ($subject['measure'] ?? null),
                    'member' => $subject['member_label'] ?? ($subject['scope'] ?? null),
                    'member_ar' => $subject['member_label_ar'] ?? ($subject['member_label'] ?? ($subject['scope'] ?? null)),
                    'period' => $this->periodLabel($period['period'] ?? null),
                    // An estimate is printed, with what makes it one in the last column.
                    'budget' => $this->amount($period['budget'] ?? null, self::STATED),
                    'actual' => $this->amount($period['actual'] ?? null, self::STATED),
                    'variance' => $this->amount($period['variance'] ?? null, self::STATED),
                    'variance_percent' => $this->percent($period['variance_percent'] ?? null, self::STATED),
                    'reservation' => $this->reservation($period['variance'] ?? null, 'en'),
                    'reservation_ar' => $this->reservation($period['variance'] ?? null, 'ar'),
                    'currency' => $subject['currency'] ?? ($filters['currency'] ?? ''),
                    'status' => (string) ($period['status'] ?? 'unknown'),
                ];
            }
        }

        return $rows;
    }

    /**
     * What the quality checks can tell about the data in this reader's scope, run now.
     *
     * Confirmed findings first, then warnings, then the checks that could not be completed. An
     * incomplete check is listed: it is not a clean result and is never printed as one.
     *
     * @return list<array<string, mixed>>
     */
    public function dataQuality(User $user): array
    {
        $report = QualityCenter::make()->report(QualityScope::of($user, $this->companies->ids()));
        $rows = [];
        $n = 0;

        foreach (['confirmed' => Finding::CONFIRMED, 'warnings' => Finding::WARNING, 'unknowns' => Finding::UNKNOWN] as $list => $state) {
            foreach ($report[$list] as $finding) {
                /** @var Finding $finding */
                $rows[] = [
                    'id' => ++$n,
                    'severity' => $finding->severity,
                    'state' => $state,
                    'check' => $finding->check,
                    'title' => $finding->title['en'] ?? '',
                    'title_ar' => $finding->title['ar'] ?? '',
                    'detail' => $finding->detail['en'] ?? '',
                    'detail_ar' => $finding->detail['ar'] ?? '',
                    'company' => $finding->company,
                    'connection' => $finding->connection,
                    'affected_metrics' => $this->metricNames($finding->affectedMetrics, false),
                    'affected_metrics_ar' => $this->metricNames($finding->affectedMetrics, true),
                    'remediation' => $finding->remediation['en'] ?? '',
                    'remediation_ar' => $finding->remediation['ar'] ?? '',
                ];
            }
        }

        return $rows;
    }

    /** Completeness checks for the companies in scope, newest first. */
    public function syncCompleteness(): Builder
    {
        return SyncCompletenessCheck::query()
            ->select('sync_completeness_checks.*')
            ->selectRaw('c.name as company_name')
            ->leftJoin('companies as c', 'c.id', '=', 'sync_completeness_checks.company_id')
            ->whereIn('sync_completeness_checks.company_id', $this->companies->ids());
    }

    /** Reconciliation comparisons for the companies in scope, newest first. */
    public function reconciliation(): Builder
    {
        return ReconciliationCheck::query()
            ->select('reconciliation_checks.*')
            ->selectRaw('c.name as company_name')
            ->leftJoin('companies as c', 'c.id', '=', 'reconciliation_checks.company_id')
            ->whereIn('reconciliation_checks.company_id', $this->companies->ids());
    }

    /**
     * Benchmark cases, for runs whose companies are all inside this reader's scope.
     *
     * A run names the companies whose figures it exercised. A reader is shown a case only where
     * every one of those companies is in their own scope, so an evaluation run over the whole
     * business is not readable from inside one company's account.
     */
    public function benchmarkCases(): Builder
    {
        $scope = $this->companies->ids();

        return AiBenchmarkCase::query()
            ->whereHas('run', function (Builder $run) use ($scope): void {
                $run->whereRaw(
                    'not exists (select 1 from jsonb_array_elements_text(coalesce(company_ids, \'[]\'::jsonb)) as c(id) where c.id::bigint <> all(?))',
                    ['{'.implode(',', $scope === [] ? [0] : $scope).'}'],
                );
            })
            ->with('run');
    }

    /**
     * Products ranked by contribution, with the class each falls in.
     *
     * The same engine the ABC screen asks, on the same figure: a product is classified on the
     * revenue the dashboard shows for it, and the shares are shares of the engine's own total
     * rather than one this report added up for itself.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function abcAnalysis(array $filters, User $user): array
    {
        $range = DateRange::of($filters['from'], $filters['to']);
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);

        $query = AnalyticsQuery::fromArray(
            [
                'metrics' => ['revenue'],
                'dimensions' => ['product'],
                'sort' => 'revenue',
                'direction' => 'desc',
                'limit' => AnalyticsQuery::MAX_LIMIT,
            ],
            $user,
            $range,
        );

        $answer = $this->abc->run($query, $context, AbcThresholds::default());
        /** @var AbcRanking $ranking */
        $ranking = $answer['ranking'];

        if (! $ranking->available) {
            return [];
        }

        $rows = [];

        foreach ($ranking->entries as $entry) {
            /** @var AbcEntry $entry */
            $value = $entry->metric->isAvailable() ? $entry->metric->decimal() : null;

            $rows[] = [
                'id' => $entry->rank ?? count($rows) + 1,
                'rank' => $entry->rank,
                'product' => $entry->labels['product'] ?? '',
                'class' => $entry->class,
                'revenue' => $value === null ? null : (string) $value,
                'currency' => $context->reportingCurrency,
                'share' => $entry->share === null ? null : (string) $entry->share.'%',
                'cumulative' => $entry->cumulative === null ? null : (string) $entry->cumulative.'%',
            ];
        }

        return $rows;
    }

    /**
     * What the reorder engine suggests buying, for the products it already watches.
     *
     * The product list is the low-stock list the screen opens on, so the report answers the
     * same question without asking the reader to name two hundred products. Nothing here writes
     * to Odoo and nothing raises a purchase order: these are recommendations.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function smartReorder(array $filters): array
    {
        $range = DateRange::of($filters['from'], $filters['to']);
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);

        $products = array_values(array_unique(array_map(
            static fn (array $row): int => (int) $row['product_id'],
            $this->inventory->lowStock($context, ReorderEngine::MAX_PRODUCTS),
        )));

        if ($products === []) {
            return [];
        }

        $rows = [];

        foreach ($this->reorder->recommend($products, $context) as $byProduct) {
            foreach ($byProduct as $recommendation) {
                /** @var ReorderRecommendation $recommendation */
                $rows[] = [
                    'id' => $recommendation->productId.':'.$recommendation->companyId,
                    'product' => $recommendation->productName,
                    'risk' => $recommendation->risk,
                    'on_hand' => self::decimal($recommendation->position->onHand),
                    'cover_days' => $recommendation->coverDays,
                    'demand_per_day' => $recommendation->demand->available
                        ? (string) $recommendation->demand->perDay()
                        : null,
                    'reorder_point' => self::decimal($recommendation->reorderPoint),
                    'suggested_quantity' => self::decimal($recommendation->suggestedQuantity),
                    'depletion_date' => $recommendation->depletionDate,
                    'order_by' => $recommendation->recommendedOrderDate,
                ];
            }
        }

        return $rows;
    }

    /**
     * Measured history and the projection that follows it, bucket by bucket.
     *
     * One series — revenue — because a report has one set of columns and the figure every
     * business here records is that one. The Outlook screen projects any figure in the
     * registry; this report is the printable form of the default question.
     *
     * Each row says whether it is measured or projected. A projected row carries its interval;
     * a measured one carries none, because a measurement has no interval.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function demandForecast(array $filters, User $user): array
    {
        $range = DateRange::of($filters['from'], $filters['to']);
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);
        $grain = Grain::suggest($range);

        $query = AnalyticsQuery::fromArray(
            [
                'metrics' => ['revenue'],
                'grain' => $grain,
                'limit' => AnalyticsQuery::MAX_LIMIT,
                'sort' => 'time',
                'direction' => 'desc',
            ],
            $user,
            $range,
        );

        $answer = $this->outlook->project($query, $context, $grain, self::FORECAST_HORIZON);
        $rows = [];

        foreach ($answer['history'] ?? [] as $point) {
            $rows[] = [
                'id' => 'h:'.($point['bucket'] ?? count($rows)),
                'bucket' => $point['bucket'] ?? null,
                'basis' => ($point['state'] ?? null) === 'estimated' ? 'estimated' : 'measured',
                'value' => $point['value'] ?? null,
                'low' => null,
                'high' => null,
                'method' => null,
                'currency' => $context->reportingCurrency,
            ];
        }

        /*
         * `projection` is a Projection object, not an array: it carries the method it chose, the
         * accuracy it measured and whether an interval may be shown at all. An unavailable
         * projection contributes no rows, and its reason is already on the report's own meta —
         * printing a flat nought per future bucket would be a forecast of nothing presented as
         * a forecast of nought.
         */
        $projection = $answer['projection'] ?? null;

        if (! $projection instanceof Projection || ! $projection->available) {
            return $rows;
        }

        foreach ($projection->points as $point) {
            $rows[] = [
                'id' => 'p:'.($point['bucket'] ?? count($rows)),
                'bucket' => $point['bucket'] ?? null,
                'basis' => 'projected',
                'value' => $point['value'] ?? null,
                // Only where the method had errors to measure a band from. A band drawn without
                // one would be a confidence nobody computed.
                'low' => $projection->intervalShown ? ($point['lower'] ?? null) : null,
                'high' => $projection->intervalShown ? ($point['upper'] ?? null) : null,
                'method' => $projection->method,
                'currency' => $context->reportingCurrency,
            ];
        }

        return $rows;
    }

    /**
     * The cash timeline: what is expected in, what is expected out, and the balance that leaves.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function cashFlowForecast(array $filters): array
    {
        $range = DateRange::of($filters['from'], $filters['to']);
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);

        $days = self::CASH_HORIZON_DAYS;
        $statement = $this->cash->statement(
            $context,
            Horizon::of($range->start, $days, Horizon::suggestGrain($days)),
        );

        $rows = [];

        foreach ($statement->buckets as $bucket) {
            $rows[] = [
                'id' => (string) ($bucket['bucket'] ?? count($rows)),
                'bucket' => $bucket['bucket'] ?? null,
                'opening' => $this->amount($bucket['opening'] ?? null),
                'inflow' => $this->amount($bucket['inflow'] ?? null),
                'outflow' => $this->amount($bucket['outflow'] ?? null),
                'tax_in_outflow' => $this->amount($bucket['tax_in_outflow'] ?? null),
                'closing' => $this->amount($bucket['closing'] ?? null),
                // The titles of these three say that they are worked out, so an estimate is what belongs there.
                'tax_worked_out' => $this->amount($bucket['tax_worked_out'] ?? null, self::STATED),
                'legal_costs_agreed' => $this->amount($bucket['legal_costs_agreed'] ?? null, self::STATED),
                'closing_with_assumptions' => $this->amount($bucket['closing_with_assumptions'] ?? null, self::STATED),
                'currency' => $context->reportingCurrency,
            ];
        }

        return $rows;
    }

    /**
     * Saved scenarios side by side: the baseline figure, the simulated one, and the difference.
     *
     * Every figure in these rows is simulated. The library is read for this reader, so a
     * scenario somebody else saved and did not share is not in the comparison at all.
     *
     * @param  array<string, mixed>  $filters
     * @return list<array<string, mixed>>
     */
    public function scenarioComparison(array $filters, User $user): array
    {
        $range = DateRange::of($filters['from'], $filters['to']);
        $context = MetricContext::from($this->companies, $range, $filters['currency'] ?? null);

        $saved = $this->scenarios->all($user)->take(ScenarioLibrary::COMPARISON_LIMIT)->all();

        if ($saved === []) {
            return [];
        }

        $answer = $this->comparison->compare($saved, $context, $user, array_map(
            static fn ($scenario): int => (int) $scenario->id,
            $saved,
        ));

        $rows = [];

        foreach ($answer['scenarios'] ?? [] as $entry) {
            $name = (string) ($entry['name'] ?? '');
            $baseline = is_array($entry['figures'] ?? null) ? $entry['figures'] : [];
            $simulated = is_array($entry['scenario'] ?? null) ? $entry['scenario'] : [];
            $impact = is_array($entry['impact'] ?? null) ? $entry['impact'] : [];

            foreach ($baseline as $figure => $before) {
                $rows[] = [
                    'id' => ($entry['id'] ?? '').':'.$figure,
                    'scenario' => $name,
                    'figure' => $this->metricNames([(string) $figure], false),
                    'figure_ar' => $this->metricNames([(string) $figure], true),
                    'baseline' => $this->amount($before),
                    'simulated' => $this->amount($simulated[$figure] ?? null),
                    'impact' => $this->amount($impact[$figure] ?? null),
                    'currency' => (string) ($entry['currency'] ?? $context->reportingCurrency),
                ];
            }
        }

        return $rows;
    }

    /** A quantity as a plain string, or null where the engine could not measure one. */
    private static function decimal(mixed $value): ?string
    {
        return $value === null ? null : (string) $value;
    }

    /**
     * Metric ids as the owner knows those figures, in one language.
     *
     * A finding that says `revenue, collections` is naming this platform's own identifiers at
     * a reader who never chose them; the registry already holds the name each figure is called
     * on every screen, in both languages, so a report says the same words the screen does. An
     * id the registry does not hold is printed as itself rather than dropped.
     *
     * @param  list<string>  $ids
     */
    private function metricNames(array $ids, bool $arabic): string
    {
        return implode(', ', array_map(
            static function (string $id) use ($arabic): string {
                if (! MetricRegistry::has($id)) {
                    return $id;
                }

                $metric = MetricRegistry::get($id);

                return $arabic ? $metric->labelAr : $metric->label;
            },
            $ids,
        ));
    }

    /** @param array<string, mixed>|null $period */
    private function periodLabel(?array $period): string
    {
        if ($period === null) {
            return '';
        }

        $start = (string) ($period['start'] ?? '');
        $end = (string) ($period['end'] ?? '');

        return $start === '' ? $end : ($end === '' ? $start : $start.' – '.$end);
    }

    /**
     * The amount inside a Metric payload, or null when the figure is unavailable.
     *
     * A withheld or unavailable figure must arrive as null rather than as nought: a nought in a
     * variance column is a statement that the business is exactly on plan.
     *
     * @param  list<string>  $states  an estimate is left out unless the column says it holds one
     */
    private function amount(mixed $metric, array $states = ['ok']): ?string
    {
        $payload = $metric instanceof \JsonSerializable ? $metric->jsonSerialize() : $metric;

        if (! is_array($payload) || ! in_array($payload['state'] ?? '', $states, true)) {
            return null;
        }

        return $payload['value'] === null ? null : (string) $payload['value'];
    }

    /** Why a figure is an estimate, or why there is none; nothing where it is simply known. */
    private function reservation(mixed $metric, string $locale): ?string
    {
        return match (true) {
            ! $metric instanceof Metric => null,
            $metric->isEstimated() => $metric->basisIn($locale),
            $metric->isAvailable() => null,
            default => $metric->explained()[$locale],
        };
    }

    /** @param  list<string>  $states */
    private function percent(mixed $metric, array $states = ['ok']): ?string
    {
        $value = $this->amount($metric, $states);

        return $value === null ? null : $value.'%';
    }
}
