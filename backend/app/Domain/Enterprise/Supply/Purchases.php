<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\ProductUnit;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Fabric\Identity\Keys;
use App\Domain\Support\ReadOnce;
use App\Models\PurchaseOrder;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Orders to suppliers out of the books and out of the sources, in one shape. One that several tell of is one: the same
 * number at the same supplier. The books count before a source, and of two sources the one that knows it to be further.
 * The same number at another supplier is another order.
 */
final class Purchases
{
    public const MOST = 4000;

    /**
     * Ordered in these days, and those still open that are older.
     *
     * @param  non-empty-list<int>  $companies
     * @return list<Purchase> the last first
     */
    public static function of(array $companies, string $from, string $to, bool $withBooks): array
    {
        sort($companies);

        return ReadOnce::of('purchases of '.implode(',', $companies)."{$from} {$to}".($withBooks ? ' with books' : ''), static function () use ($companies, $from, $to, $withBooks): array {
            $books = $withBooks ? array_merge(...array_map(static fn (int $one): array => self::inTheBooks($one, $from, $to), $companies)) : [];
            $all = self::once([...$books, ...self::told($companies, $from, $to)]);
            usort($all, static fn (Purchase $one, Purchase $other): int => [$other->orderedOn, $other->number] <=> [$one->orderedOn, $one->number]);

            return $all;
        });
    }

    /**
     * @param  list<Purchase>  $all
     * @return list<Purchase>
     */
    private static function once(array $all): array
    {
        $far = ['received' => 2, 'cancelled' => 2, 'partly_received' => 1];
        usort($all, static fn (Purchase $one, Purchase $other): int => [str_starts_with($other->origin, 'odoo:'), $far[$other->state] ?? 0, $one->origin, $one->key] <=> [str_starts_with($one->origin, 'odoo:'), $far[$one->state] ?? 0, $other->origin, $other->key]);
        $kept = [];

        foreach ($all as $one) {
            $at = $one->company.'|'.mb_strtolower(trim($one->number));

            if (! array_any($kept[$at] ?? [], static fn (Purchase $was): bool => $was->origin !== $one->origin && self::isOneSupplier($was, $one))) {
                $kept[$at][] = $one;
            }
        }

        return array_merge(...array_values($kept));
    }

    /**
     * By the link, or by the name where nobody has linked the two yet: with the same number of an order beside it the same
     * name is the same supplier. Who names no supplier tells of the order that has the number.
     */
    private static function isOneSupplier(Purchase $one, Purchase $other): bool
    {
        [$a, $b] = [mb_strtolower(trim($one->supplierName)), mb_strtolower(trim($other->supplierName))];

        return $one->supplier === $other->supplier || $a === $b || $a === '-' || $b === '-';
    }

    /**
     * @param  non-empty-list<int>  $companies
     * @return list<Purchase>
     */
    private static function told(array $companies, string $from, string $to): array
    {
        $rows = DB::table('fabric_supplies as f')->whereIn('f.legal_entity_id', $companies)->whereNull('f.gone_at')
            ->where(static fn (object $any): object => $any->whereBetween('f.on_day', [$from, $to])->orWhere(static fn (object $open): object => $open->where('f.on_day', '<', $from)->whereIn('f.state', ['ordered', 'partly_received'])))
            ->leftJoin('fabric_entity_links as l', static fn (object $on): object => $on->on('l.legal_entity_id', '=', 'f.legal_entity_id')->where('l.kind', 'supplier')->on('l.connect_source_id', '=', 'f.connect_source_id')
                ->whereRaw('l.key = '.Keys::sql('supplier', 'supplies', 'f'))->where('l.state', 'linked')->whereNull('l.valid_to'))
            ->orderByDesc('f.on_day')->orderByDesc('f.id')->limit(self::MOST)
            ->selectRaw('f.id, f.legal_entity_id as company, f.connect_source_id as source, f.key, f.number, f.supplier_key, f.supplier_name, f.state, f.ordered_on::text as ordered_on, f.promised_on::text as promised_on, f.received_on::text as received_on,
                f.currency, f.terms_days, l.fabric_entity_id as thing, '.Keys::sql('supplier', 'supplies', 'f').' as called')->get();
        $lines = DB::table('fabric_supply_lines')->whereIn('legal_entity_id', $companies)->whereIn('parent_id', $rows->pluck('id'))->orderBy('id')->get(['parent_id', 'connect_source_id', 'legal_entity_id', 'sku', 'name', 'quantity', 'received', 'refused', 'unit_price', 'total'])->groupBy('parent_id');

        return $rows->map(static function (object $one) use ($lines): Purchase {
            $its = collect($lines[$one->id] ?? [])->map(static function (object $line): array {
                $article = Articles::bySku([(int) $line->legal_entity_id], (int) $line->connect_source_id, $line->sku, $line->name);
                $price = $line->unit_price ?? ($line->total === null || BigDecimal::of($line->quantity)->isZero() ? null : (string) BigDecimal::of($line->total)->dividedBy($line->quantity, 6, RoundingMode::HalfUp));

                return ['article' => $article['at'], 'name' => $article['name'], 'ordered' => (string) $line->quantity, 'received' => $line->received === null ? null : (string) $line->received, 'refused' => $line->refused === null ? null : (string) $line->refused, 'price' => $price === null ? null : (string) $price];
            })->values()->all();

            return new Purchase((int) $one->company, 'source:'.$one->source, (string) $one->key, (string) ($one->number ?? $one->key), $one->thing === null ? $one->source.':'.($one->called ?? '?') : 'thing:'.$one->thing, (string) ($one->supplier_name ?? $one->supplier_key ?? '-'),
                (string) $one->state, (string) $one->ordered_on, $one->promised_on, $one->received_on, $one->currency === null ? null : trim($one->currency), $one->terms_days === null ? null : (int) $one->terms_days, $its, null);
        })->all();
    }

    /** @return list<Purchase> */
    private static function inTheBooks(int $company, string $from, string $to): array
    {
        $books = Stock::booksOf($company);

        if ($books === []) {
            return [];
        }

        [$begins, $ends] = [BusinessTime::dayStart($from)->utc(), BusinessTime::dayStart($to)->addDay()->utc()];
        $came = DB::table('shipments')->whereIn('company_id', $books)->whereNull('removed_at')->where('picking_type_code', 'incoming')->where('state', 'done')->whereNotNull('date_done')->whereNotNull('purchase_order_odoo_id')
            ->groupBy('odoo_connection_id', 'purchase_order_odoo_id')->selectRaw('odoo_connection_id, purchase_order_odoo_id, max(date_done) as last');
        $rows = DB::table('purchase_orders as h')->leftJoinSub($came, 's', static fn (object $on): object => $on->on('s.odoo_connection_id', '=', 'h.odoo_connection_id')->on('s.purchase_order_odoo_id', '=', 'h.odoo_id'))
            ->whereIn('h.company_id', $books)->whereNull('h.removed_at')->whereIn('h.state', PurchaseOrder::ELIGIBLE_STATES)->where('h.date_order', '<', $ends)
            // Older ones only while something of them is still to come.
            ->where(static fn (object $any): object => $any->where('h.date_order', '>=', $begins)->orWhereIn('h.receipt_status', ['pending', 'partial']))
            ->orderByDesc('h.date_order')->orderByDesc('h.id')->limit(self::MOST)
            ->selectRaw('h.id, h.odoo_connection_id as account, h.odoo_id, h.name, h.partner_odoo_id, h.partner_name, '.BusinessTime::localDate('h.date_order').'::text as ordered_on, '.BusinessTime::localDate('h.date_planned').'::text as promised_on, '
                .BusinessTime::localDate('s.last').'::text as last, h.receipt_status, h.currency_code')->get();
        // A line in a unit nobody can convert, or of an article nobody knows, was bought all the same.
        $lines = DB::table('purchase_order_items as f')->leftJoin('units_of_measure as u', 'u.id', '=', 'f.uom_id')->whereIn('f.purchase_order_id', $rows->pluck('id'))->whereNull('f.removed_at')->whereNull('f.display_type')
            ->where(static fn (object $any): object => $any->where('f.product_qty', '<>', 0)->orWhere('f.price_subtotal', '<>', 0))
            ->selectRaw('f.purchase_order_id as parent, f.product_id, f.name, case when '.UnitBasis::usable('u').' and f.product_id is not null and f.product_qty > 0 then f.product_qty * '.UnitBasis::toReference('u').' end as ordered,
                case when '.UnitBasis::usable('u').' then f.qty_received * '.UnitBasis::toReference('u').' end as received, f.price_subtotal as total, coalesce(f.qty_received, 0) as came, f.product_qty as of_all')->orderBy('f.id')->get();
        $products = $lines->pluck('product_id')->filter()->unique()->map(intval(...))->values()->all();
        [$units, $names, $services] = [ProductUnit::of($products), DB::table('products')->whereIn('id', $products)->pluck('name', 'id'), DB::table('products')->whereIn('id', $products)->where('product_type', 'service')->pluck('id', 'id')];
        $things = static fn (string $kind): array => DB::table('fabric_entity_links')->where('legal_entity_id', $company)->where('kind', $kind)->whereNull('connect_source_id')->where('state', 'linked')->whereNull('valid_to')
            ->selectRaw("origin || ':' || key as at, fabric_entity_id as thing")->pluck('thing', 'at')->all();
        [$suppliers, $articles] = [$things('supplier'), DB::table('fabric_entity_links as l')->join('products as p', static fn (object $on): object => $on->whereRaw("l.origin = 'odoo:' || p.odoo_connection_id")->whereRaw('l.key = p.odoo_id::text'))->where('l.legal_entity_id', $company)
            ->where('l.kind', 'product')->whereNull('l.connect_source_id')->where('l.state', 'linked')->whereNull('l.valid_to')->whereIn('p.id', $products)->pluck('l.fabric_entity_id', 'p.id')->all()];
        $lines = $lines->groupBy('parent');
        $today = CarbonImmutable::parse(BusinessTime::today()->toDateString());

        return $rows->map(static function (object $one) use ($company, $lines, $units, $names, $services, $suppliers, $articles, $today): Purchase {
            [$its, $goods, $uncounted, $isHere] = [[], [], [], true];

            foreach ($lines[$one->id] ?? [] as $line) {
                $unit = $units[(int) $line->product_id] ?? null;
                $article = $line->product_id === null ? null : (isset($articles[$line->product_id]) ? 'thing:'.$articles[$line->product_id] : 'book:'.$line->product_id);

                if ($unit === null || $line->ordered === null) {
                    // In its own unit it can still be told how much of it came.
                    [$came, $ofAll] = [BigDecimal::of($line->came), BigDecimal::of($line->of_all)];
                    $isHere = $isHere && (isset($services[$line->product_id]) || $came->isGreaterThanOrEqualTo($ofAll));
                    $uncounted[] = ['article' => $article, 'name' => (string) ($names[$line->product_id] ?? $line->name), 'total' => $line->total === null ? null : (string) $line->total,
                        'came' => $line->total === null || ! $ofAll->isPositive() ? null : (string) $came->multipliedBy($line->total)->dividedBy($ofAll, 6, RoundingMode::HalfUp)];

                    continue;
                }

                [$ordered, $received] = [$unit->fromReference(BigDecimal::of($line->ordered)), $unit->fromReference(BigDecimal::of($line->received ?? '0'))];
                // Nobody receives a service into a store: it is bought, and says nothing of what came.
                $isGoods = ! isset($services[$line->product_id]);
                $its[] = $told = ['article' => $article, 'name' => (string) ($names[$line->product_id] ?? $line->name), 'ordered' => (string) $ordered, 'received' => $isGoods ? (string) $received : null, 'refused' => null,
                    'price' => $line->total === null || $ordered->isZero() ? null : (string) BigDecimal::of($line->total)->dividedBy($ordered, 6, RoundingMode::HalfUp)];
                $goods = $isGoods ? [...$goods, $told] : $goods;
            }

            // Where Odoo has closed the receipt nothing more of it comes, also if less came than was ordered.
            $isWhole = $one->receipt_status === 'full' || ([...$its, ...$uncounted] !== [] && $isHere && array_all($goods, static fn (array $line): bool => BigDecimal::of((string) $line['received'])->isGreaterThanOrEqualTo($line['ordered'])));
            $isPartly = array_any($goods, static fn (array $line): bool => BigDecimal::of((string) $line['received'])->isPositive()) || array_any($uncounted, static fn (array $line): bool => $line['came'] !== null && ! BigDecimal::of($line['came'])->isZero());
            $at = "odoo:{$one->account}:{$one->partner_odoo_id}";

            return new Purchase($company, 'odoo:'.$one->account, (string) $one->odoo_id, (string) $one->name, isset($suppliers[$at]) ? 'thing:'.$suppliers[$at] : $at, (string) ($one->partner_name ?? '-'), $isWhole ? 'received' : ($isPartly ? 'partly_received' : 'ordered'),
                (string) $one->ordered_on, $one->promised_on, $isWhole && $one->last !== null && CarbonImmutable::parse($one->last)->lessThanOrEqualTo($today) ? $one->last : null, $one->currency_code === null ? null : trim($one->currency_code), null, $its, '/purchase-orders/'.$one->id, $uncounted);
        })->all();
    }
}
