<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * The legal costs and fines that are still to pay, laid out across the horizon.
 *
 * They ride in the assumed chain with a column of their own. Somebody wrote each of them on the legal
 * register and nothing ties it to a bill or an order in the books, so counting one among the bills
 * could count it twice in the balance that is read as the firm one.
 *
 * One this reader may not see stops the assumed chain, as every withheld outflow here does: a balance
 * that left it out in silence would be too high by an amount nobody mentioned.
 */
final class LegalPaymentSchedule
{
    private const BASIS = 'Still to pay according to the legal register. Nothing ties it to a bill in the books.';

    private const BASIS_AR = 'لم يُسدَّد بعد بحسب السجل القانوني، ولا يربطه شيء بفاتورة في الدفاتر.';

    public function __construct(
        private readonly LegalPaymentSource $source,
        private readonly DatedPayments $payments,
    ) {}

    /** @return array{outflows: array<string, Metric>, total: Metric, items: list<array<string, mixed>>, counted: int} */
    public function schedule(MetricContext $context, Horizon $horizon): array
    {
        $nothing = Metric::ok(Money::zero($context->reportingCurrency));
        $outflows = array_fill_keys($horizon->buckets(), $nothing);
        $total = $nothing;
        $counted = 0;
        $items = [];

        foreach ($this->source->agreed($context, $horizon) as $cost) {
            $placement = DatedPayments::placement($cost->on, $horizon);
            $goesIn = $cost->standing === LegalPayment::OWED && $placement === DatedPayments::IN_WINDOW;
            $figure = null;

            if ($goesIn) {
                $money = $this->payments->counted($cost->amount, $context, $cost->companyId, $horizon);
                $figure = $money instanceof Money ? self::estimate($money) : $money;
                $bucket = DatedPayments::bucket($cost->on, $horizon);
                $outflows[$bucket] = self::plus($outflows[$bucket], $figure);
                $total = self::plus($total, $figure);
                $counted++;
            }

            $items[] = [
                'key' => $cost->key,
                'label' => $cost->label,
                'label_ar' => $cost->labelAr,
                'entity' => $cost->entity,
                'entity_ar' => $cost->entityAr,
                'amount' => $cost->amount,
                'counted' => $figure,
                'on' => $cost->on,
                'placement' => $placement,
                'standing' => $cost->standing,
                'page' => $cost->page,
            ];
        }

        return ['outflows' => $outflows, 'total' => $total, 'items' => $items, 'counted' => $counted];
    }

    /**
     * What a reader has to be told about them.
     *
     * @param  array{items: list<array<string, mixed>>, counted: int, ...}  $costs
     * @return list<array<string, mixed>>
     */
    public static function warnings(array $costs): array
    {
        $standings = array_count_values(array_column($costs['items'], 'standing'));
        $warnings = [];
        $say = static function (string $code, int $count, string $en, string $ar) use (&$warnings): void {
            if ($count > 0) {
                $warnings[] = ['code' => $code, 'costs' => $count, 'en' => $en, 'ar' => $ar];
            }
        };

        $say('legal_costs_agreed', $costs['counted'],
            'Legal costs and fines still to pay are in the balance with assumptions only. Nothing ties them to a bill or an order in the books, so check that none of them is there as well.',
            'التكاليف القانونية والغرامات التي لم تُسدَّد بعد تدخل في الرصيد مع الافتراضات وحده. ولا يربطها شيء بفاتورة أو أمر شراء في الدفاتر، فتحقق من أن أياً منها ليس هناك أيضاً.');
        $say('legal_costs_due_before_the_statement_begins', $standings[LegalPayment::PAYMENT_NOT_RECORDED] ?? 0,
            'Some legal costs or fines fell due before this statement begins and nobody recorded whether they were paid. They are listed and are in no balance.',
            'استُحقت تكاليف قانونية أو غرامات قبل بداية هذا البيان ولم يسجّل أحد ما إذا كانت قد سُدِّدت. وهي مذكورة وليست في أي رصيد.');
        $say('legal_costs_of_other_books', $standings[LegalPayment::NOT_ALL_BOOKS_HERE] ?? 0,
            'Some legal costs or fines belong to a company whose books are not all in this statement. They are listed and are in no balance.',
            'بعض التكاليف القانونية أو الغرامات لشركة ليست كل دفاترها في هذا البيان. وهي مذكورة وليست في أي رصيد.');
        $say('legal_costs_without_a_day', $standings[LegalPayment::NO_DAY_KNOWN] ?? 0,
            'Some fines are owed and the day they are to be paid by is not on record. They are listed and are in no balance, so the balance is higher than it will be.',
            'بعض الغرامات مستحقة ولم يُسجَّل آخر يوم لسدادها. وهي مذكورة وليست في أي رصيد، فالرصيد أعلى مما سيكون عليه.');

        return $warnings;
    }

    private static function plus(Metric $sum, Metric $next): Metric
    {
        if (! $sum->isAvailable()) {
            return $sum;
        }

        $a = $sum->money();
        $b = $next->money();

        return $a !== null && $b !== null ? self::estimate($a->plus($b)) : $next;
    }

    private static function estimate(Money $money): Metric
    {
        return Metric::estimated($money, self::BASIS, basisAr: self::BASIS_AR);
    }
}
