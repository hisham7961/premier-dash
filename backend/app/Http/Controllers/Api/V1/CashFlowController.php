<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\ProvenanceLine;
use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Intelligence\CashFlow\Cadence;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\PlanningAssumption;
use App\Domain\Intelligence\CashFlow\PlanningAssumptionLog;
use App\Domain\Intelligence\CashFlow\RecurringCostReader;
use App\Domain\Intelligence\CashFlow\Scenario;
use App\Domain\Intelligence\CashFlow\Stratum;
use App\Domain\Intelligence\Receivables\PaymentBehaviour;
use App\Domain\Money\CurrencyPrecision;
use App\Http\Controllers\Controller;
use App\Http\Requests\AnalyticsRequest;
use App\Http\Requests\CashFlowPlanDecisionRequest;
use App\Http\Requests\CashFlowPlanRequest;
use App\Http\Requests\CashFlowRequest;
use App\Http\Support\GateWords;
use App\Http\Support\Refusal;
use App\Http\Support\ScenarioCash;
use App\Http\Support\WaitingChanges;
use App\Http\Support\Words;
use App\Models\CashFlowAssumption;
use App\Models\User;
use App\Providers\Intelligence\PlannedCashDecisions;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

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
 * The statement itself writes nothing: it is arithmetic over records already in the mirror. The
 * three endpoints beside it are §35's *"local approved planning assumptions"* — entering a planned
 * receipt or payment, listing them, and deciding on one. Those write to this platform's own table
 * and to nothing else: no accounting record is created and nothing is sent to Odoo. Entering needs
 * `finance.plan_cash`, which is an authority of its own, because adding money to a forecast on
 * nobody's evidence but a person's word is not the same act as reading one. Deciding on one passes the
 * gate every approval passes, so a plan that waits also stands in the list of approvals.
 */
class CashFlowController extends Controller
{
    public function __construct(
        private readonly CashFlowEngine $engine,
        private readonly PlanningAssumptionLog $plans,
        private readonly PlannedCashDecisions $planned,
        private readonly WaitingChanges $changes,
        private readonly ScenarioCash $scenarios,
    ) {}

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
            $said = [
                'limit' => $horizon->bucketLimit(), 'days' => $horizon->days, 'columns' => count($horizon->buckets()),
                'grain' => __('refusals.grain.'.$horizon->grain), 'other' => __('refusals.grain.'.Horizon::suggestGrain($horizon->days)),
            ];

            return response()->json([
                'message' => __('refusals.too_many_columns', $said, 'en'),
                'message_ar' => __('refusals.too_many_columns', $said, 'ar'),
                'errors' => ['grain' => [__('refusals.too_many_columns_by', $said)]],
            ], 422);
        }

        $context = $request->metricContext();
        $basis = $request->basis();
        $scenario = $request->scenario();

        $supposed = null;

        if ($request->legalScenario() !== null) {
            $found = $this->scenarios->of($request->legalScenario(), $request->user(), $context);

            abort_if($found === null, 404);

            [$supposed, $problems] = $found;

            if ($supposed === null) {
                // Refused rather than served without it: the reader asked for a statement with this
                // scenario in it, and one that quietly left it out would read as its answer.
                return response()->json([
                    'error' => 'unprocessable',
                    'message' => $problems[0]['en'],
                    'message_ar' => $problems[0]['ar'],
                    'problems' => array_column($problems, 'code'),
                    'details' => $problems,
                ], 422);
            }
        }

        $statement = $this->engine->statement($context, $horizon, $basis, $scenario, $supposed);

        return response()->json([
            'data' => $statement,
            'meta' => [
                'companies' => $context->companyIds,
                'currency' => $context->reportingCurrency,
                // The reporting currency's own precision, beside the code. A record row carries its
                // document currency's; this is for the figures stated in the reporting currency.
                'currency_decimals' => CurrencyPrecision::for($context->reportingCurrency),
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
                    // Not a withholding like the four above: this one says whether the reader may
                    // add a figure to the statement, which is what the screen needs to know before
                    // it offers them the form.
                    Permissions::FINANCE_PLAN_CASH => $request->user()->hasPermission(Permissions::FINANCE_PLAN_CASH),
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
                    .'document, a filed tax return or a tax assessment. Recurring costs inferred from the ledger, '
                    .'planning assumptions entered by hand, legal costs agreed on the legal register and '
                    .'tax worked out from approved rules are added to the balance with assumptions '
                    .'beside it, never into it.',
                'assumptions_are_a_separate_chain_ar' => 'يحتسب النقد الختامي ما على المستندات '
                    .'والإقرارات الضريبية المُقدَّمة والربوط الضريبية فقط. أما التكاليف المتكرّرة المستنتَجة من القيود '
                    .'وافتراضات التخطيط المدخلة يدوياً والتكاليف القانونية المتفق عليها في السجل '
                    .'القانوني والضريبة المحتسبة من القواعد المعتمدة فتُضاف إلى الرصيد مع الافتراضات '
                    .'بجانبه، لا فيه.',
                'plan_statuses' => CashFlowAssumption::STATUSES,
                'plan_decisions' => CashFlowAssumption::DECISIONS,
                'plan_directions' => CashFlowAssumption::DIRECTIONS,
            ],
        ]);
    }

    /**
     * Every planning assumption in scope, decided or not.
     *
     * Unfiltered on purpose. A plan that was rejected or withdrawn is part of what the owner needs
     * to see — it is the record of a decision somebody took — and each row says for itself whether
     * it is counted in the statement, so a list that quietly held some back would be answering a
     * question nobody asked. Reading the list needs `finance.view`, the same grant the statement
     * needs; changing anything needs `finance.plan_cash`.
     */
    public function plans(AnalyticsRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_VIEW), 403);

        $context = $request->metricContext();

        return response()->json([
            'data' => $this->withWhatWaits($this->plans->all($context), $context->companyIds, $request->user()),
            'meta' => [
                'companies' => $context->companyIds,
                'statuses' => CashFlowAssumption::STATUSES,
                'decisions' => CashFlowAssumption::DECISIONS,
                'directions' => CashFlowAssumption::DIRECTIONS,
                'permissions' => [
                    Permissions::FINANCE_PLAN_CASH => $request->user()->hasPermission(Permissions::FINANCE_PLAN_CASH),
                ],
                // Whoever enters a plan approves it as well, unless the business has asked for two people.
                'needs_somebody_else' => ApprovalOperation::needsASecondPerson(ApprovalOperation::PLANNED_CASH_APPROVE),
                'local_only' => 'What is planned here stays here. Nothing is written to Odoo and no '
                    .'accounting record is created.',
                'local_only_ar' => 'ما يُخطَّط هنا يبقى هنا. فلا شيء يُكتب في أودو ولا يُنشَأ أي قيد '
                    .'محاسبي.',
            ],
        ]);
    }

    /**
     * Enter one planned receipt or payment. It starts proposed, waits for an answer and is in no
     * statement yet.
     *
     * A company outside the reader's scope is a 404 rather than a 403: a request naming a company
     * id is a request and not an authority, and telling the sender which ids exist is itself a
     * disclosure. The log makes that check against the resolved context rather than this method,
     * because the context is the only thing that knows.
     */
    public function plan(CashFlowPlanRequest $request): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_PLAN_CASH), 403);

        $context = $request->metricContext();

        // Entered and asked for, or neither.
        $plan = DB::transaction(function () use ($request, $context): ?PlanningAssumption {
            $entered = $this->plans->record(
                $context,
                $request->companyId(),
                $request->direction(),
                $request->label(),
                $request->amount(),
                $request->amountCurrency(),
                $request->expectedOn(),
                $request->user(),
                $request->note(),
                $request->paysFor(),
            );

            if ($entered !== null) {
                $this->planned->ask($entered->id, $request->user());
            }

            return $entered;
        });

        if ($plan === null) {
            return Refusal::notFound('planning');
        }

        [$said] = $this->withWhatWaits([$plan], $context->companyIds, $request->user());

        return response()->json([
            'data' => $said,
            'meta' => ['waits' => Words::text(($said['waiting']['may_decide'] ?? false) ? 'planning.plan_waits' : 'planning.plan_waits_for_somebody_else')],
        ], 201);
    }

    /**
     * Approve, reject or withdraw one plan.
     *
     * A plan that is not open to the decision — one already decided on, a row in another company — is
     * a 404 for the same reason as above, and a 409 would be telling the sender that the row exists.
     * Its sentence names both, for whoever was a moment later than somebody else.
     * Everything else that stands in the way is the gate's to say, and is said.
     */
    public function decide(CashFlowPlanDecisionRequest $request, int $assumption): JsonResponse
    {
        abort_unless($request->user()->hasPermission(Permissions::FINANCE_PLAN_CASH), 403);

        $context = $request->metricContext();
        $plan = $this->plans->openTo($context, $assumption, $request->status());

        if ($plan === null) {
            return Refusal::notFound('planning', 'plan_not_open');
        }

        [$problems, $asked] = $this->planned->decide($plan, $request->status(), $request->user(), $request->seenDigest(), $request->note());

        if ($problems !== []) {
            return GateWords::refusal($problems, 'planning', $request->seenDigest(), $asked);
        }

        return response()->json([
            'data' => $this->withWhatWaits([$this->plans->one($assumption, $context)], $context->companyIds, $request->user())[0],
        ]);
    }

    /**
     * Each plan with the request that waits on it, or with what was written when it was answered.
     *
     * @param  list<PlanningAssumption>  $plans
     * @param  list<int>  $companyIds
     * @return list<array<string, mixed>>
     */
    private function withWhatWaits(array $plans, array $companyIds, User $reader): array
    {
        $waiting = array_column($this->changes->of($this->planned->waitingAt($companyIds), $reader, inWords: false), null, 'subject_id');
        $notes = $this->planned->notesAt($companyIds);

        return array_map(static fn (PlanningAssumption $plan): array => [
            ...$plan->jsonSerialize(),
            'currency_decimals' => CurrencyPrecision::for($plan->currency),
            'decision_note' => $notes[$plan->id] ?? null,
            'waiting' => $waiting[$plan->id] ?? null,
        ], $plans);
    }

    /** When the mirror these figures were read from last caught up with Odoo. */
    private function syncedAt(): ?string
    {
        // Scoped to the accounts in the reader's own scope, and the OLDEST successful step of
        // each: see `ProvenanceLine`, which implements both halves of the rule once. Read
        // unscoped off the checkpoints, this reported the newest step of every account — so a
        // figure drawn from an account a month behind carried another account's freshness.
        return app(ProvenanceLine::class)->statedAt();
    }
}
