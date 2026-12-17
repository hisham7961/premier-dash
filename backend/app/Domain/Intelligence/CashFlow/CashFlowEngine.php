<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Receivables\PaymentBehaviour;
use App\Domain\Money\Money;

/**
 * V3 §35's cash flow forecast: opening cash, what is due in, what is due out, what is left.
 *
 * ## What this is not
 *
 * It is not a forecast of the business. No revenue is projected, no sale is predicted, and
 * `ForecastEngine` is not called. §35's input list is deliberately a list of **records** — open
 * receivables, payables, due dates, confirmed commitments, measured collection delays — and that is
 * the whole of it. A cash forecast built on projected revenue would double count the moment a
 * forecast month overlapped an invoice already raised, and the duplicate would be invisible: the
 * invoice sits on the receivables schedule and the same sale sits in the revenue projection, on
 * different dates, each looking perfectly reasonable.
 *
 * So the statement is schedule arithmetic over documents that exist. What it cannot see is money
 * from sales not yet made, and it says so rather than letting a flat tail read as a quiet quarter.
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
    ) {}

    /** Both bases, named so a request can be validated against them. */
    public const BASES = [Stratum::CONFIRMED, Stratum::EXPECTED];

    public function statement(
        MetricContext $context,
        Horizon $horizon,
        string $basis = Stratum::EXPECTED,
        string $scenario = Scenario::BASE,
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
            : $this->withheld($horizon, 'Money owed to the business needs the receivables permission.');

        $payables = $context->can(Permissions::FINANCE_VIEW_PAYABLES)
            ? $this->openItems->payables($context, $horizon)
            : $this->withheld($horizon, 'Money the business owes needs the payables permission.');

        $commitments = $this->commitments->outflows($context, $horizon);

        $outflows = $this->add($payables['buckets'], $commitments['buckets'], $horizon, $currency);

        return CashFlowStatement::walk(
            horizon: $horizon,
            basis: $basis,
            scenario: $scenario,
            opening: $opening,
            inflows: $receivables['buckets'],
            outflows: $outflows,
            strata: $this->strata($basis, $shift),
            warnings: $this->warnings($context, $basis, $delays, $shift, $receivables, $commitments),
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
                'collection_delay' => [
                    'applied' => $shift,
                    'measured' => $delays,
                    'minimum_invoices' => PaymentBehaviour::MIN_INVOICES,
                ],
            ],
            currency: $currency,
        );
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
                );

                continue;
            }

            $moneyA = $a->money();
            $moneyB = $b->money();

            $out[$bucket] = Metric::ok(
                ($moneyA ?? Money::zero($currency))->plus($moneyB ?? Money::zero($currency)),
            );
        }

        return $out;
    }

    /**
     * A schedule this reader may not see, shaped like one they may.
     *
     * @return array{buckets: array<string, Metric>, overdue: Metric, beyond: Metric, total: Metric}
     */
    private function withheld(Horizon $horizon, string $detail): array
    {
        $metric = Metric::unavailable(Unavailable::NOT_PERMITTED, $detail);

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
     * @return list<array<string, mixed>>
     */
    private function warnings(
        MetricContext $context,
        string $basis,
        array $delays,
        array $shift,
        array $receivables,
        array $commitments,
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
