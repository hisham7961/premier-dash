<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Span;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\GivenBack;
use Illuminate\Support\Facades\DB;

/**
 * Lays the two sides of everything that is tied next to each other, and counts what still waits for its other side, for
 * the facts of some days, whatever hangs on them and every case that is not closed. Into {@see self::TABLE}: what was
 * expected, what was seen and what of the way between them is known. Whether that is late, wrong or not to be told is
 * judged in {@see Judgement}.
 */
final class WhatDiffers
{
    public const TABLE = 'cases_found';

    /** The two sides were laid next to each other. */
    public const COMPARED = 'compared';

    /** The other side is not there, or not all of it. */
    public const WAITING = 'waiting';

    /** One side does not tell enough to be compared. */
    public const BLIND = 'blind';

    /** So many times it has to have been seen before anybody says how long a payer usually takes, within these days. */
    private const SEEN_OFTEN = 5;

    private const LOOKS_BACK = 180;

    /** @var array<string, string> */
    private array $with = [];

    public function find(int $company, Span $days, string $today, bool $hasBooks): void
    {
        $this->with = ['{c}' => (string) $company, '{a}' => "'".$days->from->toDateString()."'::date", '{b}' => "'".$days->to->toDateString()."'::date", '{today}' => "'{$today}'::date", '{back}' => (string) self::LOOKS_BACK, '{often}' => (string) self::SEEN_OFTEN, '{near}' => RateOfTheDay::NEAR];
        $this->tables();
        $this->about();
        $this->heardOnce($company);
        $this->orders();
        $this->usually();
        $this->payoutsAtTheBank();
        $this->paymentsInAPayout();
        $this->feesOfAPayout();
        $this->ordersAndTheirMoney();
        $this->whatWasGivenBack();
        $this->cashOfCarriers();
        $this->whatCameIn();

        if ($hasBooks) {
            $this->ordersAndTheirInvoices();
            $this->invoicesTheBooksCallOpen();
        }

        // Where nobody can say any more how long it usually takes, the day that was told for it before holds.
        $this->put("update cases_found f set due_on = x.due_on from fabric_cases x where f.due_on is null and f.hint = 'waiting' and x.legal_entity_id = {c} and x.closed_at is null and x.due_on is not null
            and x.kind = f.kind and x.about_origin = f.origin and x.about_kind = f.about_kind and x.about_key = f.about_key and x.currency = f.currency");
    }

    private function tables(): void
    {
        DB::statement('drop table if exists pg_temp.cases_of, pg_temp.cases_found, pg_temp.cases_about, pg_temp.cases_days, pg_temp.cases_usual, pg_temp.cases_behind, pg_temp.cases_back, pg_temp.cases_orders, pg_temp.cases_paid, pg_temp.cases_kept, pg_temp.cases_in, pg_temp.cases_took, pg_temp.cases_payouts');
        DB::statement(<<<'SQL'
            create temporary table cases_found (
                id bigserial not null unique, kind varchar(16) not null, about_kind varchar(10) not null, source_id bigint, origin varchar(28) not null, about_key varchar(200) not null, currency char(3) not null,
                expected numeric(20, 6), observed numeric(20, 6), parts jsonb not null default '[]', evidence jsonb not null default '{}', counted integer not null default 1, on_day date not null, due_on date,
                hint varchar(8) not null, waits_for varchar(12), primary key (kind, origin, about_kind, about_key, currency)
            ) on commit drop
            SQL);
        DB::statement('create temporary table cases_about (about varchar(10) not null, source_id bigint not null, key varchar(200) not null, primary key (about, source_id, key)) on commit drop');
        DB::statement('create temporary table cases_days (about varchar(10) not null, source_id bigint not null, day date not null, primary key (about, source_id, day)) on commit drop');
    }

    /** What is looked at. A tie that ended counts as well: what it had settled is open again. */
    private function about(): void
    {
        foreach (['order' => 'orders', 'payout' => 'payouts', 'parcel' => 'parcels', 'supply' => 'supplies', 'invoice' => 'bills', 'charge' => 'charges'] as $kind => $dataset) {
            $this->put("insert into cases_about select distinct '{$kind}', source_id, key from (
                select connect_source_id as source_id, key from fabric_{$dataset} where legal_entity_id = {c} and on_day between {a} and {b}
                union all select from_source_id, from_key from fabric_ties where legal_entity_id = {c} and from_kind = '{$kind}' and from_source_id is not null and (to_day between {a} and {b} or from_day between {a} and {b})
                union all select to_source_id, to_key from fabric_ties where legal_entity_id = {c} and to_kind = '{$kind}' and to_source_id is not null and (to_day between {a} and {b} or from_day between {a} and {b})
                union all select connect_source_id, about_key from fabric_cases where legal_entity_id = {c} and about_kind = '{$kind}' and connect_source_id is not null and state in ('open', 'reopened', 'explained') and about_key not like 'day:%'
            ) one");
        }

        // What was given back of a payment is a matter of its order.
        $this->put("insert into cases_about select distinct 'order', t.from_source_id, t.from_key from cases_about a join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'charge' and t.to_source_id = a.source_id and t.to_key = a.key where a.about = 'charge' and t.from_source_id is not null on conflict do nothing");
        // One about an invoice of the books goes by the orders it was raised for.
        $this->put("insert into cases_about select distinct 'order', t.from_source_id, t.from_key from fabric_cases x join fabric_ties t on t.legal_entity_id = {c} and t.to_kind = 'invoice' and t.to_origin = x.about_origin and t.to_key = x.about_key and t.from_kind = 'order' and t.from_source_id is not null
            where x.legal_entity_id = {c} and x.about_kind = 'invoice' and x.connect_source_id is null and x.closed_at is null on conflict do nothing");
        DB::statement('analyze cases_about');
        $this->put(<<<'SQL'
            insert into cases_days select distinct about, source_id, day from (
                select a.about, a.source_id, f.on_day as day from cases_about a join fabric_charges f on f.connect_source_id = a.source_id and f.key = a.key where a.about = 'charge'
                union all select a.about, a.source_id, f.on_day from cases_about a join fabric_orders f on f.connect_source_id = a.source_id and f.key = a.key where a.about = 'order'
                union all select a.about, a.source_id, f.on_day from cases_about a join fabric_parcels f on f.connect_source_id = a.source_id and f.key = a.key where a.about = 'parcel'
                union all select about_kind, connect_source_id, substr(about_key, 5)::date from fabric_cases where legal_entity_id = {c} and state in ('open', 'reopened', 'explained') and about_key like 'day:%' and connect_source_id is not null
            ) one
            SQL);
        DB::statement('analyze cases_days');
    }

    /**
     * A shop and whoever takes its payments tell of the same payment, and of the same refund. For one order the first of
     * them is heard: `cases_behind` are the payments of the others, `cases_back` is what was given back, each refund once,
     * whether it names the payment or the order.
     */
    private function heardOnce(int $company): void
    {
        $ranks = FirstHand::rows($company, 'charges');
        $this->put('create temporary table cases_behind (source_id bigint not null, key varchar(200) not null, primary key (source_id, key)) on commit drop');
        $this->put(<<<SQL
            insert into cases_behind
            with told as materialized (
                select t.from_origin, t.from_key, c.connect_source_id as source_id, c.key, ranks.place from (
                    select t.* from cases_about a join fabric_ties t on t.from_origin = 'source:' || a.source_id and t.from_key = a.key where a.about = 'order' and t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null
                    union select o.* from cases_days d join fabric_charges c on c.connect_source_id = d.source_id and c.on_day = d.day and c.legal_entity_id = {c} join fabric_ties t on t.to_origin = 'source:' || c.connect_source_id and t.to_key = c.key
                        join fabric_ties o on o.legal_entity_id = {c} and o.from_kind = 'order' and o.from_origin = t.from_origin and o.from_key = t.from_key and o.to_kind = 'charge' and o.state = 'tied' and o.valid_to is null
                        where d.about = 'charge' and t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null
                ) t join fabric_charges c on c.connect_source_id = t.to_source_id and c.key = t.to_key and c.gone_at is null and c.state in ('captured', 'partly_captured', 'authorised')
                join {$ranks} on ranks.source_id = c.connect_source_id and c.on_day between ranks.since and ranks.until
            )
            select distinct source_id, key from (select told.*, min(place) over (partition by from_origin, from_key) as first from told) one where place > first
            SQL);
        DB::statement('analyze cases_behind');
        $refunds = FirstHand::rows($company, 'refunds');
        $this->put(<<<SQL
            create temporary table cases_back on commit drop as
            with named as (
                select a.source_id, a.key, b.to_source_id, b.to_key from cases_about a join fabric_ties t on t.from_origin = 'source:' || a.source_id and t.from_key = a.key join fabric_ties b on b.from_origin = t.to_origin and b.from_key = t.to_key
                    where a.about = 'order' and t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null and b.legal_entity_id = {c} and b.from_kind = 'charge' and b.to_kind = 'refund' and b.state = 'tied' and b.valid_to is null
                union select a.source_id, a.key, t.to_source_id, t.to_key from cases_about a join fabric_ties t on t.from_origin = 'source:' || a.source_id and t.from_key = a.key
                    where a.about = 'order' and t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'refund' and t.state = 'tied' and t.valid_to is null
            ), told as (
                select n.source_id, n.key, r.currency, r.amount, ranks.place, min(ranks.place) over (partition by n.source_id, n.key) as first from named n join fabric_refunds r on r.connect_source_id = n.to_source_id and r.key = n.to_key and r.state = 'done' and r.gone_at is null
                join {$refunds} on ranks.source_id = r.connect_source_id and r.on_day between ranks.since and ranks.until
            )
            select source_id, key, currency, sum(amount) as amount from told where place = first group by source_id, key, currency
            SQL);
        DB::statement('create unique index on cases_back (source_id, key, currency)');
        DB::statement('analyze cases_back');
    }

    /** The orders that are looked at, as a table that is counted: of a hundred thousand the planner would otherwise think one. */
    private function orders(): void
    {
        $this->put(<<<'SQL'
            create temporary table cases_orders on commit drop as
            select o.id, o.connect_source_id, o.key, o.currency, o.state, o.payment_state, o.total, o.on_day, coalesce(l.fabric_entity_id, -o.id) as sale from cases_about a join fabric_orders o on o.connect_source_id = a.source_id and o.key = a.key
            left join fabric_entity_links l on l.legal_entity_id = {c} and l.kind = 'order' and l.origin = 'source:' || o.connect_source_id and l.key = o.key and l.state = 'linked' and l.valid_to is null
            where a.about = 'order' and o.legal_entity_id = {c} and o.gone_at is null and o.is_test is not true
            SQL);
        DB::statement('create unique index on cases_orders (id)');
        DB::statement('analyze cases_orders');
        $this->put(<<<'SQL'
            create temporary table cases_payouts on commit drop as
            select p.* from cases_about a join fabric_payouts p on p.connect_source_id = a.source_id and p.key = a.key where a.about = 'payout' and p.legal_entity_id = {c} and p.gone_at is null
            SQL);
        DB::statement('create unique index on cases_payouts (id)');
        DB::statement('analyze cases_payouts');
    }

    /** How long each payer, shop and carrier usually takes: nine of ten were there by then. */
    private function usually(): void
    {
        $this->put(<<<'SQL'
            create temporary table cases_usual on commit drop as
            select from_kind || '>' || to_kind as way, coalesce(from_source_id, 0) as source_id, percentile_disc(0.9) within group (order by greatest(to_day - from_day, 0)) as days, count(*) as seen
            from fabric_ties where legal_entity_id = {c} and state = 'tied' and valid_to is null and from_day >= {today} - {back} group by 1, 2 having count(*) >= {often}
            SQL);
    }

    private function payoutsAtTheBank(): void
    {
        $this->put(<<<'SQL'
            with seen as (
                select p.id, sum(t.amount) filter (where s.counts) as amount, sum(s.fee) filter (where s.counts) as fee, count(*) filter (where s.counts) as movements, count(*) filter (where s.is_pending) as pending, count(*) filter (where s.is_back) as reversed,
                    bool_or(t.amount is null and s.counts) as is_blind, count(*) filter (where t.state = 'proposed') as asked
                from cases_payouts p join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'payout' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.to_kind = 'movement' and t.valid_to is null and t.state in ('tied', 'proposed')
                left join fabric_movements m on m.connect_source_id = t.to_source_id and m.key = t.to_key
                cross join lateral (select exists (select 1 from fabric_movements back where back.connect_source_id = m.connect_source_id and back.reverses_key = m.key and back.state = 'booked' and back.gone_at is null) or m.state = 'reversed' as is_back) b
                cross join lateral (select t.state = 'tied' and b.is_back is true as is_back, t.state = 'tied' and m.state = 'pending' as is_pending, case when m.currency = p.currency then abs(m.fee) end as fee,
                    t.state = 'tied' and b.is_back is not true and (case when t.to_source_id is null then exists (select 1 from bank_statement_lines l where 'odoo:' || l.odoo_connection_id = t.to_origin and l.odoo_id::text = t.to_key and l.removed_at is null) else m.state = 'booked' and m.gone_at is null end) as counts) s
                group by p.id
            )
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, parts, evidence, on_day, due_on, hint, waits_for)
            select 'payout_bank', 'payout', p.connect_source_id, 'source:' || p.connect_source_id, p.key, p.currency, e.expected, s.amount,
                case when p.state = 'held' and s.amount is null then jsonb_build_array(jsonb_build_object('code', 'reserve', 'amount', p.amount)) when s.fee > 0 and e.expected - s.amount = s.fee then jsonb_build_array(jsonb_build_object('code', 'fee', 'amount', s.fee)) else '[]' end,
                jsonb_strip_nulls(jsonb_build_object('said', p.state, 'movements', nullif(s.movements, 0), 'pending', nullif(s.pending, 0), 'reversed', nullif(s.reversed, 0), 'asked', nullif(s.asked, 0), 'usual_days', u.days)),
                p.on_day, greatest(p.arrived_on, p.expected_on, p.on_day + u.days), case when s.is_blind then 'blind' when e.expected = 0 then 'compared' when s.amount is null or abs(s.amount) < abs(e.expected) then 'waiting' else 'compared' end, 'movements'
            from cases_payouts p left join seen s on s.id = p.id left join cases_usual u on u.way = 'payout>movement' and u.source_id = p.connect_source_id
            cross join lateral (select case when p.state in ('failed', 'cancelled') then 0 else p.amount end as expected) e
            where s.amount is not null or e.expected <> 0
            SQL);
        $again = AtTheBank::isToldAgain('m');
        // Money of a payer that no payout is known for.
        $this->put(<<<SQL
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, observed, evidence, on_day, hint)
            select 'payout_bank', 'movement', m.connect_source_id, 'source:' || m.connect_source_id, m.key, m.currency, m.amount, '{"said": "booked"}', m.on_day, 'blind' from fabric_movements m
            where m.legal_entity_id = {c} and m.kind = 'payout' and m.state = 'booked' and m.gone_at is null and m.amount > 0 and exists (select 1 from fabric_payouts p where p.legal_entity_id = {c})
                and (m.on_day between {a} and {b} or exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.about_kind = 'movement' and x.connect_source_id = m.connect_source_id and x.about_key = m.key and x.closed_at is null))
                and not exists (select 1 from fabric_movements back where back.connect_source_id = m.connect_source_id and back.reverses_key = m.key and back.state = 'booked' and back.gone_at is null)
                and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.to_kind = 'movement' and t.to_origin = 'source:' || m.connect_source_id and t.to_key = m.key and t.state = 'tied' and t.valid_to is null)
                and not {$again}
            SQL);
    }

    /**
     * What the payments of a payout say of themselves, less what was kept back of them, next to what was paid out. The way
     * from the one to the other goes along: fees, what was given back, what is held and what else was charged.
     */
    private function paymentsInAPayout(): void
    {
        $this->put(<<<'SQL'
            create temporary table cases_of on commit drop as
                select p.id as p_id, t.from_kind, t.from_key, t.rule, t.amount as listed, t.to_amount, t.to_currency,
                    case when t.from_kind = 'charge' and t.currency <> p.currency and c.rate > 0 and c.paid_currency = p.currency then (coalesce(nullif(c.captured, 0), c.amount) * c.rate)::numeric(30, 6)
                        when t.currency <> p.currency then (case t.from_kind when 'charge' then coalesce(nullif(c.captured, 0), c.amount) when 'parcel' then b.cod_amount else t.amount end * t.rate)::numeric(30, 6) when t.from_kind = 'charge' then coalesce(nullif(c.captured, 0), c.amount) when t.from_kind = 'refund' then -r.amount when t.from_kind = 'dispute' then -d.amount when t.from_kind = 'parcel' then b.cod_amount when t.from_kind = 'order' then o.total end as gross,
                    coalesce(c.fee, 0) + coalesce(c.fee_tax, 0) as fee, t.from_kind = 'charge' and c.fee is null as fee_unknown, t.from_kind = 'charge' and t.currency <> p.currency and c.rate > 0 and c.paid_currency = p.currency as has_its_rate, t.amount * t.rate as at_rate, t.against @> '[{"code": "rate_not_confirmed"}]' as is_unsure, coalesce(c.state, r.state, d.state, o.state) as said
                from cases_payouts p join fabric_ties t on t.legal_entity_id = {c} and t.to_kind = 'payout' and t.to_origin = 'source:' || p.connect_source_id and t.to_key = p.key and t.state = 'tied' and t.valid_to is null
                left join fabric_charges c on t.from_kind = 'charge' and c.connect_source_id = t.from_source_id and c.key = t.from_key left join fabric_refunds r on t.from_kind = 'refund' and r.connect_source_id = t.from_source_id and r.key = t.from_key
                left join fabric_disputes d on t.from_kind = 'dispute' and d.connect_source_id = t.from_source_id and d.key = t.from_key left join fabric_parcels b on t.from_kind = 'parcel' and b.connect_source_id = t.from_source_id and b.key = t.from_key
                left join fabric_orders o on t.from_kind = 'order' and o.connect_source_id = t.from_source_id and o.key = t.from_key
                where p.state not in ('failed', 'cancelled', 'planned')
            SQL);
        DB::statement('analyze cases_of');
        DB::statement('create temporary table cases_in on commit drop as select p_id, from_key, array_agg(from_kind) as kinds from cases_of group by p_id, from_key');
        DB::statement('create unique index on cases_in (p_id, from_key)');
        DB::statement('analyze cases_in');
        $this->put(<<<'SQL'
            with told as (
                select p_id, count(*) as facts, sum(gross) as gross, bool_or(gross is null or (is_unsure and has_its_rate is not true)) as is_blind, bool_or(rule = 'payout_lists_it') as is_listed, sum(fee) as fee, bool_or(fee_unknown) as fee_unknown, sum(gross - at_rate) filter (where has_its_rate and abs(gross - at_rate) <= {near} * abs(gross)) as fx from cases_of group by p_id
            ), line as (
                select p.id as p_id, i.kind, i.amount, coalesce(i.fee, 0) as fee, i.for_key, k.p_id is not null or w.p_id is not null as is_here, i.kind = any(k.kinds) is true as is_itself
                from cases_payouts p join fabric_payout_items i on i.parent_id = p.id left join cases_in k on k.p_id = p.id and k.from_key = i.for_key
                left join (select distinct p_id from cases_of where from_kind = 'order') w on w.p_id = p.id where p.state not in ('failed', 'cancelled', 'planned') and coalesce(i.currency, p.currency) = p.currency
            ), lines as (
                select p_id, count(*) as lines, sum(fee) - coalesce(sum(amount) filter (where kind in ('fee', 'commission')), 0) as fee, -coalesce(sum(amount) filter (where kind in ('refund', 'dispute') and not is_itself), 0) as back,
                    -coalesce(sum(amount) filter (where kind in ('reserve', 'release')), 0) as held, -coalesce(sum(amount) filter (where kind in ('fulfilment', 'storage', 'shipping', 'advertising', 'tax', 'adjustment', 'other')), 0) as other,
                    coalesce(sum(amount) filter (where kind in ('charge', 'cod') and (for_key is null or not is_here)), 0) as elsewhere, count(*) filter (where kind in ('charge', 'cod') and (for_key is null or not is_here)) as not_here
                from line group by p_id
            ), way as (
                select p.id, t.facts, t.gross, t.is_blind, t.is_listed, l.lines, coalesce(l.not_here, 0) as not_here, coalesce(l.elsewhere, 0) as elsewhere, coalesce(t.fx, 0) as fx,
                    case when t.is_listed then coalesce(l.fee, 0) when p.fees is not null then abs(p.fees) else t.fee end as fee, case when t.is_listed then coalesce(l.back, 0) else abs(coalesce(p.refunds, 0)) end as back,
                    case when t.is_listed and coalesce(l.held, 0) <> 0 then l.held else coalesce(abs(p.held_back), 0) - coalesce(abs(p.released), 0) end as held, case when t.is_listed then coalesce(l.other, 0) else -coalesce(p.other, 0) end as other, not t.is_listed and p.fees is null and t.fee_unknown as fee_unknown
                from cases_payouts p left join told t on t.p_id = p.id left join lines l on l.p_id = p.id where p.state not in ('failed', 'cancelled', 'planned')
            )
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, parts, evidence, counted, on_day, hint)
            select 'payment_payout', 'payout', p.connect_source_id, 'source:' || p.connect_source_id, p.key, p.currency, case when w.facts is not null and w.is_blind is not true then w.gross + w.elsewhere - w.fee - w.back - w.held - w.other end, p.amount,
                case when w.fx <> 0 then jsonb_build_array(jsonb_build_object('code', 'fx', 'amount', w.fx)) else '[]' end,
                jsonb_strip_nulls(jsonb_build_object('gross', w.gross, 'way', (select jsonb_agg(jsonb_build_object('code', code, 'amount', amount)) from (values ('fee', w.fee), ('given_back', w.back), ('reserve', w.held), ('other', w.other), ('not_here', -w.elsewhere)) v (code, amount) where amount <> 0),
                    'lines', w.lines, 'not_here', nullif(w.not_here, 0), 'fee_unknown', nullif(w.fee_unknown, false))),
                coalesce(w.facts, 0), p.on_day, case when w.facts is null or w.is_blind or w.not_here > 0 then 'blind' when w.fee_unknown and w.gross - w.back - w.held - w.other <> p.amount then 'blind' else 'compared' end
            from cases_payouts p join way w on w.id = p.id where w.facts is not null or exists (select 1 from fabric_charges c where c.connect_source_id = p.connect_source_id and c.gone_at is null) or exists (select 1 from fabric_parcels c where c.connect_source_id = p.connect_source_id and c.cod_amount > 0)
            SQL);
        // What was taken in and is in no payout yet, of one source and day in one case.
        $back = GivenBack::of('c');
        $this->put(<<<SQL
            with free as (
                select c.connect_source_id, c.on_day, c.currency, c.expected_on, coalesce(c.net, nullif(c.captured, 0) - coalesce(c.fee, 0) - coalesce(c.fee_tax, 0)) - {$back} as amount
                from cases_days d join fabric_charges c on c.connect_source_id = d.source_id and c.on_day = d.day and c.legal_entity_id = {c}
                where d.about = 'charge' and c.state in ('captured', 'partly_captured') and c.gone_at is null and c.is_test is not true and coalesce(c.captured, 0) > {$back}
                    and exists (select 1 from fabric_payouts p where p.connect_source_id = c.connect_source_id) and not exists (select 1 from cases_behind b where b.source_id = c.connect_source_id and b.key = c.key)
                    and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'charge' and t.from_origin = 'source:' || c.connect_source_id and t.from_key = c.key and t.to_kind = 'payout' and t.state = 'tied' and t.valid_to is null)
            )
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, evidence, counted, on_day, due_on, hint, waits_for)
            select 'payment_payout', 'charge', f.connect_source_id, 'source:' || f.connect_source_id, 'day:' || f.on_day, f.currency, sum(f.amount), jsonb_strip_nulls(jsonb_build_object('usual_days', max(u.days))), count(*), f.on_day, greatest(max(f.expected_on), f.on_day + max(u.days)), 'waiting', 'payouts'
            from free f left join cases_usual u on u.way = 'charge>payout' and u.source_id = f.connect_source_id group by f.connect_source_id, f.on_day, f.currency having sum(f.amount) > 0
            SQL);
    }

    /** What the payments said they cost, next to what the payout kept back for them. */
    private function feesOfAPayout(): void
    {
        // Each payment finds what was kept of it by its key: a payout may list a hundred thousand.
        $this->put(<<<'SQL'
            create temporary table cases_kept on commit drop as
            select i.parent_id, i.for_key, sum(coalesce(i.fee, 0) - case when i.kind in ('fee', 'commission') then i.amount else 0 end) as kept
            from cases_payouts p join fabric_payout_items i on i.parent_id = p.id
            where i.legal_entity_id = {c} and i.for_key is not null group by i.parent_id, i.for_key
            SQL);
        DB::statement('create unique index on cases_kept (parent_id, for_key)');
        DB::statement('analyze cases_kept');
        $this->put(<<<'SQL'
            with one as (
                select p.id, p.connect_source_id, p.key, p.currency, p.on_day, c.fee + coalesce(c.fee_tax, 0) as told, l.kept
                from cases_payouts p
                join fabric_ties t on t.legal_entity_id = {c} and t.to_kind = 'payout' and t.to_origin = 'source:' || p.connect_source_id and t.to_key = p.key and t.from_kind = 'charge' and t.rule = 'payout_lists_it' and t.state = 'tied' and t.valid_to is null and t.currency = p.currency
                join fabric_charges c on c.connect_source_id = t.from_source_id and c.key = t.from_key
                left join cases_kept l on l.parent_id = p.id and l.for_key = c.key
            )
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, evidence, counted, on_day, hint)
            select 'fee', 'payout', connect_source_id, 'source:' || connect_source_id, key, currency, sum(told), sum(kept), jsonb_build_object('differ', count(*) filter (where told <> kept)), count(*), on_day, 'compared'
            from one group by id, connect_source_id, key, currency, on_day having bool_and(told is not null) and sum(kept) > 0
            SQL);
    }

    private function ordersAndTheirInvoices(): void
    {
        $this->put(<<<'SQL'
            with billed as materialized (
                select o.id, count(*) as papers, sum(t.amount) as amount, -coalesce(sum(t.amount) filter (where t.amount < 0), 0) as credited, bool_or(t.amount is null) as is_blind from cases_orders o
                join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null group by o.id
            )
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, evidence, counted, on_day, due_on, hint)
            select 'order_invoice', 'order', o.connect_source_id, 'source:' || o.connect_source_id, o.key, o.currency, case when o.state in ('cancelled', 'failed') then 0 else o.total - least(coalesce(b.credited, 0), r.amount) end, case when b.is_blind is not true then b.amount end,
                jsonb_strip_nulls(jsonb_build_object('said', o.state, 'papers', b.papers, 'credited', nullif(b.credited, 0), 'returned', nullif(r.amount, 0))), 1, o.on_day, case when b.id is null then o.on_day + u.days end, case when b.is_blind then 'blind' when b.id is null then 'waiting' else 'compared' end
            from cases_orders o left join billed b on b.id = o.id left join cases_usual u on u.way = 'order>invoice' and u.source_id = o.connect_source_id cross join lateral (select coalesce(sum(r.amount), 0) as amount from fabric_ties t join fabric_returns r on r.connect_source_id = t.to_source_id and r.key = t.to_key
                where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'return' and t.state = 'tied' and t.valid_to is null and r.currency = o.currency and r.stage in ('approved', 'received', 'refunded')) r
            -- An order that had a case of its own keeps it when its invoice is taken away: then none of it is invoiced.
            where b.id is not null or (o.state not in ('cancelled', 'failed') and exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'order_invoice' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = o.key))
            SQL);
        // An invoice is only missed where the orders of this shop usually have one.
        $this->put(<<<'SQL'
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, evidence, counted, on_day, due_on, hint)
            select 'order_invoice', 'order', o.connect_source_id, 'source:' || o.connect_source_id, 'day:' || o.on_day, o.currency, sum(o.total), jsonb_strip_nulls(jsonb_build_object('usual_days', max(u.days))), count(*), o.on_day, o.on_day + max(u.days), 'waiting'
            from cases_days d join fabric_orders o on o.connect_source_id = d.source_id and o.on_day = d.day and o.legal_entity_id = {c} left join cases_usual u on u.way = 'order>invoice' and u.source_id = o.connect_source_id
            where d.about = 'order' and o.gone_at is null and o.is_test is not true and o.state in ('confirmed', 'processing', 'shipped', 'delivered', 'completed') and o.total > 0
                and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null)
                and not exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'order_invoice' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = o.key)
            group by o.connect_source_id, o.on_day, o.currency having max(u.days) is not null or exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'order_invoice' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = 'day:' || o.on_day and x.closed_at is null)
            SQL);
    }

    /** What the customer owed next to what was taken from them. A sale two shops tell of is paid once and stands under both, and of one payment for two sales each has its part. */
    private function ordersAndTheirMoney(): void
    {
        $itsPart = CurrencyPrecision::roundedInSql('c.refunded * t.amount / nullif(c.captured, 0)', 'c.currency');
        $this->put(<<<SQL
            create temporary table cases_paid on commit drop as
                select o.id, count(*) filter (where k.key is null) as payments, sum(case when s.is_shared then coalesce(t.amount, 0) else coalesce(c.captured, 0) end) filter (where k.key is null and c.state in ('captured', 'partly_captured')) as amount, sum(case when s.is_shared then coalesce({$itsPart}, 0) else coalesce(c.refunded, 0) end) filter (where k.key is null) as refunded, count(*) filter (where k.key is null and c.state = 'authorised') as authorised,
                    bool_or(t.amount is null) filter (where k.key is null) as is_blind, sum(c.captured) filter (where k.key is not null and c.state in ('captured', 'partly_captured')) as told_behind
                from cases_orders o join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null
                join fabric_charges c on c.connect_source_id = t.to_source_id and c.key = t.to_key left join cases_behind k on k.source_id = c.connect_source_id and k.key = c.key
                cross join lateral (select exists (select 1 from fabric_ties x left join fabric_entity_links y on y.legal_entity_id = {c} and y.kind = 'order' and y.origin = x.from_origin and y.key = x.from_key and y.state = 'linked' and y.valid_to is null
                    where x.legal_entity_id = {c} and x.from_kind = 'order' and x.to_kind = 'charge' and x.to_origin = t.to_origin and x.to_key = t.to_key and x.state = 'tied' and x.valid_to is null and (x.from_origin, x.from_key) <> (t.from_origin, t.from_key) and y.fabric_entity_id is distinct from o.sale) as is_shared) s
                where c.gone_at is null group by o.id
            SQL);
        DB::statement('create unique index on cases_paid (id)');
        DB::statement('analyze cases_paid');
        $this->put(<<<'SQL'
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, parts, evidence, on_day, due_on, hint, waits_for)
            select 'invoice_payment', 'order', o.connect_source_id, 'source:' || o.connect_source_id, o.key, o.currency, e.expected, e.observed, '[]',
                jsonb_strip_nulls(jsonb_build_object('said', o.state, 'payments', p.payments, 'authorised', nullif(p.authorised, 0), 'returned', nullif(g.amount, 0), 'usual_days', u.days)), o.on_day, case when e.observed is null or o.payment_state = 'partly_paid' then o.on_day + u.days end,
                -- Who is heard first knows of less than the shop does: another one may have taken the rest.
                case when p.is_blind or (coalesce(e.observed, 0) < e.expected and p.told_behind > coalesce(e.observed, 0)) then 'blind' when coalesce(e.observed, 0) < e.expected and (e.observed is null or o.payment_state = 'partly_paid') then 'waiting' else 'compared' end, 'charges'
            from cases_orders o left join cases_paid p on p.id = o.id left join cases_back b on b.source_id = o.connect_source_id and b.key = o.key and b.currency = o.currency left join cases_usual u on u.way = 'order>charge' and u.source_id = o.connect_source_id
            cross join lateral (select greatest(coalesce(p.refunded, 0), coalesce(b.amount, 0)) as amount) g
            cross join lateral (select case when o.state in ('cancelled', 'failed') then 0 else o.total end as expected, case when p.is_blind then null when o.state in ('cancelled', 'failed') then nullif(greatest(coalesce(p.amount, 0) - g.amount, 0), 0) else p.amount end as observed) e
            -- An order that had a case of its own keeps it when its payment is taken away: then nothing of it is paid.
            where (e.expected > 0 or e.observed > 0) and (p.id is not null or exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'invoice_payment' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = o.key))
            SQL);
        $this->put(<<<'SQL'
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, evidence, on_day, hint)
            select 'invoice_payment', 'invoice', i.connect_source_id, 'source:' || i.connect_source_id, i.key, i.currency, i.total - coalesce(i.credit, 0), case when bool_or(c.id is not null and t.amount is null) is not true then sum(c.captured) filter (where c.state in ('captured', 'partly_captured')) end, jsonb_build_object('said', i.state, 'payments', count(c.id)), i.on_day, case when bool_or(c.id is not null and t.amount is null) then 'blind' when count(c.id) = 0 then 'waiting' else 'compared' end
            from cases_about a join fabric_bills i on i.connect_source_id = a.source_id and i.key = a.key and i.legal_entity_id = {c}
            left join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'invoice' and t.from_origin = 'source:' || i.connect_source_id and t.from_key = i.key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null
            left join fabric_charges c on c.connect_source_id = t.to_source_id and c.key = t.to_key and c.gone_at is null and not exists (select 1 from cases_behind b where b.source_id = c.connect_source_id and b.key = c.key) where a.about = 'invoice' and i.gone_at is null and i.state not in ('void', 'written_off', 'draft') and i.total is not null
            group by i.id, i.connect_source_id, i.key, i.currency, i.total, i.credit, i.state, i.on_day having count(c.id) > 0 or exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'invoice_payment' and x.about_kind = 'invoice' and x.about_origin = 'source:' || i.connect_source_id and x.about_key = i.key)
            SQL);
        // The shop says paid, and those who take its payments know of none.
        $this->put(<<<'SQL'
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, evidence, counted, on_day, due_on, hint, waits_for)
            select 'invoice_payment', 'order', o.connect_source_id, 'source:' || o.connect_source_id, 'day:' || o.on_day, o.currency, sum(o.total), jsonb_strip_nulls(jsonb_build_object('usual_days', max(u.days))), count(*), o.on_day, o.on_day + max(u.days), 'waiting', 'charges'
            from cases_days d join fabric_orders o on o.connect_source_id = d.source_id and o.on_day = d.day and o.legal_entity_id = {c} left join cases_usual u on u.way = 'order>charge' and u.source_id = o.connect_source_id
            where d.about = 'order' and o.gone_at is null and o.is_test is not true and o.state not in ('cancelled', 'failed') and o.payment_state = 'paid' and o.pay_way in ('card', 'wallet', 'later') and o.total > 0
                and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null)
                and not exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'invoice_payment' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = o.key)
            group by o.connect_source_id, o.on_day, o.currency having max(u.days) is not null or exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'invoice_payment' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = 'day:' || o.on_day and x.closed_at is null)
            SQL);
    }

    /** What came in for an order next to what the books say was paid on its invoice. The answer of the books is taken as it is. */
    private function invoicesTheBooksCallOpen(): void
    {
        $this->put(<<<'SQL'
            create temporary table cases_took on commit drop as
                select a.source_id, a.key, sum(c.captured) as captured, max(c.on_day) as day, min(c.currency) as currency from cases_about a
                join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || a.source_id and t.from_key = a.key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null
                join fabric_charges c on c.connect_source_id = t.to_source_id and c.key = t.to_key and c.gone_at is null and c.state in ('captured', 'partly_captured') and not exists (select 1 from cases_behind b where b.source_id = c.connect_source_id and b.key = c.key) where a.about = 'order' group by a.source_id, a.key having count(distinct c.currency) = 1
            SQL);
        DB::statement('analyze cases_took');
        $this->put(<<<'SQL'
            with i as (
                select i.odoo_connection_id, i.odoo_id, i.date, i.currency_code, i.amount_total, i.amount_total - i.amount_residual as paid, sum(o.captured) as captured, max(o.day) as day from cases_took o
                join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.source_id and t.from_key = o.key and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null and t.to_source_id is null
                join invoices i on 'odoo:' || i.odoo_connection_id = t.to_origin and i.odoo_id::text = t.to_key and i.move_type = 'out_invoice' and i.currency_code = o.currency and i.removed_at is null and i.state = 'posted'
                group by i.odoo_connection_id, i.odoo_id, i.date, i.currency_code, i.amount_total, i.amount_residual
            )
            insert into cases_found (kind, about_kind, origin, about_key, currency, expected, observed, evidence, on_day, due_on, hint)
            select 'invoice_payment', 'invoice', 'odoo:' || i.odoo_connection_id, i.odoo_id::text, i.currency_code, least(i.amount_total, i.captured), nullif(least(i.paid, i.amount_total, i.captured), 0), jsonb_strip_nulls(jsonb_build_object('usual_days', u.days)), i.date, i.day + u.days, 'waiting'
            from i left join cases_usual u on u.way = 'invoice>charge' and u.source_id = 0
            SQL);
    }

    private function whatWasGivenBack(): void
    {
        $this->put(<<<'SQL'
            with owed as (
                select o.id, sum(r.amount) as amount, max(r.on_day) as day, count(*) as returns from cases_orders o join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'return' and t.state = 'tied' and t.valid_to is null
                join fabric_returns r on r.connect_source_id = t.to_source_id and r.key = t.to_key where r.gone_at is null and r.stage in ('approved', 'received', 'refunded') and r.kind <> 'exchange' and r.currency = o.currency and r.amount > 0 group by o.id
            ), paid as (
                select o.id, sum(c.refunded) as told from owed join cases_orders o on o.id = owed.id
                join fabric_ties t on t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null
                join fabric_charges c on c.connect_source_id = t.to_source_id and c.key = t.to_key and c.gone_at is null and c.state in ('captured', 'partly_captured') and c.currency = o.currency and not exists (select 1 from cases_behind b where b.source_id = c.connect_source_id and b.key = c.key) group by o.id
            )
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, evidence, counted, on_day, due_on, hint, waits_for)
            select 'refund', 'order', o.connect_source_id, 'source:' || o.connect_source_id, o.key, o.currency, w.amount, g.amount, jsonb_strip_nulls(jsonb_build_object('returns', w.returns, 'usual_days', u.days)), w.returns, w.day, w.day + u.days,
                case when coalesce(g.amount, 0) < w.amount then 'waiting' else 'compared' end, 'refunds'
            from owed w join cases_orders o on o.id = w.id left join paid p on p.id = o.id left join cases_back b on b.source_id = o.connect_source_id and b.key = o.key and b.currency = o.currency
            cross join lateral (select nullif(greatest(b.amount, p.told), 0) as amount) g
            left join lateral (
                select percentile_disc(0.9) within group (order by greatest(f.on_day - r.on_day, 0)) as days from fabric_returns r join fabric_refunds f on f.connect_source_id = r.connect_source_id and f.order_key = r.order_key and f.state = 'done' where r.legal_entity_id = {c} and r.connect_source_id = o.connect_source_id and r.on_day >= {today} - {back} having count(*) >= {often}
            ) u on true
            where p.id is not null or b.amount is not null or exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'refund' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = o.key)
            SQL);
    }

    /** Cash a carrier took at the door next to what it handed over for it. */
    private function cashOfCarriers(): void
    {
        $this->put(<<<'SQL'
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, evidence, on_day, due_on, hint, waits_for)
            select 'cod', 'parcel', p.connect_source_id, 'source:' || p.connect_source_id, p.key, p.cod_currency, case when p.state in ('returned', 'cancelled') then 0 else p.cod_amount end, sum(t.amount) filter (where t.is_listed and not t.is_unsure), jsonb_build_object('said', p.state), p.on_day, case when count(t.id) = 0 then p.on_day + max(u.days) end,
                case when bool_or(t.is_listed and (t.amount is null or t.is_unsure)) then 'blind' when count(t.id) = 0 then 'waiting' else 'compared' end, 'payouts'
            from cases_about a join fabric_parcels p on p.connect_source_id = a.source_id and p.key = a.key and p.legal_entity_id = {c}
            left join lateral (
                select t.id, t.amount, t.rule = 'payout_lists_it' as is_listed, t.against @> '[{"code": "rate_not_confirmed"}]' as is_unsure from fabric_ties t
                where t.legal_entity_id = {c} and t.from_kind = 'parcel' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.to_kind = 'payout' and t.state = 'tied' and t.valid_to is null
            ) t on true left join cases_usual u on u.way = 'parcel>payout' and u.source_id = p.connect_source_id
            where a.about = 'parcel' and p.gone_at is null and p.cod_amount > 0 and p.cod_currency is not null group by p.id, p.connect_source_id, p.key, p.cod_currency, p.state, p.cod_amount, p.on_day
            having bool_or(t.is_listed) or (count(t.id) = 0 and p.state not in ('returned', 'cancelled') and exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'cod' and x.about_kind = 'parcel' and x.about_origin = 'source:' || p.connect_source_id and x.about_key = p.key))
            SQL);
        $this->put(<<<'SQL'
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, evidence, counted, on_day, due_on, hint, waits_for)
            select 'cod', 'parcel', p.connect_source_id, 'source:' || p.connect_source_id, 'day:' || p.on_day, p.cod_currency, sum(p.cod_amount), jsonb_strip_nulls(jsonb_build_object('usual_days', max(u.days))), count(*), p.on_day, p.on_day + max(u.days), 'waiting', 'payouts'
            from cases_days d join fabric_parcels p on p.connect_source_id = d.source_id and p.on_day = d.day and p.legal_entity_id = {c} left join cases_usual u on u.way = 'parcel>payout' and u.source_id = p.connect_source_id
            where d.about = 'parcel' and p.gone_at is null and p.cod_amount > 0 and p.cod_currency is not null and (p.cod_collected_at is not null or p.state = 'delivered') and exists (select 1 from fabric_payouts o where o.connect_source_id = p.connect_source_id)
                and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'parcel' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.to_kind = 'payout' and t.state = 'tied' and t.valid_to is null)
                and not exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'cod' and x.about_kind = 'parcel' and x.about_origin = 'source:' || p.connect_source_id and x.about_key = p.key)
            group by p.connect_source_id, p.on_day, p.cod_currency
            SQL);
    }

    /** What was sent on its way for an order to a supplier next to what came in, in pieces. */
    private function whatCameIn(): void
    {
        $this->put(<<<'SQL'
            insert into cases_found (kind, about_kind, source_id, origin, about_key, currency, expected, observed, evidence, counted, on_day, hint)
            select 'stock', 'supply', s.connect_source_id, 'source:' || s.connect_source_id, s.key, 'pcs', sent.pieces, came.pieces, jsonb_strip_nulls(jsonb_build_object('said', s.state, 'freights', sent.freights, 'refused', nullif(came.refused, 0))), sent.freights, s.on_day, 'compared'
            from cases_about a join fabric_supplies s on s.connect_source_id = a.source_id and s.key = a.key and s.legal_entity_id = {c}
            cross join lateral (select sum(l.quantity) as pieces, count(distinct f.id)::int as freights, bool_and(f.received_on is not null) as is_here from fabric_ties t join fabric_freights f on f.connect_source_id = t.to_source_id and f.key = t.to_key and f.gone_at is null and f.state <> 'cancelled' join fabric_freight_lines l on l.parent_id = f.id and l.supply_key = s.key
                where t.legal_entity_id = {c} and t.from_kind = 'supply' and t.from_origin = 'source:' || s.connect_source_id and t.from_key = s.key and t.to_kind = 'freight' and t.state = 'tied' and t.valid_to is null) sent
            cross join lateral (select sum(l.received) as pieces, sum(l.refused) as refused from fabric_supply_lines l where l.parent_id = s.id) came
            where a.about = 'supply' and s.gone_at is null and s.state in ('received', 'partly_received') and sent.is_here and sent.pieces is not null and came.pieces is not null
            SQL);
    }

    private function put(string $sql): void
    {
        DB::statement(strtr($sql, $this->with));
    }
}
