<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * The taxes that fall due, laid out across the horizon.
 *
 * Two figures in every column and never one. A tax that is on record, on a return that was handed in
 * or in an assessment, is owed as a bill is, and leaves from the same balance as the bills. A tax
 * worked out from the rules is an estimate nobody has filed, so it rides in the assumed chain with a
 * column of its own.
 *
 * ## The double count this class exists to avoid
 *
 * One tax of one period reaches this schedule once: as its record once there is one, and as an
 * estimate until then. What was paid of it is off already. Where somebody has said which entry of
 * the books it is, the payables carry it and it is named here without being counted again, and so is
 * a period whose days another period already speaks for.
 *
 * ## What is never left out
 *
 * A tax on record that has not been paid and that no recorded event ended. It is counted however long
 * ago it fell due, and first where nobody recorded a day for it: whether anybody said that it was paid
 * makes no difference to that.
 *
 * ## What is named and not counted
 *
 * An estimate due before the statement begins that nobody recorded a payment of: whether it was paid
 * is not known. A tax on days that have not begun: the sales it would be charged on are not in the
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
     *     items: list<array<string, mixed>>, counted: array{filed: int, worked_out: int}, standings: array<string, int>,
     *     notes: array{overdue: int, undated: int, overlapping: int, beside: int},
     *     spoken_for: array<string, string>, entries: list<string>
     * }
     */
    public function schedule(MetricContext $context, Horizon $horizon): array
    {
        $nothing = Money::zero($context->reportingCurrency);
        $filed = array_fill_keys($horizon->buckets(), Metric::ok($nothing));
        $workedOut = array_fill_keys($horizon->buckets(), Metric::ok($nothing));
        $totals = [Stratum::CONFIRMED => Metric::ok($nothing), Stratum::ASSUMED => Metric::ok($nothing)];
        $counted = [Stratum::CONFIRMED => 0, Stratum::ASSUMED => 0];
        $notes = ['overdue' => 0, 'undated' => 0, 'overlapping' => 0, 'beside' => 0];
        $items = $spokenFor = $entries = [];

        foreach ($this->source->fallingDue($context, $horizon) as $tax) {
            if ($tax->isEntry !== null) {
                $entries[] = $tax->isEntry;
            }

            $placement = DatedPayments::placement($tax->on, $horizon);
            $isRecorded = $tax->stratum === Stratum::CONFIRMED;
            $isFirst = $placement === DatedPayments::BEFORE || ($placement === DatedPayments::UNDATED && $isRecorded);
            // Still owed from before it begins, or with no day on record: it leaves first, as an overdue bill does.
            $goesIn = $tax->standing === TaxLiability::OWED && ($isFirst || $placement === DatedPayments::IN_WINDOW);
            $figure = $tax->amount;

            if ($goesIn) {
                $money = $this->payments->counted($tax->counts ?? $tax->amount, $context, $tax->companyId, $horizon);
                $figure = match (true) {
                    ! $money instanceof Money => $money,
                    $isRecorded => Metric::ok($money),
                    default => self::estimate($money),
                };
                $bucket = $isFirst ? $horizon->buckets()[0] : DatedPayments::bucket((string) $tax->on, $horizon);

                if ($isRecorded) {
                    $filed[$bucket] = self::plus($filed[$bucket], $figure);
                } else {
                    $workedOut[$bucket] = self::plus($workedOut[$bucket], $figure);
                }

                $totals[$tax->stratum] = self::plus($totals[$tax->stratum], $figure);
                $counted[$tax->stratum]++;
                $notes['overdue'] += $isRecorded && $placement === DatedPayments::BEFORE ? 1 : 0;
                $notes['undated'] += $placement === DatedPayments::UNDATED ? 1 : 0;
            }

            $notes['overlapping'] += $goesIn && $tax->overlaps ? 1 : 0;
            $notes['beside'] += $goesIn && $tax->isBesideAnEntry ? 1 : 0;

            // A plan to pay it would be the same money again.
            if (($goesIn && $figure->isAvailable()) || in_array($tax->standing, TaxLiability::SPOKEN_FOR, true)) {
                $spokenFor[$tax->ref] = $goesIn ? TaxLiability::OWED : ($spokenFor[$tax->ref] ?? $tax->standing);
            }

            if ($tax->standing === TaxLiability::SETTLED) {
                continue;
            }

            $items[] = [
                'key' => $tax->key,
                'label' => $tax->label,
                'label_ar' => $tax->labelAr,
                'kind' => $tax->kind,
                'place' => $tax->place,
                'place_ar' => $tax->placeAr,
                'period' => ['from' => $tax->from, 'to' => $tax->to],
                'company_id' => $tax->companyId,
                'amount' => $tax->amount,
                'counted' => $goesIn ? $figure : null,
                'why' => $tax->why[0] ?? null,
                'why_ar' => $tax->why[1] ?? null,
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
            'notes' => $notes,
            // By company, place, tax and period: what a plan to pay it, or a cost that repeats, must not add to.
            'spoken_for' => $spokenFor,
            'entries' => array_values(array_unique($entries)),
        ];
    }

    /**
     * What a reader has to be told about the taxes in the statement, and about those that are not.
     *
     * @param  array{items: list<array<string, mixed>>, counted: array{filed: int, worked_out: int}, standings: array<string, int>, notes: array{overdue: int, undated: int, overlapping: int, beside: int}, ...}  $taxes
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
        $undated = count(array_filter($taxes['items'], static fn (array $item): bool => $item['standing'] === TaxLiability::OWED
            && $item['placement'] === DatedPayments::UNDATED && $item['counted'] === null));

        $say('tax_worked_out_from_rules', $taxes['counted']['worked_out'],
            'Tax that falls due and has no return yet is worked out from approved rules on what the books hold today. It is in the balance with assumptions only.',
            'الضريبة المستحقة التي لم يُقدَّم إقرارها بعد محتسبة من القواعد المعتمدة على ما في الدفاتر اليوم، وتدخل في الرصيد مع الافتراضات وحده.');
        $say('recorded_tax_is_overdue', $taxes['notes']['overdue'],
            'Some tax on record fell due before this statement begins and is not on record as paid in full. It is counted first, because it is owed until its payment or a documented event is recorded.',
            'استُحقت ضريبة مسجَّلة قبل بداية هذا البيان وليست مسجَّلة على أنها سُدِّدت بالكامل. وهي محتسبة أولاً، لأنها تبقى مستحقة حتى يُسجَّل سدادها أو حدث موثَّق ينهيها.');
        $say('recorded_tax_with_no_day', $taxes['notes']['undated'],
            'Some tax on record has no day on which it falls due. It is counted first.',
            'بعض الضريبة المسجَّلة بلا يوم استحقاق، وهي محتسبة أولاً.');
        $say('tax_periods_that_overlap', $taxes['notes']['overlapping'],
            'Two periods of one tax share some of their days, and no record says how much of each belongs to them. Both are counted in full. Check their dates.',
            'تتشارك فترتان لضريبة واحدة في بعض أيامهما، ولا سجل يحدّد نصيب كل منهما منها. وكلتاهما محتسبة بالكامل، فراجع تواريخهما.');
        $say('tax_beside_an_open_entry', $taxes['notes']['beside'],
            'The books hold an open entry that may be the same tax as one counted here. Until somebody says so, both are counted. If it is, name the entry on the tax ledger.',
            'في الدفاتر قيد مفتوح قد يكون هو نفسه ضريبة محتسبة هنا. وإلى أن يُذكر ذلك يُحتسب الاثنان معاً. فإن كان هو، فاذكر القيد في سجل الضرائب.');
        $say('tax_counted_in_another_period', ($taxes['standings'][TaxLiability::IN_ITS_PARTS] ?? 0) + ($taxes['standings'][TaxLiability::IN_A_LONGER_PERIOD] ?? 0),
            'Some periods of one tax lie inside others. Each day is counted once, and each line says in which.',
            'بعض فترات الضريبة الواحدة تقع داخل فترات أخرى. ويُحتسب كل يوم مرة واحدة، ويذكر كل سطر في أيها.');
        $say('tax_due_before_the_statement_begins', $taxes['standings'][TaxLiability::PAYMENT_NOT_RECORDED] ?? 0,
            'Some tax that was only estimated fell due before this statement begins and nobody recorded whether it was paid. It is listed and is in no balance.',
            'استُحقت ضريبة مقدَّرة فقط قبل بداية هذا البيان ولم يسجّل أحد ما إذا كانت قد سُدِّدت. وهي مذكورة وليست في أي رصيد.');
        $say('tax_no_longer_estimated', $taxes['standings'][TaxLiability::ESTIMATE_STOPPED] ?? 0,
            'Some tax is no longer estimated, because its register was turned off and its registration is on record as ended. It is listed and is in no balance.',
            'لم تعد بعض الضريبة تُقدَّر، لأن سجلها أُوقف وتسجيلها مسجَّل أنه انتهى. وهي مذكورة وليست في أي رصيد.');
        $say('tax_on_days_that_have_not_begun', $taxes['standings'][TaxLiability::NOT_BEGUN] ?? 0,
            'Tax on a period that has not begun is left out, as the sales of that period are.',
            'الضريبة عن فترة لم تبدأ متروكة، كما تُركت مبيعات تلك الفترة.');
        $say('tax_with_no_source', $taxes['standings'][TaxLiability::NO_SOURCE] ?? 0,
            'Some tax falls due that cannot be worked out here, because no source for it is connected. No balance includes it.',
            'تُستحق ضريبة لا يمكن احتسابها هنا لعدم ربط مصدر لها. ولا يشملها أي رصيد.');
        $say('tax_with_no_day', $undated,
            'Some estimated tax has no day on which it falls due, so it is listed and is in no column.',
            'بعض الضريبة المقدَّرة بلا يوم استحقاق، فهي مذكورة وليست في أي عمود.');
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
