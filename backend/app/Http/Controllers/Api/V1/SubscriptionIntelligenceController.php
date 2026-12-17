<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Business\Subscriptions\RenewalSchedule;
use App\Domain\Business\Subscriptions\SubscriptionCohorts;
use App\Domain\Business\Subscriptions\SubscriptionCoverage;
use App\Domain\Business\Subscriptions\SubscriptionMovement;
use App\Domain\Business\Subscriptions\SubscriptionState;
use App\Http\Controllers\Controller;
use App\Http\Requests\SubscriptionIntelligenceRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * V3 §17's change figures: how a book of recurring revenue moved, and how far back that is knowable.
 *
 * Separate from the metric registry on purpose. A metric there is one aggregate over one set of
 * rows; every figure here is a comparison of two measurements of the same contract, and the five
 * parts of it have to add up to the two ends — an identity a flat registry has no way to state, let
 * alone guarantee. `SubscriptionMovement` states it and `SubscriptionMovementTest` enforces it.
 *
 * Every response leads with its coverage, because the honest answer to "how did recurring revenue
 * change last March" is often that nobody was looking. §30 asks for missing historical periods to be
 * monitored; this is that rule applied to the one dataset whose history this platform produces
 * itself.
 */
final class SubscriptionIntelligenceController extends Controller
{
    public function __construct(private readonly CompanyContext $companies) {}

    /**
     * The recurring-revenue bridge for a period, plus the four retention rates over it.
     */
    public function movement(SubscriptionIntelligenceRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $range = $request->dateRange();

        $bridge = SubscriptionMovement::make()->bridge($context, $range);

        return response()->json([
            'data' => $bridge,
            'meta' => [
                'company_scope' => $context->companyIds,
                'range' => ['from' => $range->startDate(), 'to' => $range->endDate(), 'preset' => $range->preset],
                'states' => [
                    'billing' => SubscriptionState::BILLING,
                    'live' => SubscriptionState::LIVE,
                ],
                'identity' => 'closing = opening + new + expansion − contraction − churned',
            ],
        ]);
    }

    /**
     * Cohort retention and subscription lifetime.
     */
    public function cohorts(SubscriptionIntelligenceRequest $request): JsonResponse
    {
        $companies = $this->companies->ids();

        return response()->json([
            'data' => [
                'retention' => SubscriptionCohorts::retention($companies, $request->cohortMonths()),
                'lifetime' => SubscriptionCohorts::lifetime($companies),
            ],
            'meta' => [
                'company_scope' => $companies,
                'horizon_months' => SubscriptionCohorts::HORIZON_MONTHS,
            ],
        ]);
    }

    /**
     * Subscriptions billing inside a forward window, soonest first.
     *
     * The one figure on this controller that needs no observed history: `next_invoice_date` is
     * Odoo's own and is mirrored verbatim. It is here rather than in the metric registry because
     * the subscription fact source is a snapshot and takes no date filter, so the registry cannot
     * ask a forward-looking question of it at all (`docs/v3/SUBSCRIPTION_SOURCE.md` §6). The
     * dashboard's selected period is deliberately not used: a renewal due next week is due next
     * week whichever month is on screen.
     */
    public function renewals(SubscriptionIntelligenceRequest $request): JsonResponse
    {
        $context = $request->metricContext();
        $days = $request->renewalDays();

        $window = RenewalSchedule::make()->dueWithin(
            $context->companyIds,
            $days,
            $context->reportingCurrency,
        );

        return response()->json([
            'data' => $window,
            'meta' => [
                'company_scope' => $context->companyIds,
                'max_days' => RenewalSchedule::MAX_DAYS,
                'states' => ['billing' => SubscriptionState::BILLING],
                'note' => 'A billing date is the date Odoo expects to invoice on, not a promise that the contract will be renewed. The amount is each contract\'s monthly figure, which is not what the next invoice will come to unless it bills monthly.',
                'note_ar' => 'تاريخ الفوترة هو التاريخ الذي يتوقّع أودو أن يُصدر فيه الفاتورة، لا وعداً بتجديد العقد. والمبلغ هو الرقم الشهري لكل عقد، وليس ما ستبلغه الفاتورة القادمة إلا إن كان يُفوتر شهرياً.',
            ],
        ]);
    }

    /**
     * What this platform has observed, per connection in scope — §30's missing historical periods,
     * for the one dataset whose history it records itself.
     */
    public function coverage(SubscriptionIntelligenceRequest $request): JsonResponse
    {
        $ids = $this->companies->ids();

        $connections = $ids === []
            ? collect()
            : DB::table('companies')
                ->join('odoo_connections as c', 'c.id', '=', 'companies.odoo_connection_id')
                ->whereIn('companies.id', $ids)
                ->select('c.id', 'c.name', 'c.subscription_state as discovery_state', 'c.subscription_shape', 'c.subscription_history_from')
                ->distinct()
                ->get();

        $perConnection = $connections->map(fn (object $row): array => [
            'connection_id' => (int) $row->id,
            'connection' => (string) $row->name,
            'discovery_state' => $row->discovery_state,
            'shape' => $row->subscription_shape,
            /*
             * Whether this platform is recording a history for this connection, which is the
             * question a coverage screen is actually asking. Deliberately not "is this Odoo shape
             * mirrored": that is the admin subscription report's answer, and reaching into the
             * Odoo layer from a screen is what `LayeringTest`'s third rule forbids. A connection
             * on a shape the mirror reads begins observing at its next synchronisation, and until
             * then the honest answer here is that nothing has been observed.
             */
            'observing' => $row->subscription_history_from !== null,
            'history_from' => $row->subscription_history_from === null ? null : (string) $row->subscription_history_from,
            'observation' => SubscriptionCoverage::forConnection((int) $row->id),
        ])->all();

        $range = $request->dateRange();

        return response()->json([
            'data' => [
                'connections' => $perConnection,
                'for_range' => SubscriptionCoverage::forRange(
                    $range,
                    array_map(static fn (array $c): int => $c['connection_id'], $perConnection),
                ),
                'today' => SubscriptionCoverage::today(),
            ],
            'meta' => [
                'company_scope' => $ids,
                'gap_tolerance' => SubscriptionCoverage::GAP_TOLERANCE,
                'periods' => array_map(
                    static fn (array $p): array => $p,
                    array_map(
                        static fn (string $unit): array => BillingPeriod::of($unit)->toArray(),
                        BillingPeriod::UNITS,
                    ),
                ),
                'note' => 'This history is observed by Premier, not supplied by Odoo. A period before the first observation has no measurement in it and is reported as such rather than as no change.',
                'note_ar' => 'هذا التاريخ تلاحظه بريمير ولا يزوّده أودو. والفترة السابقة لأول ملاحظة لا تحتوي على أي قياس، وتُعرض على هذا الأساس لا على أنها بلا تغيّر.',
            ],
        ]);
    }
}
