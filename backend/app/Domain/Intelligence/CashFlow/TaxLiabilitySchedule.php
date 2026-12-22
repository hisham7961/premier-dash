<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * The taxes that fall due, laid out across the horizon.
 *
 * Two figures in every column and never one. A tax whose return was handed in is owed as a bill is,
 * and leaves from the same balance as the bills. A tax worked out from the rules is an estimate
 * nobody has filed, so it rides in the assumed chain with a column of its own.
 *
 * ## The double count this class exists to avoid
 *
 * One tax of one period reaches this schedule once: as its return once there is one, and as an
 * estimate until then. What was paid of it is off already. Where somebody has said which entry of
 * the books it is, the payables carry it and it is named here without being counted again.
 *
 * ## What is named and not counted
 *
 * A tax due before the statement begins that nobody recorded a payment of: whether it was paid is
 * not known. A tax on days that have not begun: the sales it would be charged on are not in the
 * statement either, and projecting them is another engine's work. A tax with no source in this
 * platform: it would stop the balance for ever, and the statement says that it is missing. Any other
 * tax with no figure stops the chain it belongs to, as every unreadable flow here does.
 */
final class TaxLiabilitySchedule
{
    private const BASIS = 'Worked out from approved rules on what the books hold today. No return says it.';

    private const BASIS_AR = 'محتسَب من القواعد المعتمدة على ما في الدفاتر اليوم، ولم يرد في أي إقرار.';

    public function __construct(
        private readonly TaxLiabilitySource $source,
        private readonly DatedPayments $payments,
    ) {}

    /**
     * @return array{
     *     filed: array<string, Metric>, worked_out: array<string, Metric>,
     *     filed_total: Metric, worked_out_total: Metric,
     *     items: list<array<string, mixed>>, counted: array{filed: int, worked_out: int}, standings: array<string, int>
     * }
     */
    public function schedule(MetricContext $context, Horizon $horizon): array
    {
        $nothing = Money::zero($context->reportingCurrency);
        $filed = array_fill_keys($horizon->buckets(), Metric::ok($nothing));
        $workedOut = array_fill_keys($horizon->buckets(), Metric::ok($nothing));
        $totals = [Stratum::CONFIRMED => Metric::ok($nothing), Stratum::ASSUMED => Metric::ok($nothing)];
        $counted = [Stratum::CONFIRMED => 0, Stratum::ASSUMED => 0];
        $items = [];

        foreach ($this->source->fallingDue($context, $horizon) as $tax) {
            $placement = DatedPayments::placement($tax->on, $horizon);
            // Still owed from before it begins: it leaves first, as an overdue bill does.
            $goesIn = $tax->standing === TaxLiability::OWED && in_array($placement, [DatedPayments::IN_WINDOW, DatedPayments::BEFORE], true);
            $figure = $tax->amount;

            if ($goesIn) {
                $money = $this->payments->counted($tax->amount, $context, $tax->companyId, $horizon);
                $figure = match (true) {
                    ! $money instanceof Money => $money,
                    $tax->stratum === Stratum::CONFIRMED => Metric::ok($money),
                    default => self::estimate($money),
                };
                $bucket = $placement === DatedPayments::BEFORE ? $horizon->buckets()[0] : DatedPayments::bucket((string) $tax->on, $horizon);

                if ($tax->stratum === Stratum::CONFIRMED) {
                    $filed[$bucket] = self::plus($filed[$bucket], $figure);
                } else {
                    $workedOut[$bucket] = self::plus($workedOut[$bucket], $figure);
                }

                $totals[$tax->stratum] = self::plus($totals[$tax->stratum], $figure);
                $counted[$tax->stratum]++;
            }

            $items[] = [
                'key' => $tax->key,
                'label' => $tax->label,
                'label_ar' => $tax->labelAr,
                'place' => $tax->place,
                'place_ar' => $tax->placeAr,
                'period' => ['from' => $tax->from, 'to' => $tax->to],
                'company_id' => $tax->companyId,
                'amount' => $tax->amount,
                'counted' => $goesIn ? $figure : null,
                'on' => $tax->on,
                'placement' => $placement,
                'standing' => $tax->standing,
                'entry' => $tax->entry,
                'stratum' => $tax->stratum,
            ];
        }

        return [
            'filed' => $filed,
            'worked_out' => $workedOut,
            'filed_total' => $totals[Stratum::CONFIRMED],
            'worked_out_total' => $totals[Stratum::ASSUMED],
            'items' => $items,
            'counted' => ['filed' => $counted[Stratum::CONFIRMED], 'worked_out' => $counted[Stratum::ASSUMED]],
            'standings' => array_count_values(array_column($items, 'standing')),
        ];
    }

    /**
     * What a reader has to be told about the taxes in the statement, and about those that are not.
     *
     * @param  array{items: list<array<string, mixed>>, counted: array{filed: int, worked_out: int}, standings: array<string, int>, ...}  $taxes
     * @return list<array<string, mixed>>
     */
    public static function warnings(array $taxes): array
    {
        $warnings = [];
        $say = static function (string $code, int $count, string $en, string $ar) use (&$warnings): void {
            if ($count > 0) {
                $warnings[] = ['code' => $code, 'taxes' => $count, 'en' => $en, 'ar' => $ar];
            }
        };
        $undated = count(array_filter($taxes['items'], static fn (array $item): bool => $item['standing'] === TaxLiability::OWED && $item['placement'] === DatedPayments::UNDATED));

        $say('tax_worked_out_from_rules', $taxes['counted']['worked_out'],
            'Tax that falls due and has no return yet is worked out from approved rules on what the books hold today. It is in the balance with assumptions only.',
            'الضريبة المستحقة التي لم يُقدَّم إقرارها بعد محتسبة من القواعد المعتمدة على ما في الدفاتر اليوم، وتدخل في الرصيد مع الافتراضات وحده.');
        $say('tax_due_before_the_statement_begins', $taxes['standings'][TaxLiability::PAYMENT_NOT_RECORDED] ?? 0,
            'Some tax fell due before this statement begins and nobody recorded whether it was paid. It is listed and is in no balance.',
            'استُحقت ضريبة قبل بداية هذا البيان ولم يسجّل أحد ما إذا كانت قد سُدِّدت. وهي مذكورة وليست في أي رصيد.');
        $say('tax_on_days_that_have_not_begun', $taxes['standings'][TaxLiability::NOT_BEGUN] ?? 0,
            'Tax on a period that has not begun is left out, as the sales of that period are.',
            'الضريبة عن فترة لم تبدأ متروكة، كما تُركت مبيعات تلك الفترة.');
        $say('tax_with_no_source', $taxes['standings'][TaxLiability::NO_SOURCE] ?? 0,
            'Some tax falls due that cannot be worked out here, because no source for it is connected. No balance includes it.',
            'تُستحق ضريبة لا يمكن احتسابها هنا لعدم ربط مصدر لها. ولا يشملها أي رصيد.');
        $say('tax_with_no_day', $undated,
            'Some tax has no day on which it falls due, so it is listed and is in no column.',
            'بعض الضريبة بلا يوم استحقاق، فهي مذكورة وليست في أي عمود.');
        $say('tax_owed_back', $taxes['standings'][TaxLiability::OWED_BACK] ?? 0,
            'An authority owes some tax back. It is not counted, because nothing says when it will arrive.',
            'تدين جهة رسمية بضريبة مستردة. وهي غير محتسبة إذ لا شيء يحدد متى تصل.');

        return $warnings;
    }

    private static function plus(Metric $sum, Metric $next): Metric
    {
        if (! $sum->isAvailable()) {
            return $sum;
        }

        $a = $sum->money();
        $b = $next->money();

        return match (true) {
            $a === null || $b === null => $next,
            $sum->state === Metric::ESTIMATED || $next->state === Metric::ESTIMATED => self::estimate($a->plus($b)),
            default => Metric::ok($a->plus($b)),
        };
    }

    private static function estimate(Money $money): Metric
    {
        return Metric::estimated($money, self::BASIS, basisAr: self::BASIS_AR);
    }
}
