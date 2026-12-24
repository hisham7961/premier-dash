<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\AccountsApart;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\Money;
use App\Domain\Money\MoneySum;
use App\Models\Company;
use App\Models\SalesTarget;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Progress against the owner's own sales targets.
 *
 * Targets are a LOCAL management concept. They are never written to Odoo, and Odoo is never
 * consulted for them.
 *
 * Progress is measured against the SAME metric the target was set for — a target set on net
 * invoiced sales is not compared against confirmed orders, because the two measure different
 * things and the comparison would flatter or punish the business arbitrarily.
 */
class TargetMetrics
{
    public function __construct(
        private readonly SalesMetrics $sales,
        private readonly FinanceMetrics $finance,
        private readonly CurrencyConverter $converter,
    ) {}

    /** The figures a target can be set on, first the one a single card speaks of. */
    private const FIGURES = [
        'net_invoiced_sales' => ['en' => 'Net invoiced sales', 'ar' => 'صافي المبيعات المفوترة'],
        'confirmed_orders' => ['en' => 'Confirmed orders', 'ar' => 'الطلبات المؤكدة'],
        'gross_profit' => ['en' => 'Gross profit (books)', 'ar' => 'إجمالي الربح (حسب الدفاتر)'],
    ];

    /**
     * Progress for the period that contains the context's range end.
     *
     * Two targets set on two figures are two answers, never one sum, so each has its own entry in
     * `by_metric`. What stands beside that list is the first of them, for a card that shows one.
     *
     * @param  'month'|'quarter'|'year'  $periodType
     * @return array{
     *     target: Metric, achieved: Metric, remaining: Metric, percent: Metric,
     *     period: array<string, mixed>, pace: Metric,
     *     metric_key: ?string, metric_label: ?string, metric_label_ar: ?string,
     *     companies: list<array{id: int, name: string}>,
     *     without_target: list<array{id: int, name: string}>,
     *     by_metric: list<array<string, mixed>>
     * }
     */
    public function progress(MetricContext $context, string $periodType = 'month'): array
    {
        $blank = [
            'target' => Metric::unavailable(Unavailable::NO_TARGET_SET),
            'achieved' => Metric::unavailable(Unavailable::NO_TARGET_SET),
            'remaining' => Metric::unavailable(Unavailable::NO_TARGET_SET),
            'percent' => Metric::unavailable(Unavailable::NO_TARGET_SET),
            'period' => [],
            'pace' => Metric::unavailable(Unavailable::NO_TARGET_SET),
            'metric_key' => null,
            'metric_label' => null,
            'metric_label_ar' => null,
            'companies' => [],
            'without_target' => [],
        ];

        if (! $context->hasCompanies()) {
            return [...$blank, 'target' => Metric::unavailable(Unavailable::NO_COMPANY_IN_SCOPE), 'by_metric' => []];
        }

        if (! $context->can(Permissions::TARGETS_VIEW)) {
            return [...$blank, 'target' => Metric::unavailable(Unavailable::NOT_PERMITTED), 'by_metric' => []];
        }

        $anchor = $context->range->end;
        [$periodStart, $periodEnd] = $this->periodBounds($anchor, $periodType);

        /** @var Collection<int, SalesTarget> $targets */
        $targets = SalesTarget::query()
            ->whereIn('company_id', $context->companyIds)
            ->where('period_type', $periodType)
            ->where('period_start', '<=', $periodEnd->toDateString())
            ->where('period_end', '>=', $periodStart->toDateString())
            // Company-wide targets only: a brand or salesperson target is progress for that
            // brand or person, and belongs on its own card rather than in this total.
            ->whereNull('product_brand_id')
            ->whereNull('salesperson_odoo_id')
            ->orderBy('id')
            ->get();

        if ($targets->isEmpty()) {
            return [
                ...$blank,
                'period' => [
                    'type' => $periodType,
                    'start' => $periodStart->toDateString(),
                    'end' => $periodEnd->toDateString(),
                ],
                'by_metric' => [],
            ];
        }

        $names = Company::query()->whereIn('id', $context->companyIds)->orderBy('id')->get()
            ->map(static fn (Company $company): array => ['id' => (int) $company->id, 'name' => $company->displayName()]);

        $each = $targets
            ->groupBy('metric')
            ->sortBy(static fn (Collection $group, string $key): int => array_flip(array_keys(self::FIGURES))[$key] ?? count(self::FIGURES))
            ->map(function (Collection $group, string $key) use ($blank, $names, $context, $periodType, $periodStart, $periodEnd, $anchor): array {
                $with = $group->pluck('company_id')->map(intval(...))->unique()->values()->all();

                return [
                    ...$blank,
                    ...$this->towards($group, $key, $context->withCompanies($with), $periodType, $periodStart, $periodEnd, $anchor),
                    'metric_key' => $key,
                    'metric_label' => self::FIGURES[$key]['en'] ?? $key,
                    'metric_label_ar' => self::FIGURES[$key]['ar'] ?? $key,
                    'companies' => $names->whereIn('id', $with)->values()->all(),
                    'without_target' => $names->whereNotIn('id', $with)->values()->all(),
                ];
            })
            ->values()
            ->all();

        return [...$each[0], 'by_metric' => $each];
    }

    /**
     * One figure's targets against what the companies that have one achieved.
     *
     * The context holds those companies and no others: what a company without a target sold brings
     * nobody nearer to theirs.
     *
     * @param  Collection<int, SalesTarget>  $targets  all of one metric
     * @return array<string, mixed>
     */
    private function towards(
        Collection $targets,
        string $metricKey,
        MetricContext $context,
        string $periodType,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        CarbonImmutable $anchor,
    ): array {
        $period = [
            'type' => $periodType,
            'start' => $periodStart->toDateString(),
            'end' => $periodEnd->toDateString(),
        ];

        // Neither what was aimed at nor what was reached is added across Odoo accounts.
        if (($apart = AccountsApart::among($context->companyIds)) !== null) {
            return [...array_fill_keys(['target', 'achieved', 'remaining', 'percent', 'pace'], $apart), 'period' => $period];
        }

        // Targets may be set in each company's own currency; add them in the reporting
        // currency, at the rate for the period start.
        $sum = new MoneySum($context->reportingCurrency, $this->converter);

        foreach ($targets as $target) {
            $sum->add(
                (string) $target->target_amount,
                (string) $target->currency_code,
                $periodStart,
                $target->company_id,
            );
        }

        if (! $sum->isComplete()) {
            $unconverted = Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE, $sum->failureSummary(), [], $sum->failureSummaryAr());

            // A target is set: what is missing is a rate, and every figure that needs it says so.
            return ['target' => $unconverted, 'achieved' => $unconverted, 'remaining' => $unconverted, 'percent' => $unconverted, 'pace' => $unconverted, 'period' => $period];
        }

        $periodContext = $context->withRange(DateRange::of($periodStart, $periodEnd, $periodType));
        $achieved = $this->achievedFor($periodContext, $metricKey);

        if (! $achieved->isAvailable()) {
            /*
             * A target is set and the achievement against it cannot be measured.
             *
             * Everything derived from the achievement is absent, and each one carries the
             * achievement's OWN reason rather than the blank's `no_target_set`: a target has
             * been set, so telling the reader none has is not a softer answer, it is a wrong
             * one, and it points them at the wrong fix — they would go and set a target that
             * is already there, when what is missing is an exchange rate or a synchronisation.
             */
            $because = Metric::missingAs($achieved);

            return [
                'target' => Metric::ok($sum->total()),
                'achieved' => $achieved,
                'remaining' => $because,
                'percent' => $because,
                'pace' => $because,
                'period' => $period,
            ];
        }

        $targetMoney = $sum->total();
        $achievedMoney = $achieved->money() ?? Money::zero($context->reportingCurrency);

        $percent = $targetMoney->isZero()
            ? Metric::unavailable(Unavailable::NO_TARGET_SET, 'The target for this period is zero.', detailAr: 'الهدف لهذه الفترة صفر.')
            : Metric::ok(
                $achievedMoney->amount
                    ->multipliedBy(100)
                    ->dividedBy($targetMoney->amount, 2, RoundingMode::HalfUp),
                ['unit' => 'percent'],
            );

        return [
            'target' => Metric::ok($targetMoney, ['targets' => $targets->count()]),
            'achieved' => Metric::ok($achievedMoney)->asSureAs($achieved),
            'remaining' => Metric::ok($targetMoney->minus($achievedMoney))->asSureAs($achieved),
            'percent' => $percent->asSureAs($achieved),
            'pace' => $this->pace($targetMoney, $achievedMoney, $periodStart, $periodEnd, $anchor)->asSureAs($achieved),
            'period' => [
                ...$period,
                'days_elapsed' => (int) $periodStart->diffInDays($anchor) + 1,
                'days_total' => (int) $periodStart->diffInDays($periodEnd) + 1,
            ],
        ];
    }

    /**
     * How far ahead or behind an even run-rate the business is, as a percentage.
     *
     * Straight-line pacing, and labelled as such: real sales are seasonal, so this answers
     * "am I where an even month would put me", not "will I hit the target".
     */
    private function pace(
        Money $target,
        Money $achieved,
        CarbonImmutable $periodStart,
        CarbonImmutable $periodEnd,
        CarbonImmutable $anchor,
    ): Metric {
        $totalDays = (int) $periodStart->diffInDays($periodEnd) + 1;
        $elapsed = min($totalDays, max(1, (int) $periodStart->diffInDays($anchor) + 1));

        if ($target->isZero() || $totalDays <= 0) {
            return Metric::unavailable(Unavailable::NO_TARGET_SET);
        }

        // The share of the target an even pace would have reached: target x elapsed / total.
        $asked = $target->amount->multipliedBy($elapsed);
        $expected = $asked->dividedBy($totalDays, 6, RoundingMode::HalfUp);

        if ($expected->isZero()) {
            return Metric::unavailable(Unavailable::NO_ACTIVITY);
        }

        $variance = $achieved->amount->multipliedBy($totalDays)->minus($asked)
            ->multipliedBy(100)
            ->dividedBy($asked, 2, RoundingMode::HalfUp);

        return Metric::ok($variance, [
            'unit' => 'percent',
            'basis' => 'straight_line',
            'expected_to_date' => (string) $expected->toScale(6, RoundingMode::HalfUp),
            'days_elapsed' => $elapsed,
            'days_total' => $totalDays,
        ]);
    }

    /** The achieved figure for whichever metric the target was set against. */
    private function achievedFor(MetricContext $context, string $metricKey): Metric
    {
        return match ($metricKey) {
            'confirmed_orders' => $this->sales->confirmedOrderValue($context),
            'net_invoiced_sales' => $this->finance->netInvoicedSales($context),
            'gross_profit' => $this->finance->grossProfit($context),
            default => Metric::unavailable(
                Unavailable::DATA_NOT_AVAILABLE,
                'Nothing here measures progress towards what this target is set on.',
                ['metric_key' => $metricKey],
                'لا يوجد هنا ما يقيس التقدّم نحو ما وُضع له هذا الهدف.',
            ),
        };
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    private function periodBounds(CarbonImmutable $anchor, string $periodType): array
    {
        return match ($periodType) {
            'month' => [$anchor->startOfMonth(), $anchor->endOfMonth()->startOfDay()],
            'quarter' => [$anchor->firstOfQuarter(), $anchor->lastOfQuarter()->startOfDay()],
            'year' => [$anchor->startOfYear(), $anchor->endOfYear()->startOfDay()],
            default => throw new \InvalidArgumentException("Unknown target period '{$periodType}'."),
        };
    }
}
