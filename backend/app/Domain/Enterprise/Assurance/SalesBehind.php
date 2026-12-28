<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use Illuminate\Support\Facades\DB;

/**
 * Of which sale money is. An order, the bill written for it, its payment and the payout that payment is in are one sale, and
 * so are two orders that were found to be one. A name is only compared with another and never read by a person.
 */
final class SalesBehind
{
    /** SQL: the sale of an order, by where it is told and its key. */
    public static function ofOrder(string $origin, string $key): string
    {
        return "coalesce((select 'sale:' || l.fabric_entity_id from fabric_entity_links l where l.legal_entity_id = {c} and l.kind = 'order' and l.origin = {$origin} and l.key = {$key} and l.state = 'linked' and l.valid_to is null order by l.id limit 1), 'order:' || {$origin} || ':' || {$key})";
    }

    /** SQL: the sale a bill was written for, or the bill itself where no order is known. */
    public static function ofBill(string $origin, string $key): string
    {
        return 'coalesce('.self::behind('to_order', 'order', 'invoice', $origin, $key, self::ofOrder('to_order.from_origin', 'to_order.from_key')).", 'bill:' || {$origin} || ':' || {$key})";
    }

    private static function ofParcel(string $origin, string $key): string
    {
        return 'coalesce('.self::behind('of_order', 'order', 'parcel', $origin, $key, self::ofOrder('of_order.from_origin', 'of_order.from_key')).", 'parcel:' || {$origin} || ':' || {$key})";
    }

    private static function ofCharge(string $origin, string $key): string
    {
        return 'coalesce('.self::behind('for_order', 'order', 'charge', $origin, $key, self::ofOrder('for_order.from_origin', 'for_order.from_key'))
            .', '.self::behind('for_bill', 'invoice', 'charge', $origin, $key, self::ofBill('for_bill.from_origin', 'for_bill.from_key')).", 'charge:' || {$origin} || ':' || {$key})";
    }

    /** SQL: the sale of what a record is tied from. Each tie has a name of its own, for one question stands inside another. */
    private static function behind(string $tie, string $from, string $to, string $origin, string $key, string $sale): string
    {
        return "(select min({$sale}) from fabric_ties {$tie} where {$tie}.legal_entity_id = {c} and {$tie}.from_kind = '{$from}' and {$tie}.to_kind = '{$to}' and {$tie}.to_origin = {$origin} and {$tie}.to_key = {$key} and {$tie}.state = 'tied' and {$tie}.valid_to is null)";
    }

    /**
     * SQL: `what`, `id` and `sale` of each case and leak that is money of a sale. What a fee or a reduction took too much is
     * no part of what the customer paid and has none.
     *
     * @param  string  $cases  what gives the numbers of the cases
     * @param  string  $leaks  what gives those of the leaks
     */
    public static function sql(int $company, string $cases, string $leaks): string
    {
        [$day, $source] = ["x.about_key like 'day:%'", "'source:' || x.connect_source_id"];
        $case = static fn (string $sale, string $where, string $from = ''): string => "select 'case' as what, x.id, {$sale} as sale from fabric_cases x {$from} where x.legal_entity_id = {c} and x.id in ({$cases}) and {$where}";
        $leak = static fn (string $sale, string $where, string $from = ''): string => "select 'leak', k.id, {$sale} from enterprise_leaks k {$from} where k.legal_entity_id = {c} and k.id in ({$leaks}) and {$where}";
        $bills = "join fabric_bills b on b.legal_entity_id = {c} and b.connect_source_id = k.connect_source_id and b.subscription_key = k.about_key and b.gone_at is null and b.state <> 'void' and ".self::isOfPeriod('b', 'k.period', "k.evidence -> 'terms' ->> 'until'");

        return str_replace('{c}', (string) $company, implode(' union ', [
            $case(self::ofOrder('x.about_origin', 'x.about_key'), "x.about_kind = 'order' and x.kind in ('order_invoice', 'invoice_payment') and not {$day}"),
            $case(self::ofOrder($source, 'o.key'), "x.about_kind = 'order' and x.kind in ('order_invoice', 'invoice_payment') and {$day}", 'join fabric_orders o on o.legal_entity_id = {c} and o.connect_source_id = x.connect_source_id and o.on_day = x.on_day and o.gone_at is null'),
            $case(self::ofBill('x.about_origin', 'x.about_key'), "x.about_kind = 'invoice' and x.kind = 'invoice_payment'"),
            $case(self::ofParcel('x.about_origin', 'x.about_key'), "x.kind = 'cod' and not {$day}"),
            $case(self::ofParcel($source, 'p.key'), "x.kind = 'cod' and {$day}", 'join fabric_parcels p on p.legal_entity_id = {c} and p.connect_source_id = x.connect_source_id and p.on_day = x.on_day and p.cod_amount > 0 and p.gone_at is null'),
            $case(self::ofCharge($source, 'c.key'), "x.kind = 'payment_payout' and x.about_kind = 'charge'", 'join fabric_charges c on c.legal_entity_id = {c} and c.connect_source_id = x.connect_source_id and c.on_day = x.on_day and c.gone_at is null'),
            $case("case y.from_kind when 'charge' then ".self::ofCharge('y.from_origin', 'y.from_key').' else '.self::ofParcel('y.from_origin', 'y.from_key').' end', "x.kind in ('payment_payout', 'payout_bank') and x.about_kind = 'payout'",
                "join fabric_ties y on y.legal_entity_id = {c} and y.from_kind in ('charge', 'parcel') and y.to_kind = 'payout' and y.to_origin = x.about_origin and y.to_key = x.about_key and y.state = 'tied' and y.valid_to is null"),
            $case("'payout:' || x.about_origin || ':' || x.about_key", "x.kind in ('payment_payout', 'payout_bank') and x.about_kind = 'payout'"),
            $leak(self::ofOrder('k.about_origin', 'k.about_key'), "k.kind in ('order_unpaid', 'service_uninvoiced')"),
            $leak(self::ofBill('k.about_origin', 'k.about_key'), "k.kind = 'bill_unpaid'"),
            $leak("'period:' || k.about_origin || ':' || k.about_key || ':' || k.period", "k.about_kind = 'subscription'"),
            $leak(self::ofBill('k.about_origin', 'b.key'), "k.about_kind = 'subscription'", $bills),
        ]));
    }

    /** SQL: whether a bill is over the period that begins on this day. One that names no days is taken by the day it was written. */
    public static function isOfPeriod(string $bill, string $day, string $until): string
    {
        $day = "nullif({$day}, '')::date";

        return "({$bill}.from_day between {$day} - 1 and {$day} + 1 or ({$bill}.from_day is null and {$bill}.on_day between {$day} - 3 and coalesce(({$until})::date, {$day} + 27)))";
    }

    /**
     * @param  list<int>  $cases
     * @return array<int, list<string>> the sales in each of them
     */
    public static function ofCases(int $company, array $cases): array
    {
        $found = [];

        foreach ($cases === [] ? [] : DB::select('select id, sale from ('.self::sql($company, implode(',', array_map(intval(...), $cases)), '0').') found order by id, sale') as $one) {
            $found[(int) $one->id][] = $one->sale;
        }

        return $found;
    }
}
