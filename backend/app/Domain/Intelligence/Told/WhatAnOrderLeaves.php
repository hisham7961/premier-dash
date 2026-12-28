<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

/**
 * What the orders of some days came to and what each of them cost, as rows: one for each kind of money of an order, in
 * the currency it was told in.
 *
 * `sale` is what the customer owes without tax and without what was given back of this order, whenever that was. The
 * others are costs. A cost that belongs to such an order and that nobody told is a row without an amount, so that it is
 * counted as not known and never taken for nought. A cost the order cannot have has no row.
 *
 * What a payment cost is heard from whoever took it, a parcel from its carrier, and either from the shop only where
 * nobody else tells it: one fee told by both is one fee. Goods leave the cost together with their money and never before
 * it: a piece that came back and is not refunded yet, or was exchanged, still costs what it cost. What never reached the
 * customer is taken as back in stock as far as it was given back, and told as assumed. What is tied to an order that is
 * the same sale is told of it too.
 */
final class WhatAnOrderLeaves
{
    /** Without tax, after what was given back. */
    public const string SALE = 'sale';

    /** Without tax. It is out of the sale already. */
    public const string GIVEN_BACK = 'given_back';

    public const string GOODS = 'goods';

    public const string PAYMENT_FEE = 'payment_fee';

    public const string MARKETPLACE_FEE = 'marketplace_fee';

    public const string DELIVERY = 'delivery';

    /** What came back and what that journey cost. */
    public const string WAY_BACK = 'way_back';

    public const array COSTS = [self::GOODS, self::MARKETPLACE_FEE, self::PAYMENT_FEE, self::DELIVERY, self::WAY_BACK];

    /** @param  string  $companies  their numbers, or 0 */
    public static function from(string $companies, string $from, string $to): string
    {
        return WorkedOut::rows("what orders of {$companies} left from {$from} to {$to}", static fn (): string => self::statement($companies, $from, $to));
    }

    /** @param  string  $only  SQL: a narrower choice of the orders `o` */
    public static function statement(string $companies, string $from, string $to, string $only = 'true'): string
    {
        [$article, $book] = self::article();

        return strtr(self::sql(), ['{companies}' => $companies, '{from}' => "date '{$from}'", '{to}' => "date '{$to}'", '{only}' => $only, '{article}' => $article, '{book}' => $book]);
    }

    /** Columns: legal_entity_id, connect_source_id, parent_id, kind, currency, amount, assumed, untaxed, costed. */
    private static function sql(): string
    {
        $rank = static fn (string $first): string => "case s.kind when '{$first}' then 0 when 'warehouse' then 1 when 'store' then 2 when 'marketplace' then 2 else 3 end";
        $kinds = "('commission','fee','storage','advertising')";
        $ways = "('fulfilment','shipping')";
        // What was given back had the tax of its order in it.
        $net = 'case when w.total = 0 then 1 else (w.total - w.tax) / w.total end';
        [$back, $own] = [self::cameBack('taken_out'), self::ownCost()];

        return <<<SQL
            with o as materialized (
                select o.id, o.legal_entity_id, o.connect_source_id, 'source:' || o.connect_source_id as origin, o.key, o.number, o.currency, o.total, coalesce(o.tax, 0) as tax, o.tax is null as untaxed, o.state, o.pay_way, o.channel, s.kind = 'marketplace' as is_market
                from fabric_orders o join connect_sources s on s.id = o.connect_source_id
                where o.legal_entity_id in ({companies}) and o.on_day between {from} and {to} and o.gone_at is null and o.is_test is not true and o.state not in ('cancelled', 'failed') and {only}
            ), several as materialized (
                select fabric_entity_id from fabric_entity_links where legal_entity_id in ({companies}) and kind = 'order' and state = 'linked' and valid_to is null and connect_source_id is not null group by 1 having count(*) > 1
            ), named as materialized (
                select id, legal_entity_id, origin, key, number from o
                union
                select o.id, o.legal_entity_id, other.origin, other.key, twin.number
                from several t join fabric_entity_links its on its.fabric_entity_id = t.fabric_entity_id and its.kind = 'order' and its.state = 'linked' and its.valid_to is null
                join o on o.legal_entity_id = its.legal_entity_id and o.origin = its.origin and o.key = its.key
                join fabric_entity_links other on other.fabric_entity_id = t.fabric_entity_id and other.kind = 'order' and other.state = 'linked' and other.valid_to is null and other.origin <> its.origin
                left join fabric_orders twin on twin.connect_source_id = other.connect_source_id and twin.key = other.key
            ), tied as materialized (
                select n.id, n.key, n.number, t.legal_entity_id, t.to_kind, t.to_source_id, t.to_origin, t.to_key
                from named n join fabric_ties t on t.legal_entity_id = n.legal_entity_id and t.from_kind = 'order' and t.from_origin = n.origin and t.from_key = n.key
                where t.state = 'tied' and t.valid_to is null and t.to_kind in ('charge', 'parcel', 'payout', 'invoice')
            ), charged as (
                select distinct id, to_source_id, to_key from tied where to_kind = 'charge'
                union
                select i.id, t.to_source_id, t.to_key from tied i join fabric_ties t on t.legal_entity_id = i.legal_entity_id and t.from_kind = 'invoice' and t.from_origin = i.to_origin and t.from_key = i.to_key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null where i.to_kind = 'invoice'
            ), paid as (
                select id, min(currency) as currency, count(distinct currency) as currencies, sum(fee) as fee, count(*) filter (where fee is null) as untold, sum(refunded) as refunded
                from (
                    select p.id, c.currency, c.refunded, rank() over (partition by p.id order by {$rank('payment_account')}) as place, coalesce(c.fee, (
                        select sum(coalesce(i.fee, case when i.kind in ('fee', 'commission') then -i.amount end)) from fabric_payout_items i where i.legal_entity_id = c.legal_entity_id and i.for_key = c.key and i.connect_source_id = c.connect_source_id and i.for_kind is distinct from 'order'
                    )) as fee
                    from charged p join fabric_charges c on c.connect_source_id = p.to_source_id and c.key = p.to_key join connect_sources s on s.id = c.connect_source_id
                    where c.gone_at is null and c.is_test is not true and c.state in ('captured', 'partly_captured')
                ) heard where place = 1 group by id
            ), in_payout as materialized (
                select t.id, p.id as payout, p.currency, any_name.name from (select distinct id, to_source_id, to_key, key, number from tied where to_kind = 'payout') t
                join fabric_payouts p on p.connect_source_id = t.to_source_id and p.key = t.to_key and p.gone_at is null and p.state not in ('failed', 'cancelled')
                cross join lateral (select t.key as name union select t.number where t.number is not null) as any_name
            ), items as materialized (
                select i.id, i.parent_id as payout, about.name, i.currency, i.kind, i.amount, i.fee
                from (select distinct payout from in_payout) these join fabric_payout_items i on i.parent_id = these.payout and i.for_kind is distinct from 'charge'
                cross join lateral (select i.for_key as name where i.for_kind = 'order' and i.for_key is not null union select i.order_number where i.order_number is not null) as about
            ), settled as (
                select id, min(currency) as currency, sum(case when kind in {$kinds} then -amount when kind = 'charge' then fee end) as fee, sum(-amount) filter (where kind in {$ways}) as delivery
                from (select distinct t.id, i.id as item, coalesce(i.currency, t.currency) as currency, i.kind, i.amount, i.fee from items i join in_payout t on t.payout = i.payout and t.name = i.name) as its group by id
            ), sent as (
                select id, min(currency) as currency, count(distinct currency) as currencies, sum(price) filter (where not is_back) as price, count(*) filter (where not is_back and price is null) as untold,
                    sum(price) filter (where is_back) as back, count(*) filter (where is_back and price is null) as untold_back, bool_or(came_back) as came_back, bool_or(turned_back) as turned_back, case when count(*) filter (where is_cash and cash_fee is null) = 0 then sum(cash_fee) filter (where is_cash) end as cash_fee
                from (select told.*, rank() over (partition by id order by is_silent, teller) as place from (
                    select t.id, p.currency, p.price, p.cod_amount is not null as is_cash, p.direction is not distinct from 'back' as is_back, p.cod_amount is not null and p.cod_collected_at is null and p.state in ('returning', 'returned', 'lost') as came_back, p.direction is distinct from 'back' and p.state in ('returning', 'returned') as turned_back,
                        {$rank('carrier')} as teller,
                        not bool_or(p.price is not null) over (partition by t.id, {$rank('carrier')}) as is_silent,
                        (select case when count(*) > 0 then coalesce(sum(coalesce(i.fee, case when i.kind = 'fee' then -i.amount end)), 0) end from fabric_payout_items i where p.cod_amount is not null and i.legal_entity_id = p.legal_entity_id and i.for_key = p.key and i.for_kind = 'parcel') as cash_fee
                    from (select distinct id, to_source_id, to_key from tied where to_kind = 'parcel') t
                    join fabric_parcels p on p.connect_source_id = t.to_source_id and p.key = t.to_key join connect_sources s on s.id = p.connect_source_id
                    where p.gone_at is null and p.state <> 'cancelled'
                ) told) heard where place = 1 group by id
            ), returned as (
                select o.id, sum(r.amount) filter (where coalesce(r.currency, o.currency) = o.currency) as amount, count(*) filter (where r.amount is null or r.currency <> o.currency) as untold
                from o join fabric_returns r on r.legal_entity_id = o.legal_entity_id and r.connect_source_id = o.connect_source_id and r.order_key = o.key where r.gone_at is null and r.stage = 'refunded' group by o.id
            ), taken_out as materialized (
                select o.id as parent_id, r.untold > 0 as untold_return, least(o.total, greatest(coalesce(r.amount, 0), case when p.currency = o.currency and p.currencies = 1 then coalesce(p.refunded, 0) else 0 end,
                    case when d.came_back and o.pay_way = 'cod' or o.state = 'returned' and coalesce(r.amount, 0) = 0 and coalesce(p.refunded, 0) = 0 then o.total else 0 end)) as given
                from o left join returned r on r.id = o.id left join paid p on p.id = o.id left join sent d on d.id = o.id
            ), {$back}, undelivered as materialized (
                select o.id, case when min(g.given) > 0 then coalesce(least(1, min(g.given) / nullif(least(sum(f.total), min(o.total)), 0)), 1) else 0 end as part
                from o join taken_out g on g.parent_id = o.id join fabric_order_lines f on f.parent_id = o.id left join sent d on d.id = o.id
                where d.turned_back or o.state = 'returned' and not exists (select 1 from fabric_returns r where r.legal_entity_id = o.legal_entity_id and r.connect_source_id = o.connect_source_id and r.order_key = o.key and r.gone_at is null) group by o.id
            ), lines as (
                select h.id, case when {$own} is not null or b.cost is null then h.currency else b.currency end as currency, coalesce({$own}, b.cost) * greatest(f.quantity - greatest(coalesce(back.in_stock, 0), f.quantity * coalesce(un.part, 0)), 0) as amount, {$own} is null or un.part > 0 as assumed
                from o as h join fabric_order_lines f on f.parent_id = h.id left join back on back.id = f.id left join undelivered un on un.id = h.id {article}
                left join lateral (select nullif(p.standard_price, 0) as cost, p.currency_code as currency from products p where {$own} is null and p.id = {book} and p.currency_code is not null) as b on true
            ), goods as materialized (
                select id, currency, sum(amount) as amount, bool_or(assumed) as assumed, sum(count(*) filter (where amount is null)) over (partition by id) as untold from lines group by id, currency
            ), known as materialized (
                select o.id, coalesce(max(g.untold) = 0, false) as costed from o left join goods g on g.id = o.id group by o.id
            ), whole as materialized (
                select o.*, k.costed, g.untold_return, g.given, p.fee, p.untold as untold_fee, p.currency as fee_currency, p.currencies as fee_currencies, d.price, d.untold as untold_price, d.back, d.untold_back, d.cash_fee, d.came_back, d.currency as sent_currency, d.currencies as sent_currencies, d.id is not null as is_sent,
                    s.fee as kept_fee, s.delivery as kept_delivery, s.currency as kept_currency
                from o join known k on k.id = o.id join taken_out g on g.parent_id = o.id left join paid p on p.id = o.id left join sent d on d.id = o.id left join settled s on s.id = o.id
            )
            select w.legal_entity_id, w.connect_source_id, w.id as parent_id, 'sale' as kind, w.currency, (w.total - w.given) * {$net} as amount, coalesce(w.untold_return, false) as assumed, w.untaxed, w.costed from whole w
            union all
            select w.legal_entity_id, w.connect_source_id, w.id, 'given_back', w.currency, w.given * {$net}, coalesce(w.untold_return, false), w.untaxed, w.costed from whole w where w.given > 0
            union all
            select w.legal_entity_id, w.connect_source_id, w.id, 'goods', w.currency, null, false, w.untaxed, false from whole w where not w.costed
            union all
            select w.legal_entity_id, w.connect_source_id, w.id, 'payment_fee', case when w.pay_way = 'cod' then coalesce(w.sent_currency, w.currency) else coalesce(w.fee_currency, w.kept_currency, w.currency) end, case
                when w.pay_way = 'cod' and w.fee is null then case when w.came_back then coalesce(w.cash_fee, 0) else w.cash_fee end
                when w.untold_fee = 0 and w.fee_currencies = 1 then w.fee else w.kept_fee end, false, w.untaxed, w.costed
            from whole w where not w.is_market and (w.pay_way is distinct from 'bank' or w.fee is not null)
            union all
            select w.legal_entity_id, w.connect_source_id, w.id, 'marketplace_fee', coalesce(w.kept_currency, w.currency), w.kept_fee, false, w.untaxed, w.costed from whole w where w.is_market
            union all
            select w.legal_entity_id, w.connect_source_id, w.id, 'delivery', case when w.kept_delivery is not null and w.price is null then w.kept_currency else coalesce(w.sent_currency, w.currency) end, case
                when w.price is not null and w.untold_price = 0 and w.sent_currencies = 1 then w.price + case when w.kept_currency = w.sent_currency then coalesce(w.kept_delivery, 0) else 0 end
                when w.price is null then w.kept_delivery end, false, w.untaxed, w.costed
            from whole w where w.is_sent or w.channel is distinct from 'shop'
            union all
            select w.legal_entity_id, w.connect_source_id, w.id, 'way_back', coalesce(w.sent_currency, w.currency), case when w.untold_back = 0 then w.back end, false, w.untaxed, w.costed from whole w where w.back is not null or w.untold_back > 0
            union all
            select o.legal_entity_id, o.connect_source_id, o.id, 'goods', g.currency, g.amount, g.assumed, o.untaxed, true from goods g join o on o.id = g.id join known k on k.id = g.id where k.costed
            SQL;
    }

    /** What the store says a piece of a line `f` costs. Nought is what many shops send for a cost nobody entered: only a gift may cost nothing. */
    public static function ownCost(): string
    {
        return 'case when f.is_gift then f.cost else nullif(f.cost, 0) end';
    }

    /**
     * What came back of each line, as tables `came`, `awaited`, `released` and `back`. Of `back`: `pieces` that came back, whatever
     * became of their money; `out`, those whose money is out of the sale; and `in_stock`, those of them that can be sold again.
     *
     * A return its store refunded is out with its money. For one that waits, and for pieces only the line says came back, it is
     * read from what was given back of the order beyond that, for as many of them as it covers. An exchange gives nothing back.
     *
     * @param  string  $given  a table of `parent_id` and `given`: what was given back of each order, with its tax
     */
    public static function cameBack(string $given): string
    {
        return <<<SQL
            came as materialized (
                select f.id, r.id as of_return, g.parent_id, r.kind = 'exchange' as is_exchange, r.kind = 'return' and r.stage = 'refunded' and r.amount is not null and coalesce(r.currency, o.currency) = o.currency as is_paid, r.amount, rl.quantity as pieces, coalesce(rl.condition = 'sellable' or r.is_restocked and rl.condition is distinct from 'damaged', false) as is_fit
                from {$given} g join fabric_orders o on o.id = g.parent_id join fabric_returns r on r.legal_entity_id = o.legal_entity_id and r.connect_source_id = o.connect_source_id and r.order_key = o.key join fabric_return_lines rl on rl.parent_id = r.id
                join fabric_order_lines f on f.parent_id = o.id and (rl.line_key = f.key or rl.line_key is null and rl.sku = f.sku)
                where r.gone_at is null and r.kind in ('return', 'exchange') and r.stage in ('received', 'refunded')
            ), awaited as materialized (
                select f.id, f.parent_id, f.quantity, coalesce(c.pieces, 0) as pieces, coalesce(c.paid, 0) as paid, coalesce(c.fit_paid, 0) as fit_paid, coalesce(c.fit_unpaid, 0) as fit_unpaid,
                    greatest(coalesce(f.returned_quantity, 0) - coalesce(c.swapped, 0), coalesce(c.pieces, 0) - coalesce(c.swapped, 0)) - coalesce(c.paid, 0) as waiting, f.total
                from {$given} g join fabric_order_lines f on f.parent_id = g.parent_id left join (
                    select id, sum(pieces) as pieces, sum(pieces) filter (where is_exchange) as swapped, sum(pieces) filter (where is_paid) as paid, sum(pieces) filter (where is_paid and is_fit) as fit_paid, sum(pieces) filter (where is_fit and not is_paid and not is_exchange) as fit_unpaid from came group by id
                ) as c on c.id = f.id where c.id is not null or f.returned_quantity > 0
            ), released as materialized (
                select g.parent_id, case when min(g.given) <= coalesce(min(n.amount), 0) then 0 else coalesce(least(1, (min(g.given) - coalesce(min(n.amount), 0)) / nullif(sum(a.waiting * a.total / nullif(a.quantity, 0)) * least(1, min(o.total) / nullif(min(all_of.total), 0)), 0)), 1) end as part
                from awaited a join {$given} g on g.parent_id = a.parent_id join fabric_orders o on o.id = g.parent_id cross join lateral (select sum(total) as total from fabric_order_lines where parent_id = o.id) as all_of
                left join (select parent_id, sum(amount) as amount from (select distinct parent_id, of_return, amount from came where is_paid) as its group by parent_id) as n on n.parent_id = g.parent_id
                where a.waiting > 0 group by g.parent_id
            ), back as materialized (
                select a.id, a.pieces, least(a.quantity, a.paid + greatest(a.waiting, 0) * coalesce(r.part, 0)) as out, least(a.quantity, a.fit_paid + a.fit_unpaid * coalesce(r.part, 0)) as in_stock from awaited a left join released r on r.parent_id = a.parent_id
            )
            SQL;
    }

    /** @return array{string, string} how a line `f` of an order `h` is led to its article in the books, and what its number is then */
    public static function article(): array
    {
        $how = app()->bound(JoinsToThings::class) ? app(JoinsToThings::class)->how('product', ToldSources::STORE_LINES) : null;

        return $how === null ? ['', 'null::bigint'] : [implode(' ', array_column($how['joins'], 'sql')), $how['key']];
    }
}
