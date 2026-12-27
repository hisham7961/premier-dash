<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Receivables\PaymentBehaviour;
use App\Domain\Money\Money;
use App\Domain\Support\Figures;
use App\Domain\Support\KeptAnswer;

/**
 * V3 §35's cash flow forecast: opening cash, what is due in, what is due out, what is left.
 *
 * ## What this is not
 *
 * It is not a forecast of the business. No revenue is projected, no sale is predicted, and
 * `ForecastEngine` is not called. §35's input list is almost entirely a list of **records** — open
 * receivables, payables, due dates, confirmed commitments, measured collection delays. A cash
 * forecast built on projected revenue would double count the moment a forecast month overlapped an
 * invoice already raised, and the duplicate would be invisible: the invoice sits on the receivables
 * schedule and the same sale sits in the revenue projection, on different dates, each looking
 * perfectly reasonable.
 *
 * So the statement is schedule arithmetic over documents that exist. What it cannot see is money
 * from sales not yet made, and it says so rather than letting a flat tail read as a quiet quarter.
 *
 * Two of §35's inputs exist on no document at all, and both are kept out of the recorded figures
 * and published in a **balance chain of their own** beside them. Nothing in Odoo says "this is the
 * rent", so `RecurringCostReader` infers a recurring cost from how often it has actually repeated;
 * and nothing anywhere records a plan, so `PlannedCashSchedule` publishes the ones a person entered
 * and somebody approved. An inference and a person's word are different kinds of claim and are
 * published as separate figures, but neither is a record, and §35 asks for assumed cash flow to be
 * distinguished from the confirmed and expected kind. Two columns distinguish it in a way a label
 * cannot.
 *
 * ## The two bases
 *
 * `confirmed` puts every amount on the date its own record gives — a due date, a planned date.
 * `expected` moves each company's receivables by how late that company's customers have actually
 * paid, measured from its own settled invoices. The amounts are identical in both; only the dates
 * differ. They are alternative readings of the same money and are never added together, which is
 * the structural answer to §35's "prevent double counting": there is one schedule and two ways of
 * dating it.
 *
 * ## Permissions
 *
 * Four separate finance grants reach into one statement — bank balances for the opening cash,
 * receivables for the inflows, payables for the outflows, purchases for the commitments — and §27
 * forbids reading one as implying another. A reader holding some of them gets the parts they are
 * entitled to and a named refusal in place of the rest, rather than a 403 on the whole screen or,
 * worse, a closing balance computed as though the withheld part were nought. Where any component is
 * withheld the balance chain stops, because a closing balance missing its outflows is not a
 * conservative estimate: it is a wrong number.
 */
final class CashFlowEngine
{
    public function __construct(
        private readonly FinanceMetrics $finance,
        private readonly OpenItemSchedule $openItems,
        private readonly CommitmentSchedule $commitments,
        private readonly PaymentBehaviour $behaviour,
        private readonly RecurringCostReader $recurring,
        private readonly PlannedCashSchedule $planned,
        private readonly SupposedCashSchedule $supposed,
        private readonly TaxLiabilitySchedule $taxes,
        private readonly LegalPaymentSchedule $legalCosts,
        private readonly ToldMoneySchedule $told,
        private readonly ToldMoneySource $toldMoney,
        private readonly CashRestsOn $rests,
    ) {}

    /** Both bases, named so a request can be validated against them. */
    public const BASES = [Stratum::CONFIRMED, Stratum::EXPECTED];

    /**
     * The one door to the statement, for the page, the assistant, a report, what needs attention and an alert.
     *
     * It reads every open item, every tax falling due and a year of payments, so it is kept for the same
     * reader while nothing behind it changed, and says when it was worked out. One with a scenario in it is
     * what somebody only tries: it is worked out for them each time and told to nobody else.
     */
    public function statement(
        MetricContext $context,
        Horizon $horizon,
        string $basis = Stratum::EXPECTED,
        string $scenario = Scenario::BASE,
        ?SupposedOutflows $supposing = null,
    ): CashFlowStatement {
        // It runs forward from today and never over a chosen period, so whoever brings one is told the same.
        $context = $context->withRange(DateRange::of($horizon->from, $horizon->to()));

        if ($supposing !== null || ! $context->hasCompanies()) {
            return $this->workOut($context, $horizon, $basis, $scenario, $supposing);
        }

        [$kept, $at] = KeptAnswer::of('cash-flow', implode('|', [
            $this->rests->of($context), $this->toldMoney->mark($context), $context->fingerprint(),
            $horizon->from->toIso8601String(), $horizon->days, $horizon->grain, BusinessTime::zone(), $basis, $scenario,
        ]), fn (): array => $this->workOut($context, $horizon, $basis, $scenario)->toKept());

        return CashFlowStatement::fromKept($kept, $horizon, $at);
    }

    private function workOut(
        MetricContext $context,
        Horizon $horizon,
        string $basis,
        string $scenario,
        ?SupposedOutflows $supposing = null,
    ): CashFlowStatement {
        if (! $context->hasCompanies()) {
            return CashFlowStatement::unavailable(
                $horizon,
                $basis,
                $scenario,
                Unavailable::NO_COMPANY_IN_SCOPE,
            );
        }

        $currency = $context->reportingCurrency;
        $opening = $this->finance->cashPosition($context, $horizon->from);

        $delays = $basis === Stratum::EXPECTED ? $this->behaviour->delayByCompany($context) : [];
        $shift = $this->shiftFor($delays, $scenario);

        $receivables = $context->can(Permissions::FINANCE_VIEW_RECEIVABLES)
            ? $this->openItems->receivables($context, $horizon, $shift)
            : $this->withheld($horizon, 'Money owed to the business needs the receivables permission.', 'تحتاج المبالغ المستحقة للشركة إلى صلاحية «عرض الذمم المدينة».');

        $payables = $context->can(Permissions::FINANCE_VIEW_PAYABLES)
            ? $this->openItems->payables($context, $horizon)
            : $this->withheld($horizon, 'Money the business owes needs the payables permission.', 'تحتاج المبالغ المستحقة على الشركة إلى صلاحية «عرض الذمم الدائنة».');

        $commitments = $this->commitments->outflows($context, $horizon);

        $outflows = $this->add($payables['buckets'], $commitments['buckets'], $horizon, $currency);

        // Tax on a return that was handed in is owed as a bill is. Tax only the rules work out to is
        // an estimate, and goes in the second chain below.
        $taxes = $this->taxes->schedule($context, $horizon);
        $outflows = $this->add($outflows, $taxes['filed'], $horizon, $currency);

        // §35's recurring expenses, which exist on no document and are therefore kept out of the
        // figures above and published as a second chain beside them. An entry that is a tax repeats
        // among the taxes, and not here as well.
        $recurring = $this->recurring->schedule($context, $horizon, $taxes['entries']);

        // And §35's local approved planning assumptions, which exist on no document either, and
        // ride in the same second chain: the two are different in where they come from and alike in
        // what they are worth, which is nothing until somebody says so.
        $planned = $this->planned->schedule($context, $horizon, $taxes['spoken_for']);

        // The legal costs somebody agreed to. No bill in the books says so, which is what puts them
        // beside the plans and not among the bills.
        $legalCosts = $this->legalCosts->schedule($context, $horizon);

        // Payouts, cash of carriers and renewals that stand on no invoice, and what may not be used of the cash.
        $told = $this->told->schedule($context, $horizon);

        // What a legal scenario would have the business pay, where the reader asked to see one.
        $supposed = $this->supposed->schedule($context, $horizon, $supposing);

        return CashFlowStatement::walk(
            horizon: $horizon,
            basis: $basis,
            scenario: $scenario,
            opening: $opening,
            inflows: $receivables['buckets'],
            outflows: $outflows,
            assumed: $recurring['buckets'],
            plannedIn: $planned['inflows'],
            plannedOut: $planned['outflows'],
            supposed: $supposed['outflows'],
            taxFiled: $taxes['filed'],
            taxWorkedOut: $taxes['worked_out'],
            legalCosts: $legalCosts['outflows'],
            toldIn: $told['inflows'],
            hasAssumptions: $supposing !== null
                || $legalCosts['counted'] > 0
                || $told['counted'] > 0
                || $recurring['series'] !== []
                || $planned['items'] !== []
                || $taxes['counted']['worked_out'] > 0
                || ! $recurring['total']->isAvailable()
                || ! $planned['out_total']->isAvailable(),
            strata: $this->strata($basis, $shift),
            warnings: [
                ...$this->warnings($context, $basis, $delays, $shift, $receivables, $commitments, $recurring, $planned),
                ...TaxLiabilitySchedule::warnings($taxes),
                ...LegalPaymentSchedule::warnings($legalCosts),
                ...ToldMoneySchedule::warnings($told),
                ...$this->supposedWarnings($supposing, $supposed),
            ],
            inputs: [
                'opening_cash' => [
                    'figure' => $opening,
                    'stratum' => Stratum::ACTUAL,
                    'basis' => 'Posted bank and cash lines dated on or before the as-of date.',
                    'basis_ar' => 'قيود البنوك والصناديق المرحَّلة بتاريخ لا يتجاوز تاريخ الأساس.',
                ],
                'receivables' => [
                    'in_window' => $receivables['total'],
                    'already_overdue' => $receivables['overdue'],
                    'due_beyond_horizon' => $receivables['beyond'],
                    'stratum' => $shift === [] ? Stratum::CONFIRMED : Stratum::EXPECTED,
                ],
                'payables' => [
                    'in_window' => $payables['total'],
                    'already_overdue' => $payables['overdue'],
                    'due_beyond_horizon' => $payables['beyond'],
                    'stratum' => Stratum::CONFIRMED,
                ],
                'commitments' => [
                    'in_window' => $commitments['total'],
                    'due_beyond_horizon' => $commitments['beyond'],
                    'no_planned_date' => $commitments['undated'],
                    'stratum' => Stratum::CONFIRMED,
                ],
                // Which taxes are in the balances, which are not, and why.
                'taxes' => [
                    'filed' => ['in_window' => $taxes['filed_total'], 'count' => $taxes['counted']['filed'], 'stratum' => Stratum::CONFIRMED],
                    'worked_out' => ['in_window' => $taxes['worked_out_total'], 'count' => $taxes['counted']['worked_out'], 'stratum' => Stratum::ASSUMED],
                    'items' => $taxes['items'],
                    'converted_on' => $horizon->from->toDateString(),
                ],
                'legal_costs' => [
                    'in_window' => $legalCosts['total'],
                    'count' => $legalCosts['counted'],
                    'items' => $legalCosts['items'],
                    'converted_on' => $horizon->from->toDateString(),
                    'stratum' => Stratum::ASSUMED,
                ],
                'told_money' => [
                    'in_window' => $told['total'],
                    'count' => $told['counted'],
                    'items' => $told['items'],
                    'converted_on' => $horizon->from->toDateString(),
                    'stratum' => Stratum::ASSUMED,
                ],
                // Null where no bank and nobody told of any: that is not the same as none.
                'restricted_money' => [
                    'at_the_banks' => $told['restricted'],
                    'items' => $told['held'],
                ],
                'collection_delay' => [
                    'applied' => $shift,
                    'measured' => $delays,
                    'minimum_invoices' => PaymentBehaviour::MIN_INVOICES,
                ],
                'recurring_costs' => [
                    'in_window' => $recurring['total'],
                    'of_unknown_kind' => $recurring['of_unknown_kind'],
                    'expected_before_the_as_of_date' => $recurring['expected_before_the_as_of_date'],
                    'irregular_series' => $recurring['irregular'],
                    'series' => $recurring['series'],
                    'lookback_months' => RecurringCostReader::LOOKBACK_MONTHS,
                    'minimum_occurrences' => RecurringCostReader::MIN_OCCURRENCES,
                    'stratum' => Stratum::ASSUMED,
                ],
                'planning_assumptions' => [
                    'expected_in' => $planned['in_total'],
                    'expected_out' => $planned['out_total'],
                    'approved' => $planned['items'],
                    'awaiting_decision' => $planned['awaiting_decision'],
                    'expected_before_the_as_of_date' => $planned['expected_before_the_as_of_date'],
                    'due_beyond_horizon' => $planned['beyond'],
                    'beyond_count' => $planned['beyond_count'],
                    'converted_on' => $horizon->from->toDateString(),
                    'stratum' => Stratum::ASSUMED,
                ],
                // Null where nobody asked, so a client never takes an empty scenario for a chosen one.
                'legal_scenario' => $supposing === null ? null : [
                    'id' => $supposing->scenarioId,
                    'name' => $supposing->name,
                    'scenario_type' => $supposing->type,
                    'expected_out' => $supposed['total'],
                    'items' => $supposed['items'],
                    'undated' => $supposed['undated'],
                    'outside' => $supposed['outside'],
                    // What the scenario is about and gives no payment for, in no balance either.
                    'left_out' => $supposed['left_out'],
                    'converted_on' => $horizon->from->toDateString(),
                    'stratum' => Stratum::ASSUMED,
                ],
            ],
            currency: $currency,
        );
    }

    /**
     * What a reader has to know about a scenario laid beside their own bills.
     *
     * What is not in the balances is said by its name and its amount. A sentence that some of it is
     * missing leaves a reader to believe that it is little.
     *
     * @param  array{items: list<array<string, mixed>>, undated: int, outside: int, left_out: list<array<string, mixed>>, ...}  $supposed
     * @return list<array<string, mixed>>
     */
    private function supposedWarnings(?SupposedOutflows $supposing, array $supposed): array
    {
        if ($supposing === null) {
            return [];
        }

        $isEmpty = $supposed['items'] === [] && $supposed['left_out'] === [];
        $warnings = [[
            'code' => 'a_scenario_is_supposed',
            'en' => $isEmpty
                ? 'The scenario you added names no payment the business would make, so it changes nothing here. That does not mean it would cost nothing.'
                : 'The scenario you added is a supposition. What it would have the business pay on a day in this statement is in the balances with assumptions only. The sales or savings it might bring are not counted.',
            'ar' => $isEmpty
                ? 'لا يذكر السيناريو الذي أضفته دفعة تسدّدها المنشأة، فلا يغيّر شيئاً هنا. ولا يعني ذلك أنه لا يكلّف شيئاً.'
                : 'السيناريو الذي أضفته افتراض. وما كان سيجعل المنشأة تدفعه في يوم من أيام هذا البيان يدخل في الأرصدة مع الافتراضات وحدها. ولا يُحتسب ما قد يجلبه من مبيعات أو وفورات.',
        ]];

        $missing = [
            ...array_filter($supposed['items'], static fn (array $item): bool => $item['placement'] === DatedPayments::UNDATED),
            ...$supposed['left_out'],
        ];

        if ($missing !== []) {
            $warnings[] = [
                'code' => $supposed['undated'] > 0 ? 'a_scenario_payment_has_no_date' : 'a_scenario_leaves_something_out',
                'payments' => count($missing),
                'en' => 'Left out of every balance: '.self::listed($missing, arabic: false).'. The balances with assumptions are too high by whatever of it would be paid in this time.',
                'ar' => 'لم يدخل في أي رصيد: '.self::listed($missing, arabic: true).'. والأرصدة مع الافتراضات أعلى مما ينبغي بقدر ما يُدفع منه خلال هذه المدة.',
            ];
        }

        return $warnings;
    }

    /**
     * Payments by name, each with its amount where there is one this reader may see.
     *
     * @param  list<array<string, mixed>>  $payments
     */
    private static function listed(array $payments, bool $arabic): string
    {
        return implode($arabic ? '، ' : ', ', array_map(static function (array $payment) use ($arabic): string {
            /** @var Metric $amount */
            $amount = $payment['amount'];
            $most = $amount->isRange() ? $amount->high : $amount->money();
            $named = (string) $payment[$arabic ? 'label_ar' : 'label'];

            if (! $most instanceof Money) {
                return $named;
            }

            $upTo = $amount->isRange() ? ($arabic ? 'حتى ' : 'up to ') : '';

            return $named.' ('.$upTo.Figures::money($most->amount, $most->currency).')';
        }, array_values($payments)));
    }

    /**
     * How many days to move each company's receivables by, for this scenario.
     *
     * A company whose settled invoices are too few to measure is shifted by nothing rather than by
     * somebody else's habit or by a default somebody chose. Its receivables therefore sit on their
     * own due dates inside an expected statement, and the warning says which companies those are —
     * an unshifted company inside an expected basis is the one figure a reader would otherwise
     * misread as measured.
     *
     * @param  array<int, array<string, mixed>>  $delays
     * @return array<int, int>
     */
    private function shiftFor(array $delays, string $scenario): array
    {
        $key = Scenario::delayKey($scenario);
        $shift = [];

        foreach ($delays as $companyId => $delay) {
            $days = $delay[$key] ?? null;

            if ($delay['sufficient'] === true && $days !== null) {
                $shift[$companyId] = (int) $days;
            }
        }

        return $shift;
    }

    /**
     * Which strata the flows were drawn from, so the statement can name its weakest claim.
     *
     * @param  array<int, int>  $shift
     * @return list<string>
     */
    private function strata(string $basis, array $shift): array
    {
        $strata = [Stratum::CONFIRMED];

        if ($basis === Stratum::EXPECTED && $shift !== []) {
            $strata[] = Stratum::EXPECTED;
        }

        return $strata;
    }

    /**
     * Two schedules of outflows, bucket by bucket.
     *
     * An unavailable figure on either side makes the sum unavailable rather than the other side's
     * figure alone: an outflow that counts the bills and not the purchase orders is not a smaller
     * outflow, it is an understated one, and understating an outflow is the direction that invents
     * cash.
     *
     * @param  array<string, Metric>  $first
     * @param  array<string, Metric>  $second
     * @return array<string, Metric>
     */
    private function add(array $first, array $second, Horizon $horizon, string $currency): array
    {
        $out = [];

        foreach ($horizon->buckets() as $bucket) {
            $a = $first[$bucket] ?? null;
            $b = $second[$bucket] ?? null;

            if ($a === null || $b === null || ! $a->isAvailable() || ! $b->isAvailable()) {
                $out[$bucket] = Metric::unavailable(
                    ($a?->isAvailable() === false ? $a->reason : $b?->reason) ?? Unavailable::DATA_NOT_AVAILABLE,
                    'One of the two kinds of outflow could not be valued, so their sum would be '
                        .'understated.',
                    detailAr: 'تعذّر تحديد أحد نوعي المدفوعات، فلو جُمعا لجاء المجموع أقل من الحقيقة.',
                );

                continue;
            }

            $moneyA = $a->money();
            $moneyB = $b->money();

            $out[$bucket] = Metric::ok(
                ($moneyA ?? Money::zero($currency))->plus($moneyB ?? Money::zero($currency)),
            )->asSureAs($a, $b);
        }

        return $out;
    }

    /**
     * A schedule this reader may not see, shaped like one they may.
     *
     * @return array{buckets: array<string, Metric>, overdue: Metric, beyond: Metric, total: Metric}
     */
    private function withheld(Horizon $horizon, string $detail, string $detailAr): array
    {
        $metric = Metric::unavailable(Unavailable::NOT_PERMITTED, $detail, detailAr: $detailAr);

        return [
            'buckets' => array_fill_keys($horizon->buckets(), $metric),
            'overdue' => $metric,
            'beyond' => $metric,
            'total' => $metric,
        ];
    }

    /**
     * What a reader has to know before they act on the statement. §35's liquidity warnings, and
     * the limits of the method beside them.
     *
     * @param  array<int, array<string, mixed>>  $delays
     * @param  array<int, int>  $shift
     * @param  array<string, mixed>  $receivables
     * @param  array<string, mixed>  $commitments
     * @param  array<string, mixed>  $recurring
     * @return list<array<string, mixed>>
     */
    private function warnings(
        MetricContext $context,
        string $basis,
        array $delays,
        array $shift,
        array $receivables,
        array $commitments,
        array $recurring,
        array $planned,
    ): array {
        $warnings = [];

        // The one that is always true and always worth saying. §35: never present projected cash
        // as actual cash.
        $warnings[] = [
            'code' => 'no_sales_are_forecast',
            'en' => 'This statement contains no forecast of sales. Every amount in it is on a '
                .'document that already exists, so money from orders not yet taken is not here. A '
                .'quiet later bucket may mean nothing is due rather than that nothing will come in.',
            'ar' => 'لا يتضمّن هذا البيان أي توقّع للمبيعات. كل مبلغ فيه على مستند قائم فعلاً، فأموال '
                .'الطلبات التي لم تُؤخذ بعد ليست هنا. والفترة الهادئة لاحقاً قد تعني أن لا شيء '
                .'مستحق لا أن لا شيء سيأتي.',
        ];

        $warnings[] = [
            'code' => 'opening_cash_is_a_ledger_balance',
            'en' => 'Opening cash is the balance recorded in Odoo, not a bank statement balance. '
                .'The two differ whenever something is unreconciled.',
            'ar' => 'النقد الافتتاحي هو الرصيد المسجَّل في أودو لا رصيد كشف الحساب البنكي. '
                .'والاثنان يختلفان كلما بقي شيء غير مطابَق.',
        ];

        $warnings[] = [
            'code' => 'bills_are_dated_when_due',
            'en' => 'Outflows sit on the date each bill falls due. This platform measures when '
                .'customers pay and does not measure when the business pays its own bills, so no '
                .'delay is applied to an outflow in any scenario. That is the prudent direction: '
                .'paying later than assumed can only improve the figures below.',
            'ar' => 'تُدرَج المدفوعات في تاريخ استحقاق كل مطالبة. تقيس هذه المنصّة متى يسدّد العملاء '
                .'ولا تقيس متى تسدّد المنشأة مطالباتها، فلا يُطبَّق تأخير على أي مدفوع في أي '
                .'سيناريو. وهذا هو الاتجاه المتحفّظ: السداد متأخراً عمّا افتُرض لا يزيد الأرقام '
                .'أدناه إلا تحسّناً.',
        ];

        if ($basis === Stratum::EXPECTED) {
            $unmeasured = array_values(array_diff($context->companyIds, array_keys($shift)));

            if ($unmeasured !== []) {
                $warnings[] = [
                    'code' => 'collection_delay_not_measured',
                    'companies' => $unmeasured,
                    'en' => 'Some companies in this statement have too few settled invoices to '
                        .'measure a collection delay, so their receivables sit on their own due '
                        .'dates rather than on an expected date. At least '
                        .PaymentBehaviour::MIN_INVOICES.' settled invoices with a due date and a '
                        .'payment against them are needed.',
                    'ar' => 'بعض الشركات في هذا البيان لديها فواتير مسدَّدة أقل من أن يُقاس منها '
                        .'تأخّر التحصيل، فتبقى ذممها على تواريخ استحقاقها لا على تاريخ متوقَّع. '
                        .'ويلزم على الأقل '.PaymentBehaviour::MIN_INVOICES.' فواتير مسدَّدة لها '
                        .'تاريخ استحقاق ودفعة مقابلها.',
                ];
            }

            if ($shift !== [] && $this->scenariosCoincide($delays)) {
                $warnings[] = [
                    'code' => 'scenarios_coincide',
                    'en' => 'The measured spread of collection delays is under a day, so the '
                        .'optimistic, base and conservative cases fall on the same dates. The '
                        .'scenarios are not missing; there is no measured range between them.',
                    'ar' => 'تشتّت تأخّر التحصيل المقاس أقل من يوم، فتقع الحالات المتفائلة '
                        .'والأساسية والمتحفّظة في التواريخ نفسها. والسيناريوهات ليست ناقصة، '
                        .'وإنما لا مدى مقاساً بينها.',
                ];
            }
        }

        if (($receivables['overdue'] ?? null) instanceof Metric
            && $receivables['overdue']->isAvailable()
            && $receivables['overdue']->money()?->isZero() === false) {
            $warnings[] = [
                'code' => 'overdue_receivables_in_first_bucket',
                'figure' => $receivables['overdue'],
                'en' => 'Part of the first bucket is money that was already due before this '
                    .'statement begins. It is counted because the business is still owed it, not '
                    .'because it is expected on that day.',
                'ar' => 'جزء من الفترة الأولى مال كان مستحقاً قبل بداية هذا البيان. ويُحتسب لأن '
                    .'المنشأة ما زالت دائنة به، لا لأنه متوقَّع في ذلك اليوم.',
            ];
        }

        if (($commitments['undated'] ?? null) instanceof Metric
            && $commitments['undated']->isAvailable()
            && $commitments['undated']->money()?->isZero() === false) {
            $warnings[] = [
                'code' => 'commitments_with_no_planned_date',
                'figure' => $commitments['undated'],
                'en' => 'Some confirmed purchase orders carry no planned date, so they are not in '
                    .'any bucket. They are real obligations and are reported beside the statement '
                    .'rather than dropped into a bucket nobody chose.',
                'ar' => 'بعض طلبات الشراء المؤكَّدة بلا تاريخ مخطَّط، فليست في أي فترة. وهي '
                    .'التزامات حقيقية تُعرض بجانب البيان بدل إدراجها في فترة لم يخترها أحد.',
            ];
        }

        if (($recurring['series'] ?? []) !== []) {
            $warnings[] = [
                'code' => 'recurring_costs_are_inferred',
                'series' => count($recurring['series']),
                'en' => 'Recurring costs in this statement are inferred from how often each one has '
                    .'repeated in the ledger over the last '.RecurringCostReader::LOOKBACK_MONTHS
                    .' months. Nothing in Odoo records that a cost recurs, so these sit in a second '
                    .'balance chain of their own and are in no figure headed closing cash.',
                'ar' => 'التكاليف المتكرّرة في هذا البيان مستنتَجة من عدد مرات تكرار كلٍّ منها في '
                    .'القيود خلال آخر '.RecurringCostReader::LOOKBACK_MONTHS.' شهراً. ولا يسجّل '
                    .'أودو أن تكلفةً ما متكرّرة، فتُدرَج هذه في سلسلة أرصدة ثانية خاصة بها وليست في '
                    .'أي رقم عنوانه النقد الختامي.',
            ];
        } else {
            $warnings[] = [
                'code' => 'no_recurring_cost_was_found',
                'en' => 'No cost in the ledger has repeated regularly enough to be expected again, '
                    .'so a rent or a salary falling due inside this window is in the statement only '
                    .'if a bill for it has already been recorded. At least '
                    .RecurringCostReader::MIN_OCCURRENCES.' occurrences at a steady interval are '
                    .'needed before anything is called recurring.',
                'ar' => 'لم تتكرّر أي تكلفة في القيود بانتظام يكفي لتوقّعها مجدداً، فالإيجار أو '
                    .'الراتب المستحق داخل هذه المدة لا يظهر في البيان إلا إذا سُجِّلت له مطالبة '
                    .'فعلاً. ويلزم على الأقل '.RecurringCostReader::MIN_OCCURRENCES.' تكرارات '
                    .'بفاصل ثابت قبل وصف شيء بأنه متكرّر.',
            ];
        }

        $untold = $recurring['of_unknown_kind'] ?? null;

        if ($untold?->money() !== null && ! $untold->money()->isZero()) {
            $warnings[] = [
                'code' => 'recurring_costs_of_a_kind_not_known',
                'figure' => $untold,
                'en' => 'The kind of expense is not known for some of these recurring costs. They are counted, and what they come to '
                    .'is stated by itself: one of them may be depreciation, which nobody pays.',
                'ar' => 'صنف المصروف غير معروف في بعض هذه التكاليف المتكررة. وهي محسوبة هنا ومجموعها مذكور وحده: '
                    .'فقد يكون منها إهلاك لا يدفعه أحد.',
            ];
        }

        if (($recurring['irregular'] ?? 0) > 0) {
            $warnings[] = [
                'code' => 'irregular_costs_not_projected',
                'series' => $recurring['irregular'],
                'en' => 'Some costs repeat but not at a steady interval, and none of them is in this '
                    .'statement. A cost that arrived monthly for a year and then twice in a week is '
                    .'a cost somebody should look at, not one a date can be put on.',
                'ar' => 'بعض التكاليف تتكرّر لكن بفواصل غير ثابتة، ولا شيء منها في هذا البيان. '
                    .'فالتكلفة التي وردت شهرياً لعام ثم مرتين في أسبوع تكلفة تستحق النظر لا تكلفة '
                    .'يمكن تحديد تاريخ لها.',
            ];
        }

        if (($recurring['expected_before_the_as_of_date'] ?? null) instanceof Metric
            && $recurring['expected_before_the_as_of_date']->isAvailable()
            && $recurring['expected_before_the_as_of_date']->money()?->isZero() === false) {
            $warnings[] = [
                'code' => 'recurring_cost_due_before_the_statement_begins',
                'figure' => $recurring['expected_before_the_as_of_date'],
                'en' => 'A recurring cost was expected before this statement begins and no bill for '
                    .'it has been recorded. It is reported here and put in no bucket: an overdue '
                    .'invoice is a recorded debt whose residual proves it unpaid, while a missing '
                    .'occurrence is not recorded at all, and whether it was paid in cash, recorded '
                    .'differently or simply not synced yet is not something this platform can say.',
                'ar' => 'كانت تكلفة متكرّرة متوقَّعة قبل بداية هذا البيان ولم تُسجَّل لها مطالبة. '
                    .'تُعرض هنا ولا تُدرج في أي فترة: فالفاتورة المتأخّرة دَين مسجَّل يثبت رصيدُه '
                    .'أنه لم يُسدَّد، أما التكرار المفقود فغير مسجَّل أصلاً، وما إذا كان قد سُدِّد '
                    .'نقداً أو سُجِّل بطريقة أخرى أو لم يُزامَن بعد ليس مما تستطيع هذه المنصّة قوله.',
            ];
        }

        $varying = array_values(array_filter(
            $recurring['series'] ?? [],
            static fn (array $series): bool => ($series['varies'] ?? false) === true,
        ));

        if ($varying !== []) {
            $warnings[] = [
                'code' => 'recurring_cost_amount_varies',
                'series' => count($varying),
                'en' => 'Some recurring costs are steady in their timing and not in their amount: '
                    .'the most recent charge differs from the typical one by more than '
                    .RecurringCostReader::VARIES_BY_PERCENT.' per cent. The figure used is the '
                    .'typical charge, so a cost that has gone up is understated and one that was '
                    .'unusually high last time is not projected forward.',
                'ar' => 'بعض التكاليف المتكرّرة ثابتة في توقيتها لا في مقدارها: إذ يختلف آخر مبلغ '
                    .'عن المعتاد بأكثر من '.RecurringCostReader::VARIES_BY_PERCENT.' في المئة. '
                    .'والرقم المستخدَم هو المبلغ المعتاد، فالتكلفة التي ارتفعت مُقدَّرة بأقل مما '
                    .'هي، والتي كانت مرتفعة استثنائياً آخر مرة لا تُسقَط إلى الأمام.',
            ];
        }

        if (($planned['items'] ?? []) !== []) {
            $warnings[] = [
                'code' => 'planning_assumptions_are_entered_by_hand',
                'assumptions' => count($planned['items']),
                'en' => 'Some money in the assumed chain is a planning assumption somebody entered '
                    .'and approved here. No record in Odoo contains it, and its only evidence is '
                    .'the two names on the row. Nothing matches a plan against a document, so a '
                    .'plan entered for a bill that is already on the payables schedule is counted '
                    .'twice in the assumed balance and once in the recorded one. Amounts in another '
                    .'currency are converted at the as-of date\'s rate, because no rate exists for '
                    .'a day that has not happened.',
                'ar' => 'بعض المال في السلسلة المفترَضة افتراضُ تخطيط أدخله أحدهم واعتمده هنا. ولا '
                    .'يتضمّنه أي سجل في أودو، ودليله الوحيد الاسمان المدوَّنان عليه. ولا يُطابَق أي '
                    .'افتراض مع مستند، فالافتراض المُدخَل لمطالبة مدرجة أصلاً في جدول الذمم '
                    .'الدائنة يُحتسب مرتين في الرصيد المفترَض ومرة في المسجَّل. والمبالغ بعملة '
                    .'أخرى تُحوَّل بسعر تاريخ الأساس، إذ لا سعر ليوم لم يأتِ بعد.',
            ];
        }

        if (($planned['awaiting_decision'] ?? 0) > 0) {
            $warnings[] = [
                'code' => 'planning_assumptions_await_approval',
                'assumptions' => $planned['awaiting_decision'],
                'en' => 'Planning assumptions have been entered for these companies and not yet '
                    .'decided on, so they are in no figure here. Only an approved assumption '
                    .'counts.',
                'ar' => 'أُدخِلت لهذه الشركات افتراضات تخطيط لم يُبَتَّ فيها بعد، فليست في أي رقم '
                    .'هنا. ولا يُحتسب إلا الافتراض المعتمَد.',
            ];
        }

        if (($planned['expected_before_the_as_of_date_count'] ?? 0) > 0) {
            $warnings[] = [
                'code' => 'planned_cash_due_before_the_statement_begins',
                'assumptions' => $planned['expected_before_the_as_of_date_count'],
                'figure' => $planned['expected_before_the_as_of_date'],
                'en' => 'An approved planning assumption was expected before this statement begins '
                    .'and is in no bucket. Whether it happened and was recorded as an ordinary '
                    .'payment, or did not happen at all, is not something this platform can tell '
                    .'from a plan, so it is reported rather than moved to the first bucket.',
                'ar' => 'كان افتراض تخطيط معتمَد متوقَّعاً قبل بداية هذا البيان وليس في أي فترة. '
                    .'وما إذا كان قد وقع وسُجِّل دفعةً عادية أو لم يقع أصلاً ليس مما تستطيع هذه '
                    .'المنصّة تبيّنه من خطة، فيُعرض بدل نقله إلى الفترة الأولى.',
            ];
        }

        $warnings[] = [
            'code' => 'purchase_tax_not_included',
            'en' => 'Committed purchase orders are counted at their untaxed value. Whether the tax '
                .'on a purchase is recoverable depends on the company\'s registration, which a '
                .'purchase order line does not say, so the outflow is understated by that tax.',
            'ar' => 'تُحتسب طلبات الشراء المؤكَّدة بقيمتها قبل الضريبة. وقابلية استرداد ضريبة '
                .'الشراء تتوقّف على تسجيل الشركة، وهو ما لا يذكره بند طلب الشراء، فالمدفوع '
                .'أقل بمقدار تلك الضريبة.',
        ];

        return $warnings;
    }

    /**
     * Whether the measured quartiles are so close together that the three cases coincide.
     *
     * @param  array<int, array<string, mixed>>  $delays
     */
    private function scenariosCoincide(array $delays): bool
    {
        foreach ($delays as $delay) {
            if ($delay['sufficient'] !== true) {
                continue;
            }

            if ($delay['optimistic_days'] !== $delay['conservative_days']) {
                return false;
            }
        }

        return true;
    }
}
