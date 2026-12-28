<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\GivenBack;

/**
 * What the orders of some days came to and what each of them cost, as rows: one for each kind of money of an order, in
 * the currency it was told in.
 *
 * `sale` is what the customer owes without tax and without what was given back of this order, whenever that was. The
 * others are costs. A cost that belongs to such an order and that nobody told is a row without an amount, so that it is
 * counted as not known and never taken for nought. A cost the order cannot have has no row.
 *
 * What a payment cost is heard from whoever took it, a parcel from its carrier, and either from the shop only where
 * nobody else tells it: one fee told by both is one fee. A payment that several orders were paid with is shared among them
 * by what each has of it, the last fils to the last of them, and so are its fee, what was given back of it and what was
 * lost to a dispute; where nobody knows how much of it is whose, neither is any of these. Goods leave the cost together with their money and never before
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

    /** What the bank of a customer took back for good, less what came again, and what the dispute itself cost. One that is not over has no amount. */
    public const string DISPUTE = 'dispute';

    public const array COSTS = [self::GOODS, self::MARKETPLACE_FEE, self::PAYMENT_FEE, self::DELIVERY, self::WAY_BACK, self::DISPUTE];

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
        [$givenBack, $places] = [GivenBack::of('c'), CurrencyPrecision::inSql('c.currency')];
        // Its part of an amount of the payment `h`. All parts of one payment come to the whole of it.
        $part = static fn (string $whole): string => "(case when h.upper = 1 then {$whole} else round(({$whole}) * h.upper, h.places) end - round(({$whole}) * h.lower, h.places))";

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
                select n.id, n.key, n.number, t.legal_entity_id, t.to_kind, t.to_source_id, t.to_origin, t.to_key, t.amount
                from named n join fabric_ties t on t.legal_entity_id = n.legal_entity_id and t.from_kind = 'order' and t.from_origin = n.origin and t.from_key = n.key
                where t.state = 'tied' and t.valid_to is null and t.to_kind in ('charge', 'parcel', 'payout', 'invoice', 'refund')
            ), charged as materialized (
                select distinct id, legal_entity_id, to_source_id, to_key from tied where to_kind = 'charge'
                union
                select i.id, i.legal_entity_id, t.to_source_id, t.to_key from tied i join fabric_ties t on t.legal_entity_id = i.legal_entity_id and t.from_kind = 'invoice' and t.from_origin = i.to_origin and t.from_key = i.to_key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null where i.to_kind = 'invoice'
            ), payers as materialized (
                -- Every order a payment was made for, also one of other days. What the invoice says of it is nearer than the number that stands beside the payment.
                select p.to_source_id, p.to_key, t.legal_entity_id, t.from_origin, t.from_key, t.amount, t.currency, 1 as way
                from (select distinct legal_entity_id, to_source_id, to_key from charged) p join fabric_ties t on t.legal_entity_id = p.legal_entity_id and t.to_kind = 'charge' and t.to_origin = 'source:' || p.to_source_id and t.to_key = p.to_key and t.from_kind = 'order' and t.state = 'tied' and t.valid_to is null
                union all
                select p.to_source_id, p.to_key, t.legal_entity_id, t.from_origin, t.from_key, t.amount, t.currency, 0
                from (select distinct legal_entity_id, to_source_id, to_key from charged) p join fabric_ties i on i.legal_entity_id = p.legal_entity_id and i.to_kind = 'charge' and i.to_origin = 'source:' || p.to_source_id and i.to_key = p.to_key and i.from_kind = 'invoice' and i.state = 'tied' and i.valid_to is null
                join fabric_ties t on t.legal_entity_id = i.legal_entity_id and t.to_kind = 'invoice' and t.to_origin = i.from_origin and t.to_key = i.from_key and t.from_kind = 'order' and t.state = 'tied' and t.valid_to is null
            ), of_sales as (
                -- Two orders that are one sale have one part of it.
                select y.*, coalesce('sale ' || l.fabric_entity_id, y.from_origin || ' ' || y.from_key) as sale
                from (select to_source_id, to_key from payers group by to_source_id, to_key having count(distinct (from_origin, from_key)) > 1) several join payers y using (to_source_id, to_key)
                left join fabric_entity_links l on l.legal_entity_id = y.legal_entity_id and l.kind = 'order' and l.origin = y.from_origin and l.key = y.from_key and l.state = 'linked' and l.valid_to is null
            ), by_sale as (
                select to_source_id, to_key, sale, max(amount) as amount, min(currency) as currency, count(distinct currency) as currencies from (
                    select to_source_id, to_key, sale, from_origin, from_key, case when count(*) = count(amount) then sum(amount) end as amount, min(currency) as currency
                    from (select s.*, min(way) over (partition by to_source_id, to_key, sale) as nearest from of_sales s) near where way = nearest group by to_source_id, to_key, sale, from_origin, from_key
                ) one group by to_source_id, to_key, sale
            ), parted as materialized (
                select s.to_source_id, s.to_key, s.sale, case when is_known then (up_to - amount) / whole end as lower, case when is_known then case when up_to = whole then 1 else up_to / whole end end as upper
                from (select b.*, sum(amount) over its as whole, sum(amount) over (partition by to_source_id, to_key order by sale rows unbounded preceding) as up_to,
                    count(*) over its = count(amount) over its and min(amount) over its > 0 and max(currencies) over its = 1 and min(currency) over its = max(currency) over its as is_known, count(*) over its as sales from by_sale b window its as (partition by to_source_id, to_key)) s
                where sales > 1
            ), parts as materialized (
                select distinct n.id, p.to_source_id, p.to_key, p.lower, p.upper from parted p join of_sales s using (to_source_id, to_key, sale) join named n on n.legal_entity_id = s.legal_entity_id and n.origin = s.from_origin and n.key = s.from_key
            ), heard as materialized (
                select * from (
                    select p.id, c.legal_entity_id, c.connect_source_id, c.key, c.currency, c.on_day, coalesce(c.captured, case when c.state = 'captured' then c.amount end) as captured, c.refunded is null as is_told_apart, {$givenBack} as given, {$places} as places, case when x.id is null then 0 else x.lower end as lower, case when x.id is null then 1 else x.upper end as upper,
                        rank() over (partition by p.id order by {$rank('payment_account')}) as place, coalesce(c.fee, (
                            select sum(coalesce(i.fee, case when i.kind in ('fee', 'commission') then -i.amount end)) from fabric_payout_items i where i.legal_entity_id = c.legal_entity_id and i.for_key = c.key and i.connect_source_id = c.connect_source_id and i.for_kind is distinct from 'order'
                        )) as fee
                    from charged p join fabric_charges c on c.connect_source_id = p.to_source_id and c.key = p.to_key join connect_sources s on s.id = c.connect_source_id
                    left join parts x on x.id = p.id and x.to_source_id = p.to_source_id and x.to_key = p.to_key
                    where c.gone_at is null and c.is_test is not true and c.state in ('captured', 'partly_captured')
                ) told where place = 1
            ), refunds as materialized (
                -- Those that name an order are its own, however the payment was shared.
                select t.id, r.connect_source_id, r.charge_key, r.currency, least(t.amount, r.amount) as amount, rank() over (partition by t.id order by {$rank('payment_account')}) as place
                from (select id, to_source_id, to_key, max(abs(amount)) as amount from tied where to_kind = 'refund' group by id, to_source_id, to_key) t
                join fabric_refunds r on r.connect_source_id = t.to_source_id and r.key = t.to_key join connect_sources s on s.id = r.connect_source_id where r.gone_at is null and r.state = 'done'
            ), nameless as (
                select r.connect_source_id, r.currency, max(r.on_day) as until from fabric_refunds r where r.legal_entity_id in ({companies}) and r.gone_at is null and r.state = 'done' and r.charge_key is null
                    and not exists (select 1 from fabric_ties t where t.legal_entity_id = r.legal_entity_id and t.to_kind = 'refund' and t.to_origin = 'source:' || r.connect_source_id and t.to_key = r.key and t.state = 'tied' and t.valid_to is null) group by 1, 2
            ), lost as materialized (
                -- What was given back already cannot be taken back again.
                select h.id, d.currency, d.state in ('open', 'in_review', 'unknown') as is_open, sum({$part("case when d.state = 'lost' then least(greatest(d.amount - coalesce(d.recovered, 0), 0), case when d.currency = h.currency then greatest(h.captured - h.given, 0) end) else 0 end")}) as amount, sum({$part('coalesce(d.fee, 0)')}) as fee
                from heard h join fabric_disputes d on d.legal_entity_id = h.legal_entity_id and d.connect_source_id = h.connect_source_id and d.charge_key = h.key where d.gone_at is null and (d.state in ('open', 'in_review', 'unknown', 'lost') or d.fee > 0) group by 1, 2, 3
            ), paid as (
                select h.id, min(h.currency) as currency, count(distinct h.currency) as currencies, sum(h.fee) as fee, count(*) filter (where h.fee is null) as untold, sum(h.given) as refunded, bool_or(h.is_untold) as is_back_untold
                from (
                    select h.id, h.currency, {$part('h.fee')} as fee, coalesce(f.own, 0) + case when h.given > coalesce(f.named, 0) then {$part('h.given - coalesce(f.named, 0)')} else 0 end as given,
                        h.is_told_apart and n.until >= h.on_day or h.upper is null and h.given > coalesce(f.named, 0) as is_untold
                    from heard h left join nameless n on n.connect_source_id = h.connect_source_id and n.currency = h.currency
                    left join lateral (
                        select sum(r.amount) as named, case when count(*) > 0 then (select sum(m.amount) from refunds m where m.id = h.id and m.connect_source_id = h.connect_source_id and m.charge_key = h.key and m.currency = h.currency) end as own
                        from fabric_refunds r where (h.lower <> 0 or h.upper <> 1 or h.upper is null) and r.legal_entity_id = h.legal_entity_id and r.connect_source_id = h.connect_source_id and r.charge_key = h.key and r.currency = h.currency and r.gone_at is null and r.state = 'done'
                            and exists (select 1 from fabric_ties t where t.legal_entity_id = r.legal_entity_id and t.from_kind = 'order' and t.to_kind = 'refund' and t.to_origin = 'source:' || r.connect_source_id and t.to_key = r.key and t.state = 'tied' and t.valid_to is null)
                    ) f on true
                ) h group by h.id
            ), beside as (
                -- A refund that names the order alone: of a payment that does not say what was given back of it, or told of the same money once more.
                select r.id, sum(r.amount) filter (where r.charge_key is null and h.is_told_apart) as more, sum(r.amount) filter (where r.place = 1 and not (r.charge_key is null and h.is_told_apart is true)) as again, bool_or(r.amount is null) as untold
                from refunds r join o on o.id = r.id and o.currency = r.currency left join (select id, connect_source_id, bool_or(is_told_apart) as is_told_apart from heard group by 1, 2) h on h.id = r.id and h.connect_source_id = r.connect_source_id
                left join heard its on its.id = r.id and its.connect_source_id = r.connect_source_id and its.key = r.charge_key where its.id is null group by r.id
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
                -- What a dispute took is told as such, and nobody gave it back beside.
                select o.id as parent_id, r.untold > 0 or p.is_back_untold or b.untold as untold_return, least(o.total, greatest(m.of_payments, greatest(coalesce(r.amount, 0), coalesce(b.again, 0),
                    case when d.came_back and o.pay_way = 'cod' or o.state = 'returned' and coalesce(r.amount, 0) = 0 and coalesce(p.refunded, 0) = 0 and m.of_payments = 0 and coalesce(b.again, 0) = 0 then o.total else 0 end) - coalesce(l.amount, 0))) as given
                from o left join returned r on r.id = o.id left join paid p on p.id = o.id left join beside b on b.id = o.id left join sent d on d.id = o.id left join lost l on l.id = o.id and l.currency = o.currency and not l.is_open
                cross join lateral (select case when p.currency = o.currency and p.currencies = 1 then coalesce(p.refunded, 0) else 0 end + coalesce(b.more, 0) as of_payments) m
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
            select w.legal_entity_id, w.connect_source_id, w.id, 'dispute', l.currency, case when not l.is_open then l.amount + l.fee end, false, w.untaxed, w.costed from whole w join lost l on l.id = w.id where l.is_open or (l.amount + l.fee = 0) is not true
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
