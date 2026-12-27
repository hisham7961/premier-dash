<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Cases;

use App\Domain\Access\Permissions as P;
use App\Domain\Intelligence\Process\Template;
use App\Domain\Intelligence\Told\CountsASaleOnce;
use App\Domain\Intelligence\Told\Heard;
use App\Domain\Intelligence\Told\Lives;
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

    protected function its(int $company, string $from, string $until): string
    {
        $voices = app(SaysWhoSpeaks::class)->of([$company], 'order_amount', 'orders');
        $heard = new Heard($voices, Lives::of(array_values(array_unique(array_map(static fn (Voice $one): int => $one->source, $voices)))));
        $once = implode('', array_map(static fn (string $way): string => " and not exists (select 1 {$way})", app(CountsASaleOnce::class)->before('f', 'twin', $heard)));

        return "select f.id from fabric_orders f where f.legal_entity_id = {$company} and f.on_day >= {$from} and f.on_day < {$until} and f.state <> 'failed' and ".$heard->isAnOrder('f').$once;
    }

    protected function lines(int $company, string $from, string $until): string
    {
        $follows = static fn (string $to, string $table): string => self::tied($company, ['order', "'source:' || o.connect_source_id", 'o.key'], $to, $table);
        $settled = self::tied($company, ['charge', 't.to_origin', 't.to_key'], 'payout', 'fabric_payouts');
        $steps = self::values([
            'ordered' => ['o.placed_at'], 'confirmed' => ['o.confirmed_at'],
            // Cash at the door is paid when the carrier says that it was handed over.
            'paid' => ['coalesce(paid.at, sent.cash_at)', null, 'paid.fee', 'paid.currency'], 'invoiced' => [null, 'billed.day'],
            'shipped' => ['coalesce(o.shipped_at, sent.picked_at)', null, 'sent.price', 'sent.currency'], 'delivered' => ['coalesce(o.delivered_at, sent.delivered_at)'],
            'settled' => [null, 'paid.settled_on'], 'cancelled' => ['o.cancelled_at'], 'returned' => ['back.at'],
        ]);

        return 'select o.connect_source_id || \':\' || o.key as c, step.*, '.self::traits(['source' => 'o.connect_source_id', 'channel' => 'o.channel', 'country' => 'o.country', 'pays' => 'o.pay_way', 'carrier' => 'sent.carrier'])." as traits
            from ({$this->its($company, $from, $until)}) its join fabric_orders o on o.id = its.id
            left join lateral (
                select min(coalesce(x.captured_at, x.made_at)) as at, case when count(distinct x.currency) = 1 then sum(x.fee) end as fee, min(x.currency) as currency, max((select max(paid_out.arrived_on) from (select x.arrived_on {$settled}) paid_out)) as settled_on
                {$follows('charge', 'fabric_charges')} and x.state in ('captured', 'partly_captured') and x.is_test is not true
            ) paid on true
            left join lateral (
                select min(x.picked_at) as picked_at, max(x.delivered_at) as delivered_at, min(x.cod_collected_at) as cash_at, case when count(distinct x.currency) = 1 then sum(x.price) end as price, min(x.currency) as currency, min(x.carrier) as carrier
                {$follows('parcel', 'fabric_parcels')} and x.direction = 'out' and x.state <> 'cancelled'
            ) sent on true
            left join lateral (
                select min(i.invoice_date) as day from fabric_ties t join invoices i on t.to_origin = 'odoo:' || i.odoo_connection_id and i.odoo_id = t.to_key::bigint and i.company_id in (".self::books($company).") and i.state = 'posted' and i.removed_at is null
                where t.legal_entity_id = {$company} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'invoice' and t.to_origin like 'odoo:%' and t.state = 'tied' and t.valid_to is null
            ) billed on true
            left join lateral (
                select min(coalesce(r.closed_at, r.made_at)) as at from fabric_returns r where r.legal_entity_id = o.legal_entity_id and r.connect_source_id = o.connect_source_id and r.order_key = o.key and r.gone_at is null and r.kind in ('return', 'exchange') and r.stage in ('received', 'refunded')
            ) back on true
            cross join lateral {$steps}";
    }
}
