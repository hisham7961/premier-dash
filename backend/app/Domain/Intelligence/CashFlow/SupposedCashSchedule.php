<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * The payments a scenario supposes, laid out across the horizon.
 *
 * The weakest thing in the statement: nobody has decided any of it. So it rides in the assumed chain
 * with its own column, and no figure headed closing cash can contain it.
 *
 * A payment on a day inside the window goes in that day's bucket. One with no day is listed with the
 * reason, because choosing a day for it would be planning somebody's cash around a guess. One whose
 * amount could not be worked out stops the chain, as every other unreadable flow here does: leaving
 * it out would publish a balance that is too high by exactly the part nobody could value.
 *
 * An official schedule often gives a range. The top of it is what is counted, and the item says so:
 * this statement exists to show when the money could run short.
 */
final class SupposedCashSchedule
{
    private const BASIS = 'Supposed by a scenario. Nothing here has been decided, assessed or recorded.';

    private const BASIS_AR = 'مفترض في سيناريو. لم يُقرَّر شيء منه ولم يُقدَّر ولم يُسجَّل.';

    public function __construct(private readonly DatedPayments $payments) {}

    /**
     * @return array{outflows: array<string, Metric>, total: Metric, items: list<array<string, mixed>>, undated: int, outside: int}
     */
    public function schedule(MetricContext $context, Horizon $horizon, ?SupposedOutflows $supposed): array
    {
        $currency = $context->reportingCurrency;
        $nothing = self::estimate(Money::zero($currency));
        $outflows = array_fill_keys($horizon->buckets(), $nothing);
        $total = $nothing;
        $items = [];

        foreach ($supposed->flows ?? [] as $flow) {
            $counted = $this->payments->counted($flow['amount'], $context, $supposed->companyId, $horizon);
            $counted = $counted instanceof Money ? self::estimate($counted) : $counted;
            $placement = DatedPayments::placement($flow['on'], $horizon);

            if ($placement === DatedPayments::IN_WINDOW) {
                $bucket = DatedPayments::bucket($flow['on'], $horizon);
                $outflows[$bucket] = self::plus($outflows[$bucket], $counted);
                $total = self::plus($total, $counted);
            }

            $items[] = [
                'key' => $flow['key'],
                'label' => $flow['label'],
                'label_ar' => $flow['label_ar'],
                'amount' => $flow['amount'],
                'counted' => $counted,
                'counted_at_the_top_of_its_range' => $flow['amount']->isRange(),
                'on' => $flow['on'],
                'placement' => $placement,
                'why_undated' => $flow['why_undated'],
                'why_undated_ar' => $flow['why_undated_ar'],
            ];
        }

        $placements = array_column($items, 'placement');

        return [
            'outflows' => $outflows,
            'total' => $total,
            'items' => $items,
            'undated' => count(array_keys($placements, DatedPayments::UNDATED, true)),
            'outside' => count(array_filter($placements, static fn (string $p): bool => in_array($p, [DatedPayments::BEFORE, DatedPayments::BEYOND], true))),
        ];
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
