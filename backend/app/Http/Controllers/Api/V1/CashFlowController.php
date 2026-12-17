<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\Horizon;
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
                'has_shortfall' => $statement->hasShortfall(),
                'permissions' => [
                    Permissions::FINANCE_VIEW_BANK_BALANCES => $context->can(Permissions::FINANCE_VIEW_BANK_BALANCES),
                    Permissions::FINANCE_VIEW_RECEIVABLES => $context->can(Permissions::FINANCE_VIEW_RECEIVABLES),
                    Permissions::FINANCE_VIEW_PAYABLES => $context->can(Permissions::FINANCE_VIEW_PAYABLES),
                    Permissions::PURCHASES_VIEW => $context->can(Permissions::PURCHASES_VIEW),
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
                'not_built' => [
                    'recurring_expenses' => 'A recurring cost is not identified anywhere in this '
                        .'platform yet, so a rent or a salary that falls due inside the horizon is '
                        .'in the statement only if a bill for it has already been recorded.',
                    'recurring_expenses_ar' => 'لا تُحدَّد التكاليف المتكرّرة في هذه المنصّة بعد، '
                        .'فالإيجار أو الراتب المستحق داخل الأفق لا يظهر في البيان إلا إذا سُجِّلت '
                        .'له مطالبة فعلاً.',
                    'planning_assumptions' => 'There is nowhere to enter a planned receipt or '
                        .'payment of your own, so nothing in this statement is an assumption '
                        .'anybody here typed.',
                    'planning_assumptions_ar' => 'لا مكان لإدخال مقبوض أو مدفوع مخطَّط من عندك، '
                        .'فلا شيء في هذا البيان افتراض أدخله أحد.',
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
