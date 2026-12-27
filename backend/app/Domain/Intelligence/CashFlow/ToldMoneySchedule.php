<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\CashFlow;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\Money;

/**
 * Money that payers, carriers and subscriptions bring and that stands on no invoice, on the days it is expected.
 *
 * It goes into the balance with assumptions only, and only where the sales behind it are known to be on no invoice:
 * an open invoice is counted as money to come already, and one that was paid is in the cash the statement begins with.
 * What is left out is listed with its reason, and what may not be used of the cash stands beside the opening balance.
 */
final class ToldMoneySchedule
{
    private const BASIS = 'Expected on the word of whoever pays it. Nothing in the books says so yet.';

    private const BASIS_AR = 'متوقع بناءً على ما يذكره من سيدفعه، ولا شيء في الدفاتر يذكره بعد.';

    public function __construct(private readonly ToldMoneySource $source, private readonly DatedPayments $payments) {}

    /** @return array{inflows: array<string, Metric>, total: Metric, items: list<array<string, mixed>>, counted: int, hidden: int, restricted: ?Metric, held: list<array<string, mixed>>} */
    public function schedule(MetricContext $context, Horizon $horizon): array
    {
        $nothing = Metric::ok(Money::zero($context->reportingCurrency));
        $inflows = array_fill_keys($horizon->buckets(), $nothing);
        $total = $nothing;
        $items = [];
        ['receipts' => $receipts, 'hidden' => $hidden] = $this->source->onItsWay($context, $horizon);

        foreach ($receipts as $one) {
            $placement = DatedPayments::placement($one->on, $horizon);
            $figure = null;

            if ($one->standing === ToldReceipt::EXPECTED && $placement === DatedPayments::IN_WINDOW) {
                $money = $this->payments->counted($one->amount, $context, $one->companyId, $horizon);
                $figure = $money instanceof Money ? self::estimate($money) : $money;

                // One without a rate is listed with its reason. Taking it into the sum would take the whole balance away for a hope.
                if ($figure->isAvailable()) {
                    $bucket = DatedPayments::bucket((string) $one->on, $horizon);
                    $inflows[$bucket] = self::plus($inflows[$bucket], $figure);
                    $total = self::plus($total, $figure);
                }
            }

            $items[] = [
                'key' => $one->key, 'kind' => $one->kind, 'from' => $one->from, 'count' => $one->count, 'entity' => $one->entity, 'entity_ar' => $one->entityAr, 'amount' => $one->amount, 'counted' => $figure,
                'on' => $one->on, 'placement' => $placement, 'standing' => $one->standing, 'page' => $one->page,
            ];
        }

        [$restricted, $held] = $this->restricted($context, $horizon);

        return [
            'inflows' => $inflows, 'total' => $total, 'items' => $items, 'counted' => count(array_filter($items, static fn (array $one): bool => $one['counted']?->isAvailable() === true)), 'hidden' => $hidden, 'restricted' => $restricted, 'held' => $held,
        ];
    }

    /**
     * What a reader has to be told about it.
     *
     * @param  array{items: list<array<string, mixed>>, counted: int, hidden: int, restricted: ?Metric, ...}  $told
     * @return list<array<string, mixed>>
     */
    public static function warnings(array $told): array
    {
        $standings = array_count_values(array_column($told['items'], 'standing'));
        $warnings = [];
        $say = static function (string $code, int $count, string $en, string $ar) use (&$warnings): void {
            if ($count > 0) {
                $warnings[] = ['code' => $code, 'receipts' => $count, 'en' => $en, 'ar' => $ar];
            }
        };

        $say('told_money_counted', $told['counted'],
            'Payouts, cash of carriers and renewals that are on no invoice are in the balance with assumptions only, on the day they are expected.',
            'التحويلات ونقد شركات التوصيل وتجديدات الاشتراكات التي لا ترد في أي فاتورة تدخل في الرصيد مع الافتراضات وحده، في اليوم المتوقع لها.');
        $say('told_money_in_the_books', $standings[ToldReceipt::IN_THE_BOOKS] ?? 0,
            'Some money on its way belongs to sales that are invoiced. The books count them already, so it is listed and counted once.',
            'بعض الأموال القادمة تخص مبيعات صدرت بها فواتير. وتحسبها الدفاتر من قبل، لذلك تُذكر هنا وتُحسب مرة واحدة.');
        $say('told_money_not_told_apart', $standings[ToldReceipt::NOT_TOLD_APART] ?? 0,
            'Of some money on its way it is not known whether the books count it already. It is listed and is in no balance.',
            'بعض الأموال القادمة لا يُعرف هل تحسبها الدفاتر من قبل. وهي مذكورة وليست في أي رصيد.');
        $say('told_money_late', $standings[ToldReceipt::LATE] ?? 0,
            'Some money should have come before this statement begins and no bank showed it. It is listed and is in no balance.',
            'بعض الأموال كان ينبغي أن تصل قبل بداية هذا البيان ولم يظهرها أي بنك. وهي مذكورة وليست في أي رصيد.');
        $say('told_money_without_a_day', $standings[ToldReceipt::NO_DAY_KNOWN] ?? 0,
            'Of some money on its way nobody told the day. It is listed and is in no balance.',
            'بعض الأموال القادمة لم يُذكر يوم وصولها. وهي مذكورة وليست في أي رصيد.');
        $say('told_money_of_other_books', $standings[ToldReceipt::NOT_ALL_BOOKS_HERE] ?? 0,
            'Some money on its way belongs to a company whose books are not all in this statement. It is listed and is in no balance.',
            'بعض الأموال القادمة تخص شركة ليست كل دفاترها في هذا البيان. وهي مذكورة وليست في أي رصيد.');
        $say('told_money_hidden', $told['hidden'],
            'There is money on its way that you may not see. It is in no balance here.',
            'توجد أموال قادمة لا تملك صلاحية الاطلاع عليها. وهي ليست في أي رصيد هنا.');

        if ($told['restricted']?->money()?->isPositive()) {
            $said = $told['restricted']->money()->rounded()->toDecimalString().' '.$told['restricted']->money()->currency;
            $say('restricted_money_in_the_balances', 1,
                "Of the money at the banks {$said} is restricted and may not be used. It is in the balances here, as far as the books hold it.",
                "من الأموال لدى البنوك مبلغ {$said} مقيَّد الاستخدام ولا يجوز استخدامه. وهو داخل في الأرصدة هنا بقدر ما تحمله الدفاتر.");
        }

        return $warnings;
    }

    /** @return array{0: ?Metric, 1: list<array<string, mixed>>} */
    private function restricted(MetricContext $context, Horizon $horizon): array
    {
        $sum = null;
        $held = [];

        foreach ($this->source->restricted($context) as $one) {
            $money = $this->payments->counted($one['amount'], $context, $one['companyId'], $horizon);
            $figure = $money instanceof Money ? Metric::ok($money) : $money;
            $sum = $sum === null ? $figure : ($sum->money() === null || $figure->money() === null ? Metric::missingAs($sum->money() === null ? $sum : $figure) : Metric::ok($sum->money()->plus($figure->money())));
            $held[] = array_diff_key($one, ['companyId' => true]) + ['counted' => $figure];
        }

        return [$sum, $held];
    }

    private static function plus(Metric $sum, Metric $next): Metric
    {
        $a = $sum->money();
        $b = $next->money();

        return $a !== null && $b !== null ? self::estimate($a->plus($b)) : $next;
    }

    private static function estimate(Money $money): Metric
    {
        return Metric::estimated($money, self::BASIS, basisAr: self::BASIS_AR);
    }
}
