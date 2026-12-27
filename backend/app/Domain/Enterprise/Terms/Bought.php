<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Terms;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\ProductUnit;
use App\Domain\Analytics\Support\UnitBasis;
use App\Domain\Enterprise\Supply\Purchase;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\Stock;
use App\Domain\Intelligence\Agreements\Dealt;
use App\Domain\Support\ReadOnce;
use App\Models\EnterpriseTerm;
use App\Models\Invoice;
use App\Models\User;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * What was bought from one supplier, line by line, as an agreement counts it: when it was ordered, when it was here, or when
 * it was billed. What went back stands beside it, and a line that cannot count yet is there and says so.
 */
final class Bought
{
    /** An order that was here in these days may be this much older. */
    private const int OLDER = 365;

    /** Why the purchases of a term cannot be told to this reader or by anybody, as a code, or null. */
    public static function whyNot(EnterpriseTerm $term, ?User $reader): ?string
    {
        $hasBooks = Stock::booksOf((int) $term->legal_entity_id) !== [];
        $counts = $term->body['counts'] ?? 'ordered';

        return match (true) {
            self::supplierOf($term) === null => 'no_supplier',
            $counts === 'invoiced' && ! $hasBooks => 'no_bills',
            // Without the orders in the books the rest would look like all of it.
            $hasBooks && $reader?->hasPermission(P::PURCHASES_VIEW) === false => 'without_books',
            $reader?->hasPermission(P::PURCHASES_VIEW_SUPPLIER_PRICING) === false => 'without_prices',
            $counts === 'invoiced' && $reader?->hasPermission(P::FINANCE_VIEW_PAYABLES) === false => 'without_bills',
            default => null,
        };
    }

    /** @return list<Dealt> */
    public static function of(EnterpriseTerm $term, string $from, string $to): array
    {
        $company = (int) $term->legal_entity_id;
        $supplier = (string) self::supplierOf($term);
        $counts = $term->body['counts'] ?? 'ordered';

        return ReadOnce::of("bought by {$company} of {$supplier} {$counts} {$from} {$to}", static fn (): array => $counts === 'invoiced' ? self::billed($company, $supplier, $from, $to) : self::ordered($company, $supplier, $from, $to, $counts === 'received'));
    }

    /** The supplier as an order names it ({@see Purchase}), as it stands now: also where it was found to be one with another since. */
    public static function supplierOf(EnterpriseTerm $term): ?string
    {
        if ($term->supplier_key === null) {
            return $term->fabric_entity_id === null ? null : 'thing:'.($term->supplier?->joined_into_id ?? $term->fabric_entity_id);
        }

        return ReadOnce::of("supplier {$term->supplier_key} of {$term->legal_entity_id}", static function () use ($term): string {
            $thing = self::links((int) $term->legal_entity_id)->whereRaw("origin || ':' || key = ?", [$term->supplier_key])->value('fabric_entity_id');

            return $thing === null ? $term->supplier_key : 'thing:'.$thing;
        });
    }

    /** Which suppliers of the books are known to be which. */
    private static function links(int $company): Builder
    {
        return DB::table('fabric_entity_links')->where('legal_entity_id', $company)->where('kind', 'supplier')->whereNull('connect_source_id')->where('state', 'linked')->whereNull('valid_to')->where('origin', 'like', 'odoo:%');
    }

    /** @return list<Purchase> all orders to it in these days, however many the company placed */
    public static function orders(int $company, string $supplier, string $from, string $to): array
    {
        return array_values(array_filter(self::whole($company, $from, $to), static fn (Purchase $one): bool => $one->supplier === $supplier && $one->orderedOn >= $from && $one->orderedOn <= $to));
    }

    /**
     * The list of purchases ends early where there are many. Then half of the days is asked at a time.
     *
     * @return list<Purchase>
     */
    private static function whole(int $company, string $from, string $to): array
    {
        $all = Purchases::of([$company], $from, $to, true);

        if (count($all) < Purchases::MOST || $from === $to) {
            return $all;
        }

        $first = CarbonImmutable::parse($from);
        $half = $first->addDays(intdiv((int) $first->diffInDays(CarbonImmutable::parse($to)), 2))->toDateString();
        $all = [];

        // An older order that is still open is told in both halves.
        foreach ([...self::whole($company, $from, $half), ...self::whole($company, CarbonImmutable::parse($half)->addDay()->toDateString(), $to)] as $one) {
            $all[$one->origin.'|'.$one->key] = $one;
        }

        return array_values($all);
    }

    /** @return list<Dealt> */
    private static function ordered(int $company, string $supplier, string $from, string $to, bool $received): array
    {
        $lines = [];

        foreach (self::orders($company, $supplier, $received ? CarbonImmutable::parse($from)->subDays(self::OLDER)->toDateString() : $from, $to) as $order) {
            $on = $received ? $order->receivedOn ?? $order->orderedOn : $order->orderedOn;

            if ($on < $from && $order->orderedOn < $from) {
                continue;
            }

            $state = match (true) {
                $order->state === 'cancelled' => Dealt::CANCELLED,
                $received ? $order->receivedOn === null : ! in_array($order->state, ['ordered', 'partly_received', 'received'], true) => Dealt::WAITS,
                default => Dealt::STANDS,
            };

            foreach ($order->lines as $line) {
                $told = static function (?string $pieces, bool $isBack) use ($order, $line, $on, $state): Dealt {
                    $net = $line['price'] === null || $pieces === null ? null : (string) BigDecimal::of($line['price'])->multipliedBy($pieces);

                    return new Dealt($order->origin.':'.$order->key, $order->number, $on, str_starts_with($line['article'], 'thing:') ? $line['article'] : null, $line['name'], $pieces, $net, null, $order->currency, $isBack, $state, link: $order->link);
                };
                $lines[] = $told($received ? $line['received'] ?? $line['ordered'] : $line['ordered'], false);

                // What was refused at the door was ordered and is not kept. Where only what came is counted it is not in it.
                if (! $received && $line['refused'] !== null && BigDecimal::of($line['refused'])->isPositive()) {
                    $lines[] = $told($line['refused'], true);
                }
            }
        }

        return $lines;
    }

    /** @return list<object{id: int, number: ?string, on_day: string, due: ?string, move_type: string, total: string, currency: ?string, account: int, odoo_id: int}> what the supplier billed and what he took back, posted */
    public static function bills(int $company, string $supplier, string $from, string $to, string $type = 'in_invoice'): array
    {
        return self::heads($company, $supplier, $from, $to)?->where('h.state', 'posted')->where('h.move_type', $type)->orderByRaw('coalesce(h.invoice_date, h.date) desc')->orderByDesc('h.id')
            ->selectRaw('h.id, coalesce(h.name, h.ref) as number, coalesce(h.invoice_date, h.date)::text as on_day, h.invoice_date_due::text as due, abs(h.amount_total)::text as total, trim(h.currency_code) as currency, h.odoo_connection_id as account, h.odoo_id')->get()->all() ?? [];
    }

    /** The bills of the partners in the books that are this supplier; null where none of them is. */
    private static function heads(int $company, string $supplier, string $from, string $to): ?Builder
    {
        $partners = str_starts_with($supplier, 'thing:') ? self::links($company)->where('fabric_entity_id', (int) substr($supplier, 6))->get(['origin', 'key'])
            : collect([(object) ['origin' => Str::beforeLast($supplier, ':'), 'key' => Str::afterLast($supplier, ':')]]);

        return $partners->isEmpty() ? null : DB::table('invoices as h')->whereIn('h.company_id', Stock::booksOf($company))->whereNull('h.removed_at')->whereIn('h.move_type', Invoice::SUPPLIER_TYPES)->whereBetween(DB::raw('coalesce(h.invoice_date, h.date)'), [$from, $to])
            ->where(static function (Builder $any) use ($partners): void {
                foreach ($partners as $one) {
                    $any->orWhere(static fn (Builder $its): Builder => $its->where('h.odoo_connection_id', (int) substr($one->origin, 5))->where(static fn (Builder $which): Builder => $which->where('h.partner_odoo_id', (int) $one->key)->orWhere('h.commercial_partner_odoo_id', (int) $one->key)));
                }
            });
    }

    /** @return list<Dealt> */
    private static function billed(int $company, string $supplier, string $from, string $to): array
    {
        $heads = self::heads($company, $supplier, $from, $to);

        if ($heads === null) {
            return [];
        }

        $rows = $heads->join('invoice_items as f', 'f.invoice_id', '=', 'h.id')->leftJoin('units_of_measure as u', 'u.id', '=', 'f.uom_id')->whereNull('f.removed_at')
            ->where(static fn (object $any): object => $any->whereNull('f.display_type')->orWhere('f.display_type', 'product'))
            ->leftJoin('enterprise_term_credits as c', static fn (object $on): object => $on->where('c.legal_entity_id', $company)->whereNull('c.taken_back_at')->whereRaw("c.origin = 'odoo:' || h.odoo_connection_id")->whereRaw('c.origin_key = h.odoo_id::text'))
            ->orderBy('f.id')->selectRaw('h.id, h.odoo_connection_id as account, h.odoo_id, h.name as number, h.state, h.move_type, h.ref, coalesce(h.invoice_date, h.date)::text as on_day, h.currency_code, f.product_id, f.name, f.price_subtotal, f.price_total,
                c.enterprise_term_id as credit_of, case when '.UnitBasis::usable('u').' then f.quantity * '.UnitBasis::toReference('u').' end as pieces')->get();
        $products = $rows->pluck('product_id')->filter()->unique()->map(intval(...))->values()->all();
        $units = ProductUnit::of($products);
        $things = DB::table('fabric_entity_links as l')->join('products as p', static fn (object $on): object => $on->whereRaw("l.origin = 'odoo:' || p.odoo_connection_id")->whereRaw('l.key = p.odoo_id::text'))->where('l.legal_entity_id', $company)
            ->where('l.kind', 'product')->whereNull('l.connect_source_id')->where('l.state', 'linked')->whereNull('l.valid_to')->whereIn('p.id', $products)->pluck('l.fabric_entity_id', 'p.id')->all();
        $plain = static fn (mixed $much): ?string => $much === null ? null : (string) BigDecimal::of($much)->abs();

        return $rows->map(static function (object $one) use ($units, $things, $plain): Dealt {
            $unit = $one->product_id === null ? null : $units[(int) $one->product_id] ?? null;

            return new Dealt('odoo:'.$one->account.':'.$one->odoo_id, (string) ($one->number ?? $one->ref ?? $one->odoo_id), $one->on_day, isset($things[$one->product_id]) ? 'thing:'.$things[$one->product_id] : null, (string) $one->name,
                $unit === null || $one->pieces === null ? null : (string) $unit->fromReference(BigDecimal::of($one->pieces)->abs()), $plain($one->price_subtotal), $plain($one->price_total), $one->currency_code === null ? null : trim($one->currency_code),
                $one->move_type === 'in_refund', match ($one->state) {
                    'posted' => Dealt::STANDS, 'cancel' => Dealt::CANCELLED, default => Dealt::WAITS
                }, link: '/invoices/'.$one->id, creditOf: $one->credit_of === null ? null : (int) $one->credit_of);
        })->all();
    }
}
