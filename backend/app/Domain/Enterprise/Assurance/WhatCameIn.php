<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Fabric\Reconcile\FirstHand;
use App\Domain\Money\GivenBack;
use Illuminate\Support\Facades\DB;

/**
 * What was really paid of what was suspected, less what was given back since, and of which sale it is.
 *
 * Billed is not paid, a credit is not paid, and what was taken in before anybody could say it was missing did not come back.
 * A payment two sources tell of is heard from the one that is believed.
 */
final readonly class WhatCameIn
{
    /** `amount` came in since it was suspected, `ever` is all that is there beyond what was there then, `is_over` that nobody expects it any more. */
    public const string TABLE = 'leaks_came';

    public function __construct(private WhatWasPromisedUs $promised) {}

    /** Inside a transaction, for every leak that was ever suspected. */
    public function find(int $company, string $zone): void
    {
        DB::statement('drop table if exists pg_temp.leaks_came, pg_temp.leaks_elsewhere');
        DB::statement('create temporary table leaks_elsewhere (id bigint primary key, amount numeric(20, 6) not null) on commit drop');

        foreach ($this->toldElsewhere($company) as $id => $amount) {
            DB::insert('insert into leaks_elsewhere values (?, ?)', [$id, $amount]);
        }

        $question = strtr(self::CAME, ['{sale}' => SalesBehind::ofOrder('k.about_origin', 'k.about_key'), '{bill}' => SalesBehind::ofBill("'source:' || b.connect_source_id", 'b.key'), '{period}' => SalesBehind::isOfPeriod('b', 'k.period', "k.evidence -> 'terms' ->> 'until'"), '{ranks}' => FirstHand::rows($company, 'charges'), '{zone}' => DB::escape($zone), '{given_back}' => GivenBack::of('c')]);
        DB::statement(str_replace('{c}', (string) $company, $question));
    }

    /** @return array<int, string> what the invoices of the books say was paid, and what was credited by an agreement */
    private function toldElsewhere(int $company): array
    {
        [$told, $last] = [[], null];

        foreach (DB::select(<<<'SQL'
            select k.id, i.id as invoice, i.amount_total, i.amount_residual, r.amount_total as credited, r.amount_residual as not_given_back
            from enterprise_leaks k join sales_orders s on 'odoo:' || s.odoo_connection_id = k.about_origin and s.odoo_id::text = k.about_key
            join invoices i on i.odoo_connection_id = s.odoo_connection_id and i.invoice_origin = s.name and i.currency_code = k.currency and i.state = 'posted' and i.removed_at is null and i.move_type = 'out_invoice'
            left join invoices r on r.odoo_connection_id = i.odoo_connection_id and r.reversed_entry_odoo_id = i.odoo_id and r.move_type = 'out_refund' and r.state = 'posted' and r.removed_at is null
            where k.legal_entity_id = ? and k.kind = 'service_uninvoiced' and k.connect_source_id is null and k.suspected is not null order by k.id, i.id, r.id
            SQL, [$company]) as $row) {
            // What a credit note took off an invoice, or gave back of it, is not paid.
            $paid = $row->invoice === $last ? '0' : bcsub((string) $row->amount_total, (string) $row->amount_residual, 6);
            $last = $row->invoice;
            $told[(int) $row->id] = bcadd($told[(int) $row->id] ?? '0', bcsub($paid, bcsub($row->credited ?? '0', $row->not_given_back ?? '0', 6), 6), 6);
        }

        foreach ($this->promised->credits($company) as $one) {
            $id = DB::table('enterprise_leaks')->where(['legal_entity_id' => $company, 'kind' => 'credit_missing', 'about_key' => $one['key'], 'currency' => $one['currency']])->whereNotNull('suspected')->value('id');
            $id === null || $told[(int) $id] = $one['credited'];
        }

        return $told;
    }

    private const string CAME = <<<'SQL'
        create temporary table leaks_came on commit drop as
        with k as materialized (select * from enterprise_leaks where legal_entity_id = {c} and suspected is not null),
        same as materialized (
            select k.id, k.connect_source_id as source_id, k.about_origin as origin, k.about_key as key from k where k.about_kind = 'order'
            union
            select k.id, m.connect_source_id, m.origin, m.key from k join fabric_entity_links l on l.legal_entity_id = {c} and l.kind = 'order' and l.origin = k.about_origin and l.key = k.about_key and l.state = 'linked' and l.valid_to is null
                join fabric_entity_links m on m.legal_entity_id = {c} and m.fabric_entity_id = l.fabric_entity_id and m.kind = 'order' and m.state = 'linked' and m.valid_to is null where k.about_kind = 'order'
        ), told as (
            select k.id, c.connect_source_id as source_id, c.key, coalesce(c.captured, case when c.state = 'captured' then c.amount end, 0) as captured, coalesce(c.refunded, 0) as refunded, coalesce(c.captured_at, c.made_at) > k.suspected_at as is_after, rank() over (partition by k.id order by coalesce(h.place, 2147483647)) as heard
            from (select distinct s.id, t.to_source_id, t.to_key from same s join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = s.origin and t.from_key = s.key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null) its
            join k on k.id = its.id join fabric_charges c on c.legal_entity_id = {c} and c.connect_source_id = its.to_source_id and c.key = its.to_key and c.gone_at is null and c.currency = k.currency and c.state in ('captured', 'partly_captured')
            left join lateral (select min(ranks.place) as place from {ranks} where ranks.source_id = c.connect_source_id and c.on_day between ranks.since and ranks.until) h on true
        ), charged as (select * from told where heard = 1),
        by_ties as (
            select f.id, max(f.amount) as amount from (select its.id, r.connect_source_id, sum(r.amount) as amount from (select distinct s.id, t.to_source_id, t.to_key from same s join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = s.origin and t.from_key = s.key and t.to_kind = 'refund' and t.state = 'tied' and t.valid_to is null) its
                join k on k.id = its.id join fabric_refunds r on r.legal_entity_id = {c} and r.connect_source_id = its.to_source_id and r.key = its.to_key and r.gone_at is null and r.state = 'done' and r.currency = k.currency group by its.id, r.connect_source_id) f group by f.id
        ), back as (
            -- The payment and the refund tell of the same money: the larger of the two was given back.
            select c.id, greatest(sum(c.refunded), sum(r.amount), max(t.amount)) + sum(d.amount) as amount from charged c left join by_ties t on t.id = c.id
            cross join lateral (select coalesce(sum(r.amount), 0) as amount from fabric_refunds r where r.legal_entity_id = {c} and r.connect_source_id = c.source_id and r.charge_key = c.key and r.state = 'done' and r.gone_at is null) r
            cross join lateral (select coalesce(sum(d.amount - coalesce(d.recovered, 0)), 0) as amount from fabric_disputes d where d.legal_entity_id = {c} and d.connect_source_id = c.source_id and d.charge_key = c.key and d.state = 'lost' and d.gone_at is null) d group by c.id
        ), by_charges as (
            select c.id, greatest(0, coalesce(sum(c.captured) filter (where c.is_after), 0) - max(b.amount)) as amount, greatest(0, sum(c.captured) - max(b.amount)) as ever from charged c join back b on b.id = c.id group by c.id
        ), by_word as (
            -- No payment is known, and the shop itself says by now that it was paid.
            select s.id, max(o.total - case when o.payment_state = 'partly_refunded' then coalesce(r.amount, 0) else 0 end) as amount from same s join k on k.id = s.id join fabric_orders o on o.legal_entity_id = {c} and o.connect_source_id = s.source_id and o.key = s.key and o.gone_at is null and o.currency = k.currency and o.payment_state in ('paid', 'partly_refunded')
            left join lateral (select sum(r.amount) as amount from fabric_refunds r where r.legal_entity_id = {c} and r.connect_source_id = o.connect_source_id and r.order_key = o.key and r.state = 'done' and r.gone_at is null) r on true where k.kind = 'order_unpaid' group by s.id
        ), bills as (
            select k.id as leak, b.id as bill from k join fabric_bills b on b.legal_entity_id = {c} and b.connect_source_id = k.connect_source_id and b.key = k.about_key and b.currency = k.currency where k.kind = 'bill_unpaid'
            union all
            select k.id, b.id from k join fabric_bills b on b.legal_entity_id = {c} and b.connect_source_id = k.connect_source_id and b.subscription_key = k.about_key and b.currency = k.currency and {period} where k.about_kind = 'subscription'
        ), billed as (
            -- Many a provider names only the day a bill was paid on, so days are compared. Without one it is known that it was not paid yet when it was suspected.
            -- What was credited is not paid, whatever the provider calls the bill, and what was credited or refunded after it was paid was given back.
            select k.id, {bill} as sale, b.key, b.paid_at, b.paid_at is null or (b.paid_at at time zone {zone})::date >= (k.suspected_at at time zone {zone})::date as is_after,
                greatest(0, least(coalesce(b.paid, case when b.state = 'paid' then b.total - coalesce(b.credit, 0) end, 0), coalesce(b.total - coalesce(b.credit, 0), b.paid, 0)) - coalesce(r.amount, 0)) as amount
            from bills its join k on k.id = its.leak join fabric_bills b on b.id = its.bill and b.gone_at is null and b.state not in ('void', 'draft')
            -- A refund a credit was written for is that credit.
            left join lateral (select greatest(0, max(of_one.amount) - coalesce(b.credit, 0)) as amount from (select sum({given_back} + coalesce((select sum(d.amount - coalesce(d.recovered, 0)) from fabric_disputes d where d.legal_entity_id = {c} and d.connect_source_id = c.connect_source_id and d.charge_key = c.key and d.state = 'lost' and d.gone_at is null), 0)) as amount from fabric_ties t join fabric_charges c on c.legal_entity_id = {c} and c.connect_source_id = t.to_source_id and c.key = t.to_key and c.gone_at is null and c.currency = b.currency
                where t.legal_entity_id = {c} and t.from_kind = 'invoice' and t.from_origin = 'source:' || b.connect_source_id and t.from_key = b.key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null group by c.connect_source_id) of_one) r on true
        ), by_bills as (
            select k.id, least(k.suspected, greatest(0, least(coalesce(sum(b.amount) filter (where b.is_after), 0), sum(b.amount) - coalesce(k.was_there, 0)))) as amount, sum(b.amount) - coalesce(k.was_there, 0) as ever from billed b join k on k.id = b.id group by k.id, k.suspected, k.was_there
        ), one_by_one as (
            -- The last payment first: of an earlier one it was not missing.
            select b.id, b.sale, least(b.amount, greatest(0, a.amount - coalesce(sum(b.amount) over (partition by b.id order by b.paid_at desc nulls first, b.key desc rows between unbounded preceding and 1 preceding), 0))) as amount
            from billed b join by_bills a on a.id = b.id where b.is_after
        ), of_bills as (
            select id, jsonb_object_agg(sale, amount::text) as by from (select id, sale, sum(amount) as amount from one_by_one group by id, sale) summed where amount > 0 group by id
        ), found as (
            select k.id, k.state, k.recovered, k.suspected, case when k.about_kind = 'order' and k.connect_source_id is not null then coalesce(c.amount, w.amount, 0) when k.kind in ('bill_unpaid', 'subscription_unbilled', 'billed_too_little') then coalesce(b.amount, 0) when k.kind in ('service_uninvoiced', 'credit_missing') then e.amount - coalesce(k.was_there, 0) else 0 end as amount,
                case when k.about_kind = 'order' and k.connect_source_id is not null then coalesce(c.ever, w.amount, 0) when k.kind in ('bill_unpaid', 'subscription_unbilled', 'billed_too_little') then coalesce(b.ever, 0) else e.amount - coalesce(k.was_there, 0) end as ever,
                case when k.about_kind = 'order' then {sale} else 'only:' || k.id end as sale, o.by,
                case when k.kind = 'bill_unpaid' then not exists (select 1 from fabric_bills b where b.legal_entity_id = {c} and b.connect_source_id = k.connect_source_id and b.key = k.about_key and b.gone_at is null and b.state <> 'void')
                    when k.about_kind = 'order' and k.connect_source_id is not null then not exists (select 1 from fabric_orders o where o.legal_entity_id = {c} and o.connect_source_id = k.connect_source_id and o.key = k.about_key and o.gone_at is null and o.state not in ('cancelled', 'failed')) else false end as is_over
            from k left join by_charges c on c.id = k.id left join by_word w on w.id = k.id left join by_bills b on b.id = k.id left join of_bills o on o.id = k.id left join leaks_elsewhere e on e.id = k.id where k.kind not in ('reduction_over', 'commission_over')
        )
        select f.id, a.amount, coalesce(f.ever, 0) as ever, f.is_over, case when a.amount = 0 then '{}'::jsonb when f.by is not null and f.amount = a.amount then f.by else jsonb_build_object(coalesce((select min(its) from jsonb_object_keys(f.by) its), f.sale), a.amount::text) end as by from found f
        -- Of what two people let go nothing comes back any more, and what came before can still be given back. Where nobody tells of it by now, it stays as it was.
        cross join lateral (select least(f.suspected, greatest(0, coalesce(f.amount, f.recovered, 0)), case when f.state = 'accepted' then coalesce(f.recovered, 0) end) as amount) a
        SQL;
}
