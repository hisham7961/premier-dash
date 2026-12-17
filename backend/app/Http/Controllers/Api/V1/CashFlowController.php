<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\CashFlow\Cadence;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\RecurringCostReader;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\Receivables\PaymentBehaviour;
use App\Http\Controllers\Controller;
use App\Http\Requests\CashFlowRequest;
use App\Models\SyncCheckpoint;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;

/**
 * V3 §35: how much cash there is, what is due in, what is due out, and when it runs short.
 *
 * Behind `finance.view`, and that is the only grant on the route. Four narrower ones reach into
 * the answer — bank balances for the opening figure, receivables for the inflows, payables and
 * purchases for the two kinds of outflow — and §27 forbids reading any one of them as implying
 * another. Gating the route on all four would hide the whole statement from a credit controller
 * who is entitled to the receivables half of it; gating it on the widest would hand a bank balance
 * to someone holding only `finance.view`. So the route opens and the engine withholds, component by
 * component, naming the permission each missing part needed. Where anything is withheld the balance
 * chain stops rather than treating the withheld part as nought.
 *
 * Nothing here writes. The statement is arithmetic over records already in the mirror, and no
 * assumption, plan or scenario of the owner's is stored by this endpoint — §35's *"local approved
 * planning assumptions"* is not built, and the payload says so rather than leaving a reader to
 * assume their plans are in the figures.
 */
class CashFlowController extends Controller
{
    public function __construct(private readonly CashFlowEngine $engine) {}

    public function statement(CashFlowRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $horizon = $request->horizon();

        /*
         * An explicit grain that produces more columns than a statement can show is refused with
         * the grain that would work, rather than quietly widened. Widening it would answer a
         * different question than the one asked and return it under the asked-for name.
         */
        if ($horizon->tooManyBuckets()) {
            return response()->json([
                'message' => 'That horizon and grain together produce more than '
                    .$horizon->bucketLimit().' buckets. Try a wider grain.',
                'errors' => [
                    'grain' => [
                        'A '.$horizon->days.'-day statement by '
                            .$horizon->grain.' has '.count($horizon->buckets()).' buckets. '
                            .'Suggested grain: '.Horizon::suggestGrain($horizon->days).'.',
                    ],
                ],
            ], 422);
        }

        $context = $request->metricContext();
        $basis = $request->basis();
        $scenario = $request->scenario();

        $statement = $this->engine->statement($context, $horizon, $basis, $scenario);

        return response()->json([
            'data' => $statement,
            'meta' => [
                'companies' => $context->companyIds,
                'currency' => $context->reportingCurrency,
                'synced' => $this->syncedAt(),
                'horizon_presets' => Horizon::PRESETS,
                'max_days' => Horizon::MAX_DAYS,
                'max_buckets' => $horizon->bucketLimit(),
                'grains' => Horizon::grains(),
                'bases' => CashFlowEngine::BASES,
                'basis_definition' => Stratum::definitions()[$basis] ?? null,
                'basis_label' => Stratum::labels()[$basis] ?? null,
                'scenarios' => Scenario::ALL,
                'scenario_definition' => Scenario::definitions()[$scenario] ?? null,
                'scenario_label' => Scenario::labels()[$scenario] ?? null,
                'strata' => Stratum::definitions(),
                'minimum_invoices_for_a_delay' => PaymentBehaviour::MIN_INVOICES,
                'recurring_cost_lookback_months' => RecurringCostReader::LOOKBACK_MONTHS,
                'recurring_cost_minimum_occurrences' => RecurringCostReader::MIN_OCCURRENCES,
                'cadences' => Cadence::labels(),
                'has_shortfall' => $statement->hasShortfall(),
                'has_shortfall_only_with_assumptions' => $statement->shortfallOnlyWithAssumptions(),
                'permissions' => [
                    Permissions::FINANCE_VIEW_BANK_BALANCES => $context->can(Permissions::FINANCE_VIEW_BANK_BALANCES),
                    Permissions::FINANCE_VIEW_RECEIVABLES => $context->can(Permissions::FINANCE_VIEW_RECEIVABLES),
                    Permissions::FINANCE_VIEW_PAYABLES => $context->can(Permissions::FINANCE_VIEW_PAYABLES),
                    Permissions::PURCHASES_VIEW => $context->can(Permissions::PURCHASES_VIEW),
                    Permissions::FINANCE_VIEW_EXPENSES => $context->can(Permissions::FINANCE_VIEW_EXPENSES),
                ],
                /*
                 * Said on the payload and not only in the documentation. §35's demand is that
                 * projected cash is never presented as actual cash, and the one place that demand
                 * can actually be met is beside the number.
                 */
                'not_actual_cash' => 'Every balance after the opening one is a projection from '
                    .'documents that exist today. It is not a bank balance and not a forecast of '
                    .'the business: no sale that has not been invoiced is in it.',
                'not_actual_cash_ar' => 'كل رصيد بعد الرصيد الافتتاحي إسقاط من مستندات قائمة '
                    .'اليوم. وهو ليس رصيداً بنكياً ولا توقّعاً للنشاط: فما لم يُفوتر من مبيعات '
                    .'ليس فيه.',
                /*
                 * Recurring costs are the one part of this statement that is on no document, so
                 * they are in a balance chain of their own rather than in the closing figure.
                 * §35 asks for assumed cash flow to be distinguished from the confirmed and
                 * expected kind, and a second column distinguishes it in a way a label cannot.
                 */
                'assumptions_are_a_separate_chain' => 'Closing cash counts only what is on a '
                    .'document. Recurring costs inferred from the ledger are added in '
                    .'closing_cash_with_assumptions, beside it, never into it.',
                'assumptions_are_a_separate_chain_ar' => 'يحتسب النقد الختامي ما على المستندات '
                    .'فقط. أما التكاليف المتكرّرة المستنتَجة من القيود فتُضاف في '
                    .'closing_cash_with_assumptions بجانبه لا فيه.',
                'not_built' => [
                    'planning_assumptions' => 'There is nowhere to enter a planned receipt or '
                        .'payment of your own, so the only assumption in this statement is the '
                        .'recurring cost inferred from your own ledger.',
                    'planning_assumptions_ar' => 'لا مكان لإدخال مقبوض أو مدفوع مخطَّط من عندك، '
                        .'فالافتراض الوحيد في هذا البيان هو التكلفة المتكرّرة المستنتَجة من '
                        .'قيودك.',
                ],
            ],
        ]);
    }

    /** When the mirror these figures were read from last caught up with Odoo. */
    private function syncedAt(): ?string
    {
        $last = SyncCheckpoint::query()->max('last_success_at');

        return $last === null
            ? null
            : CarbonImmutable::parse((string) $last)->timezone(BusinessTime::zone())->format('Y-m-d H:i');
    }
}
