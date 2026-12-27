<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;
use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\Heard;
use App\Domain\Intelligence\Told\Lives;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Intelligence\Told\SaysWhoSpeaks;
use App\Domain\Intelligence\Told\Voice;

/**
 * From an order in a shop to its money at the bank. An order that stands in two shops is one case, the one the figures
 * count. What was paid, sent and paid out is what is tied to it, and an amount that only looks alike is no step.
 */
final class OrderToCash extends FromRecords
{
    public function key(): string
    {
        return 'order_to_cash';
    }

    public function template(): Template
    {
        return new Template($this->key(), ['ordered', 'confirmed', 'paid', 'invoiced', 'shipped', 'delivered', 'settled', 'cancelled', 'returned'], ['ordered'], [['delivered', 'paid']], ['cancelled'],
            loose: ['confirmed', 'paid', 'invoiced', 'settled'], optional: ['confirmed', 'invoiced', 'settled', 'returned'], fails: ['returned']);
    }

    public function needs(): array
    {
        return [P::ENTERPRISE_VIEW_COMMERCE];
    }

    public function datasets(): array
    {
        return ['orders', 'charges', 'parcels', 'payouts', 'returns'];
    }

    protected function began(): string
    {
        return 'f.on_day';
    }

    protected function olderOnes(int $company, string $from): array
    {
        $since = static fn (string $to, string $table, string $when): string => "('source:' || f.connect_source_id, f.key) in (select t.from_origin, t.from_key ".self::tied($company, ['order', 't.from_origin', 't.from_key'], $to, $table)." and ({$when}))";
        $came = 'exists (select 1 '.self::tied($company, ['order', "'source:' || f.connect_source_id", 'f.key'], 'parcel', 'fabric_parcels')." and x.direction = 'out' and x.delivered_at is not null)";

        return [
            'moved' => "f.shipped_at >= {$from} or f.delivered_at >= {$from} or f.cancelled_at >= {$from} or ".$since('charge', 'fabric_charges', "coalesce(x.captured_at, x.made_at) >= {$from}")
                .' or '.$since('parcel', 'fabric_parcels', "x.delivered_at >= {$from} or x.cod_collected_at >= {$from}"),
            // By the word of the shop where it says so, and else until a parcel arrived.
            'open' => "f.cancelled_at is null and f.state not in ('cancelled', 'returned') and (f.payment_state in ('unpaid', 'authorised', 'partly_paid') or f.delivered_at is null and f.state not in ('delivered', 'completed') and not {$came})",
        ];
    }

    protected function tells(int $company): array
    {
        app(SaysHowFarItIsRead::class)->ahead([$company], ['charges', 'parcels', 'payouts', 'returns']);
        $order = static fn (string $that): string => self::isAny($company, 'fabric_orders', $that);
        $parcel = static fn (string $that): string => self::isAny($company, 'fabric_parcels', "direction = 'out' and ({$that})");
        $came = $order('delivered_at is not null').' or '.$parcel('delivered_at is not null');

        return [
            'ordered' => true,
            'confirmed' => $order('confirmed_at is not null').' or not '.$order("shipped_at is not null or delivered_at is not null or state in ('shipped', 'delivered', 'completed')"),
            'paid' => self::sourcesOf($company, 'charges') !== [] ?: $parcel('cod_collected_at is not null').' or not '.$order("payment_state in ('paid', 'refunded', 'partly_refunded')"),
            'invoiced' => self::books($company) !== '0',
            'shipped' => $order('shipped_at is not null').' or '.$parcel('picked_at is not null')." or not ({$came} or ".$order("state in ('shipped', 'delivered', 'completed')").')',
            'delivered' => "{$came} or not (".$order("state in ('delivered', 'completed', 'returned')").' or '.$parcel("state = 'delivered'").')',
            'settled' => self::sourcesOf($company, 'payouts') !== [],
        ];
    }

    protected function its(int $company): string
    {
        $voices = app(SaysWhoSpeaks::class)->of([$company], 'order_amount', 'orders');
        $heard = new Heard($voices, Lives::of(array_values(array_unique(array_map(static fn (Voice $one): int => $one->source, $voices)))));
        $once = implode('', array_map(static fn (string $way): string => " and not exists (select 1 {$way})", app(CountsASaleOnce::class)->before('f', 'twin', $heard)));

        return "select f.id from fabric_orders f where f.legal_entity_id = {$company} and f.state <> 'failed' and ".$heard->isAnOrder('f').$once;
    }

    protected function lines(int $company, string $its): string
    {
        $follows = static fn (string $to, string $table): string => self::tied($company, ['order', "'source:' || o.connect_source_id", 'o.key'], $to, $table);
        $settled = self::tied($company, ['charge', 'its.to_origin', 'its.to_key'], 'payout', 'fabric_payouts');
        $money = "{$follows('charge', 'fabric_charges')} and x.state in ('captured', 'partly_captured') and x.is_test is not true";
        $goods = "{$follows('parcel', 'fabric_parcels')} and x.direction = 'out' and x.state <> 'cancelled'".OneParcel::once($company, 'x');
        $steps = self::values([
            'ordered' => ['o.placed_at'], 'confirmed' => ['o.confirmed_at'], 'paid' => ['got.at', null, 'paid.fee', 'paid.currency'], 'invoiced' => [null, 'billed.day'],
            'shipped' => ['coalesce(o.shipped_at, sent.picked_at)', null, 'sent.price', 'sent.currency'],
            // While one of its parcels is on the way, an order is not delivered, whatever else arrived.
            'delivered' => ['case when sent.is_under_way is not true then coalesce(o.delivered_at, sent.delivered_at) end'],
            'settled' => [null, 'paid.settled_on'], 'cancelled' => ['o.cancelled_at'], 'returned' => ['back.at'],
        ]);
        $tellReturns = implode(',', self::sourcesOf($company, 'returns') ?: [0]);

        return 'select o.connect_source_id || \':\' || o.key as c, step.*, '.self::traits(['source' => 'o.connect_source_id', 'channel' => 'o.channel', 'country' => 'o.country', 'pays' => 'o.pay_way', 'carrier' => 'sent.carrier'])." as traits, o.connect_source_id in ({$tellReturns}) as shows_again
            from ({$its}) its join fabric_orders o on o.id = its.id
            left join lateral (
                select case when count(distinct its.currency) = 1 then sum(its.fee) end as fee, min(its.currency) as currency, case when bool_and(paid_out.on_day is not null) then max(paid_out.on_day) end as settled_on
                from (select t.to_origin, t.to_key, x.fee, x.currency {$money}) its left join lateral (select max(x.arrived_on) as on_day {$settled}) paid_out on true
            ) paid on true
            left join lateral (
                select min(x.picked_at) as picked_at, case when bool_and(x.delivered_at is not null) then max(x.delivered_at) end as delivered_at, bool_or(x.delivered_at is null and x.state not in ('delivered', 'unknown')) as is_under_way,
                    case when count(distinct x.currency) = 1 then sum(x.price) end as price, min(x.currency) as currency, min(x.carrier) as carrier
                {$goods}
            ) sent on true
            left join lateral (
                -- The moment by which all of it had come in, cash at the door with the rest. Where it cannot be added up, the last of it once the shop says that nothing is owed.
                select coalesce(min(part.at) filter (where part.so_far >= o.total), case when o.payment_state in ('paid', 'refunded', 'partly_refunded') then max(part.at) end) as at
                from (
                    select came.at, case when bool_and(came.amount is not null and came.currency = o.currency) over () then sum(came.amount) over (order by came.at rows between unbounded preceding and current row) end as so_far
                    from (
                        select coalesce(x.captured_at, x.made_at) as at, coalesce(nullif(x.captured, 0), case when x.state = 'captured' then x.amount end) as amount, trim(x.currency) as currency {$money}
                        union all select x.cod_collected_at, x.cod_amount, trim(x.cod_currency) {$goods} and x.cod_collected_at is not null
                    ) came
                ) part
            ) got on true
            left join lateral (
                select min(i.invoice_date) as day from fabric_ties t join invoices i on t.to_origin = 'odoo:' || i.odoo_connection_id and i.odoo_id = t.to_key::bigint and i.company_id in (".self::books($company).") and i.state = 'posted' and i.removed_at is null
                where t.legal_entity_id = {$company} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'invoice' and t.to_origin like 'odoo:%' and t.state = 'tied' and t.valid_to is null
            ) billed on true
            left join lateral (
                select min(coalesce(r.closed_at, r.made_at)) as at from fabric_returns r where r.legal_entity_id = o.legal_entity_id and r.connect_source_id = o.connect_source_id and r.order_key = o.key and r.gone_at is null and r.kind in ('return', 'exchange') and r.stage in ('received', 'refunded')
            ) back on true
            cross join lateral {$steps}
            -- A step of failure without a moment would be told as one that happened.
            where step.a <> 'returned' or step.at is not null";
    }
}
