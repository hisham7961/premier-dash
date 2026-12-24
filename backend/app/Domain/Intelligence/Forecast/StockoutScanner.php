<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Forecast;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ProductUnit;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Intelligence\FactSource;
use App\Domain\Intelligence\Grain;
use App\Domain\Intelligence\HistoricalCoverage;
use App\Domain\Support\PeriodName;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Reconstructs what was on the shelf, bucket by bucket, for one product.
 *
 * Odoo stores the quantity on hand *now* — `stock.quant`, mirrored into `inventory_balances` —
 * and every movement that led to it. It does not store what was on hand in March. So March is
 * today's balance walked back through every movement since, which is an arithmetic identity and
 * not an estimate, on one condition: that every movement in between is in the mirror. That
 * condition is the first thing checked and the usual reason this refuses.
 *
 * `ComparisonEngine` records the same gap for any historical balance and declines to compare
 * one. This is the narrow case where the walk is worth doing, because a stock-out is a fact about
 * one product's shelf and the walk over one product's movements is small.
 */
final class StockoutScanner
{
    /**
     * @param  list<int>  $productIds  the products the forecast was filtered to
     */
    public function scan(array $productIds, string $grain, MetricContext $context): StockoutScan
    {
        if (! $context->can(Permissions::INVENTORY_VIEW)) {
            /*
             * The forecast itself may be of revenue, which an inventory reader has no part in and
             * a sales reader is entitled to. Asking the shelf is a second question about a second
             * permission, and answering it as a side effect of a sales question would be the
             * "aggregates" and "related-record drilldowns" route §27 names.
             */
            return StockoutScan::notScanned(
                'Whether stock ran out is a question about inventory, and this reader does not '
                    .'hold the inventory permission. The projection is unaffected; what is missing '
                    .'is the note saying whether its history was limited by supply.',
                'نفاد المخزون سؤال عن المخزون، وهذا القارئ لا يملك صلاحية المخزون. الإسقاط غير '
                    .'متأثر؛ والناقص هو التنبيه إلى ما إذا كان تاريخه مقيَّداً بالتوريد.',
            );
        }

        if (count($productIds) !== 1) {
            /*
             * A stock-out is a statement about a shelf. "The catalogue had nothing on hand" is
             * true of a company that was out of one line in two thousand, and a combined figure
             * would be dominated by whichever line is slowest, so the flag would appear on every
             * bucket of every unfiltered forecast and mean nothing by the third time it was read.
             */
            return StockoutScan::notScanned(
                $productIds === []
                    ? 'A stock-out is a fact about one product\'s shelf, and this question is not '
                        .'about one product. Filter the forecast to a product to have its history '
                        .'checked for buckets where supply, rather than demand, set the figure.'
                    : 'This question covers '.count($productIds).' products, and a stock-out is a '
                        .'fact about one shelf: a combined answer would flag every bucket in which '
                        .'any one of them ran out. Ask one product at a time.',
                $productIds === []
                    ? 'نفاد المخزون واقعة تخص رفّ منتج واحد، وهذا السؤال ليس عن منتج واحد. '
                        .'رشِّح الإسقاط على منتج ليُفحص تاريخه بحثاً عن فترات حدّدها التوريد لا الطلب.'
                    : 'يشمل هذا السؤال '.count($productIds).' منتجاً، ونفاد المخزون واقعة تخص '
                        .'رفاً واحداً: الجواب المجمَّع سيُعلِّم كل فترة نفد فيها أيٌّ منها. اسأل عن '
                        .'منتج واحد في كل مرة.',
            );
        }

        $productId = $productIds[0];
        $from = Grain::bucketStart($grain, $context->range->start->startOfDay());
        $now = CarbonImmutable::now(BusinessTime::zone());

        $reach = HistoricalCoverage::importedFrom([FactSource::RETURNED_GOODS], $context);

        if ($reach !== null && $reach->greaterThan($from)) {
            /*
             * The identity only holds over a complete run of movements. A backfill that has
             * reached May cannot say what was on the shelf in March: the walk would silently treat
             * every March movement as though it had not happened, and the reconstructed balance
             * would be wrong by exactly the quantity that moved in the part nobody imported —
             * most likely wrong in the direction that invents a stock-out, since a missing receipt
             * subtracts from the past.
             */
            return StockoutScan::notScanned(
                'The goods movements behind this balance have been imported back to '
                    .PeriodName::day($reach->toDateString(), 'en').', and this history begins on '.PeriodName::day($from->toDateString(), 'en')
                    .'. A past balance is today\'s balance less everything that moved since, so a '
                    .'run with a hole in it is not a balance at all. The backfill reaching this '
                    .'window would answer it.',
                'حركات البضاعة خلف هذا الرصيد مستوردة رجوعاً إلى '.PeriodName::day($reach->toDateString(), 'ar')
                    .'، وهذا التاريخ يبدأ في '.PeriodName::day($from->toDateString(), 'ar').'. والرصيد الماضي هو رصيد '
                    .'اليوم ناقص كل ما تحرّك منذئذ، فالسلسلة المثقوبة ليست رصيداً أصلاً. '
                    .'وصولُ التعبئة التاريخية إلى هذه النافذة يجيب عنه.',
            );
        }

        $onHand = $this->currentBalance($productId, $context);
        $movements = $this->movements($productId, $from, $context, ProductUnit::of([$productId])[$productId] ?? null);

        if ($movements instanceof StockoutScan) {
            return $movements;
        }

        [$rows, $unit] = $movements;

        return $this->walk(
            $rows,
            $onHand,
            $from,
            $now,
            // The buckets reported are the history's, and the walk's end is today's balance,
            // which are the same thing only when the window ends now. A window closed in March
            // still has to be walked to today — the opening balance is derived by subtracting
            // everything that moved since — but reporting the months after it would attach
            // buckets to a projection whose history does not contain them.
            $context->range->end->endOfDay(),
            $grain,
            $unit,
        );
    }

    /** What the mirror says is on the shelf right now, across the companies in scope. */
    private function currentBalance(int $productId, MetricContext $context): BigDecimal
    {
        $sum = DB::table('inventory_balances')
            ->whereNull('removed_at')
            ->whereIn('company_id', $context->companyIds)
            ->where('product_id', $productId)
            // Physical stock only. A quant in a customer or supplier location is the record of
            // goods that have left or not yet arrived, and adding it to the shelf would count
            // every delivery twice — once as gone and once as still there.
            ->where('location_usage', 'internal')
            ->sum('quantity');

        return BigDecimal::of((string) ($sum ?? 0));
    }

    /**
     * Every completed movement from the window's start onwards, oldest first, as a net change.
     *
     * Answers why nothing was scanned where one of them has no quantity, or they cannot be put on
     * one scale.
     *
     * @return array{0: list<array{at: CarbonImmutable, delta: BigDecimal}>, 1: ?string}|StockoutScan
     */
    private function movements(int $productId, CarbonImmutable $from, MetricContext $context, ?ProductUnit $kept): array|StockoutScan
    {
        $toReference = UnitBasis::toReference('u');
        $usable = UnitBasis::usable('u');
        $group = UnitBasis::group('u');

        $rows = DB::table('inventory_movements as f')
            ->leftJoin('units_of_measure as u', 'u.id', '=', 'f.uom_id')
            ->whereNull('f.removed_at')
            ->whereIn('f.company_id', $context->companyIds)
            ->where('f.product_id', $productId)
            // A movement in any other state is a plan. Counting a planned delivery as stock that
            // left the shelf would report a stock-out that has not happened and may not.
            ->where('f.state', 'done')
            ->where('f.date', '>=', $from->utc()->toDateTimeString())
            ->orderBy('f.date')
            ->orderBy('f.id')
            ->selectRaw(
                'f.date as at, f.quantity as quantity, f.location_usage as src, '
                    .'f.location_dest_usage as dst, '
                    ."case when {$usable} then ({$toReference}) else null end as factor, "
                    ."case when u.id is not null then {$group} else null end as grp, "
                    .'coalesce(u.reference_name, u.name) as reference'
            )
            ->get();

        // The shelf is counted in the unit of the product, so that is the unit the walk is told in and
        // the first kind every movement has to agree with.
        $groups = $kept === null ? [] : [$kept->group => true];
        $unit = $kept?->name;
        $out = [];

        foreach ($rows as $row) {
            $delta = $this->delta($row);

            if ($delta === null) {
                return StockoutScan::notScanned(
                    'Odoo has not said how much was moved in some of this product\'s goods movements, so '
                        .'what was on the shelf before them cannot be worked out.',
                    'لم يقل أودو كم بلغت الكمية المنقولة في بعض حركات بضاعة هذا المنتج، فلا يمكن حساب '
                        .'ما كان على الرف قبلها.',
                );
            }

            if ($delta->isZero()) {
                // An internal transfer between a company's own shelves, or a movement between two
                // outside locations: the quantity on hand does not change, so neither does the
                // walk. Skipped before the unit is read, so a transfer written in an unconvertible
                // unit does not refuse a scan it could not have affected.
                continue;
            }

            if ($row->grp === null || $row->factor === null) {
                /*
                 * A movement whose unit the mirror cannot convert. Not refused outright, because
                 * Odoo leaves `product_uom_id` unset on plenty of ordinary moves and the mapper
                 * records that honestly as "unknown unit"; treated as the product's own unit,
                 * which is what Odoo means by an unset one and what the quant it leads to is
                 * counted in.
                 */
                $out[] = ['at' => $this->moment($row->at), 'delta' => $delta];

                continue;
            }

            $groups[(string) $row->grp] = true;

            if (count($groups) > 1) {
                return StockoutScan::notScanned(
                    'This product\'s goods movements are written in units that do not convert into '
                        .'one another, so there is no single quantity to walk back. A balance cannot be '
                        .'reconstructed from quantities that do not add.',
                    'حركات بضاعة هذا المنتج مكتوبة بوحدات لا تتحوّل إحداها إلى الأخرى، فلا كمية '
                        .'واحدة للسير عكسياً بها. ولا يمكن إعادة بناء رصيد من كميات لا تُجمع.',
                );
            }

            $unit ??= $row->reference !== null ? (string) $row->reference : null;
            $out[] = [
                'at' => $this->moment($row->at),
                'delta' => $this->kept($delta->multipliedBy(BigDecimal::of((string) $row->factor)), $kept),
            ];
        }

        return [$out, $unit];
    }

    /**
     * What one movement does to the quantity on hand.
     *
     * Read from the two location usages rather than from a direction column, because Odoo has no
     * direction column: a move is a pair of locations, and whether it is a receipt, a delivery, a
     * transfer or a scrap is a statement about that pair. Both-internal nets to nothing. Null where
     * it crossed the shelf and how much of it did is not known.
     */
    private function delta(object $row): ?BigDecimal
    {
        $in = $row->dst === 'internal';
        $out = $row->src === 'internal';

        if ($in === $out) {
            return BigDecimal::zero();
        }

        if ($row->quantity === null) {
            return null;
        }

        $quantity = BigDecimal::of((string) $row->quantity);

        return $in ? $quantity : $quantity->negated();
    }

    /** A movement counted in the reference unit, in the unit the product is kept in. */
    private function kept(BigDecimal $inReference, ?ProductUnit $unit): BigDecimal
    {
        return $unit === null ? $inReference : $unit->fromReference($inReference);
    }

    private function moment(string $at): CarbonImmutable
    {
        // Stored in UTC, read in business time, because the buckets this is attributed to are
        // business-time buckets and a movement at 22:00 Kuwait is the next UTC day.
        return CarbonImmutable::parse($at, 'UTC')->setTimezone(BusinessTime::zone());
    }

    /**
     * Walk the balance forward from the window's start and record the days spent at nought.
     *
     * The opening balance is today's less everything that moved since, so the walk ends exactly
     * where it started from — which is an identity rather than a check. What the walk is for is
     * the path between the two, which neither end shows.
     *
     * @param  list<array{at: CarbonImmutable, delta: BigDecimal}>  $rows
     */
    private function walk(
        array $rows,
        BigDecimal $onHand,
        CarbonImmutable $from,
        CarbonImmutable $now,
        CarbonImmutable $reportTo,
        string $grain,
        ?string $unit,
    ): StockoutScan {
        $net = BigDecimal::zero();

        foreach ($rows as $row) {
            $net = $net->plus($row['delta']);
        }

        $balance = $onHand->minus($net);
        $opening = $balance;
        $wentNegative = $balance->isNegative();

        /*
         * A day is counted when the shelf held nothing at any point in it, not when it closed at
         * nothing.
         *
         * The conservative direction, deliberately. A line ordered down to nought on the 3rd and
         * restocked on the 4th closed both days with stock and was unavailable in between, and a
         * pharmacy's stock-outs look exactly like that. Counting closing balances would report a
         * clean history for a line that was unavailable half the month, which is the failure this
         * exists to prevent; counting an instant at nought between an outbound move and the
         * inbound that followed it the same hour over-reports, and over-reporting tells a reader
         * to look where they need not rather than not to look where they must.
         */
        $noughtDays = [];
        $lowest = [];
        $cursor = $from;
        $index = 0;
        $count = count($rows);

        while ($cursor->lessThanOrEqualTo($now)) {
            $dayEnd = $cursor->endOfDay();
            $bucket = Grain::bucketStart($grain, $cursor)->toDateTimeString();
            $atNought = $balance->isLessThanOrEqualTo(BigDecimal::zero());
            $low = $balance;

            while ($index < $count && $rows[$index]['at']->lessThanOrEqualTo($dayEnd)) {
                $balance = $balance->plus($rows[$index]['delta']);

                if ($balance->isLessThanOrEqualTo(BigDecimal::zero())) {
                    $atNought = true;
                }

                if ($balance->isLessThan($low)) {
                    $low = $balance;
                }

                if ($balance->isNegative()) {
                    $wentNegative = true;
                }

                $index++;
            }

            if ($cursor->lessThanOrEqualTo($reportTo)) {
                if ($atNought) {
                    $noughtDays[$bucket] = ($noughtDays[$bucket] ?? 0) + 1;
                }

                $lowest[$bucket] = isset($lowest[$bucket]) && $lowest[$bucket]->isLessThan($low)
                    ? $lowest[$bucket]
                    : $low;
                $days[$bucket] = ($days[$bucket] ?? 0) + 1;
            }

            $cursor = $cursor->addDay()->startOfDay();
        }

        $buckets = [];

        foreach ($days ?? [] as $bucket => $inBucket) {
            $buckets[] = [
                'bucket' => $bucket,
                'days' => $noughtDays[$bucket] ?? 0,
                'days_in_bucket' => $inBucket,
                'lowest' => $lowest[$bucket]->toScale(6, RoundingMode::HalfUp),
            ];
        }

        return StockoutScan::of($buckets, $opening, $balance, $unit, $wentNegative);
    }
}
