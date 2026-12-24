<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Segmentation;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\CounterpartyKey;
use App\Domain\Analytics\Kpi\CustomerDirectory;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Kpi\MoneyAggregator;
use App\Domain\Analytics\Kpi\PartnerIdentity;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Money\CurrencyPrecision;
use App\Models\SalesOrder;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Recency, frequency and monetary scoring, with the reasoning attached.
 *
 * Three decisions worth stating before the code.
 *
 * The window is the thresholds' own window, not the reader's date filter. A segment describes
 * the customer, and "who are my champions" does not change meaning because somebody narrowed
 * the page to last week. The answer names the window it used.
 *
 * Revenue is folded into the currency the thresholds are declared in, through the same
 * {@see MoneyAggregator} every other figure in this application goes through. A customer whose
 * trade spans two currencies has one honest total, or an explicitly unavailable one when a
 * rate for one of those days is missing — and a customer whose revenue cannot be converted is
 * reported as unscorable rather than scored as if they had spent nothing.
 *
 * A customer is one COMMERCIAL partner. Odoo keeps a hospital's purchasing office and its
 * delivery addresses as separate contacts under one parent; counting them separately would
 * split one champion into four hibernators.
 */
final class RfmSegmentation
{
    /** The expression that identifies one customer across contacts and companies. */
    /**
     * One customer, across contacts and companies and inside exactly one Odoo account.
     *
     * The pair, as the token {@see CounterpartyKey} parses. Keyed on the commercial Odoo id
     * alone, a scope spanning two accounts scored two unrelated businesses as one customer —
     * their orders added into one frequency, their revenue into one monetary band — and put the
     * result under whichever account's name the mirror happened to sort first.
     */
    private const IDENTITY = "odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || COALESCE(commercial_partner_odoo_id, partner_odoo_id)";

    public function __construct(
        private readonly MoneyAggregator $aggregator,
        private readonly PartnerIdentity $partners,
    ) {}

    /**
     * Every scored customer, their segment, and the evidence behind it.
     *
     * @return array{
     *     state: string,
     *     reason: ?string,
     *     settings: RfmSettings,
     *     window: array{start: string, end: string, days: int},
     *     segments: list<array<string, mixed>>,
     *     rules: list<array<string, mixed>>,
     *     customers: list<array<string, mixed>>,
     *     coverage: array<string, mixed>,
     * }
     */
    public function run(MetricContext $context, ?RfmSettings $settings = null, int $limit = 200): array
    {
        $settings ??= RfmSettings::current();
        $today = CarbonImmutable::now(BusinessTime::zone())->startOfDay();
        $start = $today->subDays($settings->windowDays - 1);

        $window = [
            'start' => $start->toDateString(),
            'end' => $today->toDateString(),
            'days' => $settings->windowDays,
        ];

        if (! $context->hasCompanies()) {
            return $this->empty($settings, $window, Unavailable::NO_COMPANY_IN_SCOPE);
        }

        if (! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return $this->empty($settings, $window, Unavailable::NOT_PERMITTED);
        }

        $activity = $this->activity($context->companyIds, $start, $today);

        if ($activity === []) {
            return [
                ...$this->empty($settings, $window, null),
                'state' => 'ok',
            ];
        }

        $revenue = $this->revenue($context, $start, $today, array_keys($activity), $settings->currency);
        $profiles = $this->partners->profilesFor(array_keys($activity), $context->companyIds);

        $scored = [];
        $unscorable = 0;
        $unnamed = 0;

        foreach ($activity as $identity => $row) {
            $profile = $profiles[$identity] ?? null;

            if ($profile === null) {
                // An identity with orders and no contact row in the mirror. Naming it is not
                // possible and inventing one is not an option, so it is counted and excluded.
                $unnamed++;

                continue;
            }

            $money = $revenue[$identity] ?? Metric::ok(BigDecimal::zero());

            if ($money->state !== Metric::OK) {
                // No convertible total means no monetary score. Scoring them on the two
                // dimensions that do work would produce a segment the rule table never
                // intended, so they are reported apart from the distribution.
                $unscorable++;

                continue;
            }

            $scored[] = $this->score($settings, $identity, $profile, $row, (string) $money->decimal(), $today);
        }

        usort($scored, static fn (array $a, array $b) => BigDecimal::of($b['revenue'])->compareTo(BigDecimal::of($a['revenue'])));

        return [
            'state' => 'ok',
            'reason' => null,
            'settings' => $settings,
            'window' => $window,
            'segments' => $this->distribution($scored),
            'rules' => $this->rules($settings),
            'customers' => array_slice($scored, 0, $limit),
            'coverage' => [
                'customers_with_orders' => count($activity),
                'customers_scored' => count($scored),
                'customers_shown' => min($limit, count($scored)),
                'excluded_no_convertible_revenue' => $unscorable,
                'excluded_no_contact_record' => $unnamed,
                'currency' => $settings->currency,
                'currency_decimals' => CurrencyPrecision::for($settings->currency),
            ],
        ];
    }

    /**
     * One customer's standing, for the profile page. Null when they placed no order in the
     * window, which is a different answer from a low score.
     *
     * @return array<string, mixed>|null
     */
    public function forCustomer(MetricContext $context, CounterpartyKey $identity, ?RfmSettings $settings = null): ?array
    {
        $settings ??= RfmSettings::current();

        if (! $context->hasCompanies() || ! $context->can(Permissions::SALES_VIEW_CUSTOMERS)) {
            return null;
        }

        $today = CarbonImmutable::now(BusinessTime::zone())->startOfDay();
        $start = $today->subDays($settings->windowDays - 1);
        $key = (string) $identity;
        $activity = $this->activity($context->companyIds, $start, $today, $identity);

        if (! isset($activity[$key])) {
            return [
                'state' => 'no_orders_in_window',
                'settings' => $settings,
                'window' => ['start' => $start->toDateString(), 'end' => $today->toDateString(), 'days' => $settings->windowDays],
            ];
        }

        $revenue = $this->revenue($context, $start, $today, [$key], $settings->currency);
        $money = $revenue[$key] ?? Metric::ok(BigDecimal::zero());

        if ($money->state !== Metric::OK) {
            return [
                'state' => 'revenue_unavailable',
                'reason' => $money->reason,
                'settings' => $settings,
                'window' => ['start' => $start->toDateString(), 'end' => $today->toDateString(), 'days' => $settings->windowDays],
            ];
        }

        $profile = $this->partners->profilesFor([$key], $context->companyIds)[$key] ?? ['name' => null];

        return [
            'state' => 'ok',
            ...$this->score($settings, $key, $profile, $activity[$key], (string) $money->decimal(), $today),
            'settings' => $settings,
            'window' => ['start' => $start->toDateString(), 'end' => $today->toDateString(), 'days' => $settings->windowDays],
        ];
    }

    /**
     * The scores, the bands behind them, and the rule that fired.
     *
     * @param  array{orders: int, last_order: string}  $row
     * @param  array<string, mixed>  $profile
     * @return array<string, mixed>
     */
    private function score(RfmSettings $settings, string $identity, array $profile, array $row, string $revenue, CarbonImmutable $today): array
    {
        $last = CarbonImmutable::parse($row['last_order'], BusinessTime::zone())->startOfDay();
        $daysSince = (int) $last->diffInDays($today);

        $recency = $settings->recencyScore($daysSince);
        $frequency = $settings->frequencyScore($row['orders']);
        $monetary = $settings->monetaryScore($revenue);
        $rule = SegmentRules::match($recency, $frequency, $monetary);

        return [
            'id' => $identity,
            'name' => $profile['name'] ?? null,
            'segment' => $rule['id'],
            'segment_label' => $rule['label'],
            'segment_label_ar' => $rule['label_ar'],
            'rule' => SegmentRules::condition($rule),
            'rule_ar' => SegmentRules::condition($rule, true),
            'scores' => ['recency' => $recency, 'frequency' => $frequency, 'monetary' => $monetary],
            // The measurements the scores came from, so a disputed label can be traced back
            // to three facts rather than to a black box.
            'evidence' => [
                'last_order_at' => $last->toDateString(),
                'days_since_order' => $daysSince,
                'orders' => $row['orders'],
                'revenue' => $revenue,
                'currency' => $settings->currency,
                'currency_decimals' => CurrencyPrecision::for($settings->currency),
                'recency_band' => $settings->recencyBand($recency),
                'frequency_band' => $settings->frequencyBand($frequency),
                'monetary_band' => $settings->monetaryBand($monetary),
            ],
            'revenue' => $revenue,
            'currency' => $settings->currency,
            'currency_decimals' => CurrencyPrecision::for($settings->currency),
            'orders' => $row['orders'],
            'days_since_order' => $daysSince,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $scored
     * @return list<array<string, mixed>>
     */
    private function distribution(array $scored): array
    {
        $totals = [];

        foreach ($scored as $customer) {
            $id = (string) $customer['segment'];
            $totals[$id] ??= ['customers' => 0, 'revenue' => BigDecimal::zero(), 'accounts' => []];
            $totals[$id]['accounts'][CounterpartyKey::parse((string) $customer['id'])->connectionId] = true;
            $totals[$id]['customers']++;
            $totals[$id]['revenue'] = $totals[$id]['revenue']->plus(BigDecimal::of((string) $customer['revenue']));
        }

        $out = [];

        // Every rule appears, including the ones nobody fell into: an empty "Champions" is
        // information, and a segment list whose rows come and go is hard to read twice.
        foreach (SegmentRules::all() as $rule) {
            $total = $totals[$rule['id']] ?? ['customers' => 0, 'revenue' => BigDecimal::zero(), 'accounts' => []];

            $out[] = [
                'id' => $rule['id'],
                'label' => $rule['label'],
                'label_ar' => $rule['label_ar'],
                'description' => $rule['description'],
                'description_ar' => $rule['description_ar'],
                'customers' => $total['customers'],
                // Customers are counted over several Odoo accounts; what they bought is not added there.
                'revenue' => count($total['accounts']) > 1 ? null : (string) $total['revenue'],
            ];
        }

        return $out;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function rules(RfmSettings $settings): array
    {
        return array_map(static fn (array $rule): array => [
            'id' => $rule['id'],
            'label' => $rule['label'],
            'label_ar' => $rule['label_ar'],
            'description' => $rule['description'],
            'description_ar' => $rule['description_ar'],
            'condition' => SegmentRules::condition($rule),
            'condition_ar' => SegmentRules::condition($rule, true),
            'recency' => $rule['recency'],
            'frequency' => $rule['frequency'],
            'monetary' => $rule['monetary'],
        ], SegmentRules::all());
    }

    /**
     * Order count and last order date per identity, over the segmentation window.
     *
     * @param  list<int>  $companyIds
     * @return array<string, array{orders: int, last_order: string}>
     */
    private function activity(array $companyIds, CarbonImmutable $start, CarbonImmutable $end, ?CounterpartyKey $identity = null): array
    {
        return $this->orderQuery($companyIds, $start, $end)
            ->when($identity !== null, fn (Builder $q) => $q->whereRaw(self::IDENTITY.' = ?', [(string) $identity]))
            ->selectRaw(self::IDENTITY.' as identity, COUNT(*) as orders, MAX('.BusinessTime::localDate('date_order').') as last_order')
            ->groupBy('identity')
            ->get()
            ->mapWithKeys(fn ($row): array => [(string) $row->identity => [
                'orders' => (int) $row->orders,
                'last_order' => (string) $row->last_order,
            ]])
            ->all();
    }

    /**
     * Revenue per identity in the thresholds' currency.
     *
     * Grouped by (identity, currency, day, company) and folded, because a rate belongs to a
     * day: this is the same path {@see CustomerDirectory} uses, with
     * the window and the target currency being the only difference.
     *
     * @param  list<string>  $identities
     * @return array<string, Metric>
     */
    private function revenue(MetricContext $context, CarbonImmutable $start, CarbonImmutable $end, array $identities, string $currency): array
    {
        if ($identities === []) {
            return [];
        }

        /*
         * The monetary leg is read on a basis the thresholds fix, not on the reader's switch.
         *
         * `RfmSettings` already says the cut points are declared in a named CURRENCY rather than
         * the reader's, "because a band that means 50,000 to one reader and 50,000 of a different
         * unit to another is not a threshold, it is a coincidence". A tax basis is the same kind
         * of coincidence: this read `$context->includeTax`, so the same customer against the same
         * unchanged cut points was a Champion on one request and Loyal on the next, purely
         * because a reader flipped a presentation switch — and the segment label is what the
         * owner acts on.
         *
         * Excluding tax, which is what the bands were set against and what every revenue figure
         * in this engine defaults to. `evidence.revenue` is published beside the label, so a
         * reader can still see the amount the band was decided from.
         */
        $amount = 'amount_untaxed';

        $rows = $this->orderQuery($context->companyIds, $start, $end)
            ->whereIn(DB::raw(self::IDENTITY), $identities);

        return $this->aggregator->sumByKey(
            $rows,
            self::IDENTITY,
            $amount,
            'currency_code',
            BusinessTime::localDate('date_order'),
            $currency,
        );
    }

    /**
     * @param  list<int>  $companyIds
     * @return Builder<SalesOrder>
     */
    private function orderQuery(array $companyIds, CarbonImmutable $start, CarbonImmutable $end): Builder
    {
        return SalesOrder::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('company_id', $companyIds)
            ->whereIn('state', SalesOrder::ELIGIBLE_STATES)
            ->whereNotNull(DB::raw(self::IDENTITY))
            ->whereRaw(BusinessTime::localDate('date_order').' >= ?', [$start->toDateString()])
            ->whereRaw(BusinessTime::localDate('date_order').' <= ?', [$end->toDateString()]);
    }

    /**
     * @return array{
     *     state: string, reason: ?string, settings: RfmSettings,
     *     window: array{start: string, end: string, days: int},
     *     segments: list<array<string, mixed>>, rules: list<array<string, mixed>>,
     *     customers: list<array<string, mixed>>, coverage: array<string, mixed>
     * }
     */
    private function empty(RfmSettings $settings, array $window, ?string $reason): array
    {
        return [
            'state' => $reason === null ? 'ok' : 'unavailable',
            'reason' => $reason,
            'settings' => $settings,
            'window' => $window,
            'segments' => $reason === null ? $this->distribution([]) : [],
            'rules' => $this->rules($settings),
            'customers' => [],
            'coverage' => [
                'customers_with_orders' => 0,
                'customers_scored' => 0,
                'customers_shown' => 0,
                'excluded_no_convertible_revenue' => 0,
                'excluded_no_contact_record' => 0,
                'currency' => $settings->currency,
                'currency_decimals' => CurrencyPrecision::for($settings->currency),
            ],
        ];
    }
}
