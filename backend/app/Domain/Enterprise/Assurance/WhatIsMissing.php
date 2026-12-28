<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Fabric\Reconcile\SameSale;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Lays what an order, a subscription or an agreement lets expect next to what was billed and paid, into {@see self::TABLE}.
 * First each is asked what makes it right: a trial, days that were agreed on, a credit, a bill that was written off, the tax,
 * that it is not late yet, or that too little is known to say. What is left is suspected, and no more than that.
 *
 * Where a case of the money tells of the same record already it is left to that case, so that no amount is there twice.
 */
final readonly class WhatIsMissing
{
    public const string TABLE = 'leaks_found';

    /** Where no payment of this shop is known well enough to say what is usual, and no day was agreed on. */
    private const int DAYS_UNTIL_PAID = 30;

    private const int DAYS_UNTIL_BILLED = 7;

    /** As many must be known before "usual" is said, and so far back they are looked for. As the cases of the money do. */
    private const int SEEN_OFTEN = 5;

    private const int LOOKS_BACK = 180;

    /** Less than this is rounding, in whichever currency. */
    private const string COIN = '0.01';

    /** How far these were read says whether a payment or a bill could have been seen at all. */
    private const array READ = ['orders', 'charges', 'bills'];

    public function __construct(private SaysHowFarItIsRead $read, private WhatWasPromisedUs $promised) {}

    /** Inside a transaction. */
    public function find(int $company, string $today, string $from, string $zone): void
    {
        $this->tables($company, $from);
        $with = ['{c}' => (string) $company, '{today}' => DB::escape($today).'::date', '{from}' => DB::escape($from).'::date', '{zone}' => DB::escape($zone), '{paid}' => (string) self::DAYS_UNTIL_PAID, '{billed}' => (string) self::DAYS_UNTIL_BILLED, '{often}' => (string) self::SEEN_OFTEN, '{back}' => (string) self::LOOKS_BACK, '{coin}' => self::COIN, '{its}' => self::ITS_SALE];

        foreach ([self::ORDERS, self::BILLS, self::SUBSCRIPTIONS, self::BILLED_LESS, self::DELIVERED, self::REDUCTIONS, self::COMMISSIONS] as $question) {
            DB::statement(strtr($question, $with));
        }

        DB::statement(self::ONE_SPEAKS);
        DB::statement(strtr(self::ONE_BILL, $with));
        $this->booksThatWait($company, $with);
        $this->creditsOwed($company, $today);
    }

    private function tables(int $company, string $from): void
    {
        DB::statement('drop table if exists pg_temp.leaks_found, pg_temp.leaks_reach, pg_temp.leaks_agreed, pg_temp.leaks_same');
        DB::statement("create temporary table leaks_found (kind varchar(24) not null, about_kind varchar(12) not null, about_origin varchar(28) not null, source_id bigint, about_key varchar(200) not null, period varchar(10) not null default '', currency char(3) not null,
            expected numeric(20, 6) not null, observed numeric(20, 6), exposure numeric(20, 6) not null, reason varchar(20) not null, evidence jsonb not null default '{}', on_day date not null, due_on date, primary key (kind, about_origin, about_kind, about_key, period, currency)) on commit drop");
        DB::statement('create temporary table leaks_reach (dataset varchar(16) not null, source_id bigint not null, until date, primary key (dataset, source_id)) on commit drop');
        DB::statement('create temporary table leaks_agreed (source_id bigint not null, grace integer, percent numeric, each numeric, currency char(3), from_day date, until_day date, said text) on commit drop');

        DB::statement(self::SAME, [$company, $company, $from]);
        DB::statement('create index on leaks_same (source_id, key)');
        DB::statement('create index on leaks_same (sale)');
        $this->read->ahead([$company], self::READ);

        foreach (self::READ as $dataset) {
            foreach ($this->read->of([$company], $dataset) as $one) {
                $one->company === $company && DB::insert('insert into leaks_reach values (?, ?, ?) on conflict do nothing', [$dataset, $one->source, $one->isNothingYet() ? null : $one->to]);
            }
        }

        foreach ($this->promised->graceDays($company) as $source => $days) {
            DB::insert('insert into leaks_agreed (source_id, grace) values (?, ?)', [$source, $days]);
        }

        foreach ($this->promised->commissions($company) as $one) {
            DB::insert('insert into leaks_agreed (source_id, percent, each, currency, from_day, until_day, said) values (?, ?, ?, ?, ?, ?, ?)', [$one['source'], $one['percent'], $one['each'], $one['currency'], $one['from'], $one['until'], $one['where']]);
        }
    }

    /** Orders two shops tell of that were found to be one sale. The first of them speaks for it: `place` is the order {@see SameSale} puts them in. */
    private const string SAME = <<<'SQL'
        create temporary table leaks_same on commit drop as
        select l.connect_source_id as source_id, l.key, l.fabric_entity_id as sale, row_number() over (partition by l.fabric_entity_id order by case o.state when 'failed' then 2 when 'cancelled' then 1 else 0 end, n.is_named, l.connect_source_id, l.key) as place
        from fabric_entity_links l join fabric_orders o on o.legal_entity_id = l.legal_entity_id and o.connect_source_id = l.connect_source_id and o.key = l.key and o.gone_at is null and o.is_test is not true
        cross join lateral (select exists (select 1 from fabric_entity_links m join fabric_orders s on s.legal_entity_id = m.legal_entity_id and s.connect_source_id = m.connect_source_id and s.key = m.key and s.gone_at is null
            where m.legal_entity_id = l.legal_entity_id and m.fabric_entity_id = l.fabric_entity_id and m.kind = 'order' and m.state = 'linked' and m.valid_to is null and m.connect_source_id <> l.connect_source_id and s.refs ->> 'marketplace' = l.key) as is_named) n
        where l.legal_entity_id = ? and l.kind = 'order' and l.state = 'linked' and l.valid_to is null and l.connect_source_id is not null
            and exists (select 1 from fabric_orders s join fabric_entity_links m on m.connect_source_id = s.connect_source_id and m.key = s.key where s.legal_entity_id = ? and m.legal_entity_id = s.legal_entity_id and m.fabric_entity_id = l.fabric_entity_id and m.kind = 'order' and m.state = 'linked' and m.valid_to is null and s.on_day >= ?::date)
        SQL;

    /** One sale is missing once at one place. */
    private const string ONE_SPEAKS = "delete from leaks_found f using leaks_same a where f.about_kind = 'order' and f.source_id = a.source_id and f.about_key = a.key
        and exists (select 1 from leaks_same b join leaks_found g on g.about_kind = 'order' and g.source_id = b.source_id and g.about_key = b.key where b.sale = a.sale and b.place < a.place and g.kind = f.kind)";

    /** Two sources that bill the same for one order tell of one bill. */
    private const string ONE_BILL = "delete from leaks_found f where f.kind = 'bill_unpaid' and exists (select 1 from leaks_found g join fabric_ties v on v.legal_entity_id = {c} and v.from_kind = 'order' and v.to_kind = 'invoice' and v.to_origin = g.about_origin and v.to_key = g.about_key and v.state = 'tied' and v.valid_to is null
        join fabric_ties w on w.legal_entity_id = {c} and w.from_kind = 'order' and w.from_origin = v.from_origin and w.from_key = v.from_key and w.to_kind = 'invoice' and w.state = 'tied' and w.valid_to is null
        where g.kind = f.kind and g.source_id < f.source_id and g.currency = f.currency and g.expected = f.expected and w.to_origin = f.about_origin and w.to_key = f.about_key)";

    /** SQL: every order that is the sale of `o`, itself among them. */
    private const string ITS_SALE = "(select 'source:' || o.connect_source_id as origin, o.key union select 'source:' || b.source_id, b.key from leaks_same a join leaks_same b on b.sale = a.sale where a.source_id = o.connect_source_id and a.key = o.key) its";

    /** Delivered, and the shop itself says that nobody paid. What a carrier holds, what a payment was tied to and what a bill says is told there. */
    private const string ORDERS = <<<'SQL'
        with usual as (
            select from_source_id as source_id, percentile_disc(0.9) within group (order by greatest(to_day - from_day, 0)) as days from fabric_ties
            where legal_entity_id = {c} and from_kind = 'order' and to_kind = 'charge' and state = 'tied' and valid_to is null and from_day >= {today} - {back} group by 1 having count(*) >= {often}
        ), read as materialized (
            -- The shop itself, and whoever takes its payments: it is known as far as the one that was read least.
            select f.source_id, min(coalesce(r.until, '-infinity')) as until from (select id as source_id, 'orders' as dataset, id as of_source from connect_sources where legal_entity_id = {c}
                union select from_source_id, 'charges', to_source_id from fabric_ties where legal_entity_id = {c} and from_kind = 'order' and to_kind = 'charge' and state = 'tied' and valid_to is null and from_day >= {today} - {back} and from_source_id is not null and to_source_id is not null) f
            left join leaks_reach r on r.dataset = f.dataset and r.source_id = f.of_source group by f.source_id
        )
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select 'order_unpaid', 'order', 'source:' || o.connect_source_id, o.connect_source_id, o.key, o.currency, e.expected, null, e.expected,
            case when r.amount >= o.total then 'credit' when o.payment_state = 'unknown' or o.pay_way = 'cod' then 'too_little_evidence' when b.due >= {today} then 'grace' when d.due >= {today} then 'timing' when w.until < least(d.due, {today} - 1) then 'too_little_evidence' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('read_until', case when isfinite(w.until) then w.until end, 'said', o.payment_state, 'way', o.pay_way, 'delivered', d.done, 'returned', nullif(r.amount, 0), 'by', case when b.due is not null then 'invoice' when u.days is not null then 'usual' else 'assumed' end)), o.on_day, d.due
        from fabric_orders o left join usual u on u.source_id = o.connect_source_id join read w on w.source_id = o.connect_source_id
        cross join lateral (select coalesce(sum(r.amount), 0) as amount from fabric_ties t join fabric_returns r on r.connect_source_id = t.to_source_id and r.key = t.to_key
            where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'return' and t.state = 'tied' and t.valid_to is null and r.gone_at is null and r.currency = o.currency and r.stage in ('approved', 'received', 'refunded')) r
        cross join lateral (select case when r.amount >= o.total then o.total else o.total - r.amount end as expected) e
        -- The invoice of the books says by when it was to be paid.
        cross join lateral (select max(i.invoice_date_due) as due, bool_or(i.payment_state in ('paid', 'in_payment', 'reversed')) as is_paid from {its} join fabric_ties t on t.from_origin = its.origin and t.from_key = its.key join invoices i on 'odoo:' || i.odoo_connection_id = t.to_origin and i.odoo_id::text = t.to_key and i.removed_at is null
            where t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'invoice' and t.to_source_id is null and t.state = 'tied' and t.valid_to is null) b
        cross join lateral (select coalesce((o.delivered_at at time zone {zone})::date, o.on_day) as done) f
        cross join lateral (select f.done, coalesce(b.due, f.done + coalesce(u.days, {paid})::int) as due) d
        where o.legal_entity_id = {c} and o.on_day between {from} and {today} and o.gone_at is null and o.is_test is not true and o.state in ('delivered', 'completed') and o.payment_state in ('unpaid', 'failed', 'authorised', 'unknown') and o.total > 0 and b.is_paid is not true
            and not exists (select 1 from {its} join fabric_ties t on t.from_origin = its.origin and t.from_key = its.key where t.legal_entity_id = {c} and t.from_kind = 'order' and t.state = 'tied' and t.valid_to is null
                and (t.to_kind = 'charge' or (t.to_kind = 'invoice' and t.to_source_id is not null) or (t.to_kind = 'parcel' and exists (select 1 from fabric_parcels p where p.connect_source_id = t.to_source_id and p.key = t.to_key and p.cod_amount > 0))))
            and not exists (select 1 from {its} join fabric_cases x on x.about_origin = its.origin and x.about_key = its.key where x.legal_entity_id = {c} and x.kind = 'invoice_payment' and x.about_kind = 'order')
            -- One sale that two shops tell of is paid once.
            and not exists (select 1 from leaks_same a join leaks_same b on b.sale = a.sale and b.place <> a.place join fabric_orders s on s.connect_source_id = b.source_id and s.key = b.key where a.source_id = o.connect_source_id and a.key = o.key and s.payment_state in ('paid', 'partly_paid', 'refunded', 'partly_refunded'))
        SQL;

    /** Billed, and not paid by the day the bill itself names. */
    private const string BILLS = <<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select 'bill_unpaid', 'invoice', 'source:' || i.connect_source_id, i.connect_source_id, i.key, i.currency, i.total, nullif(coalesce(i.paid, 0), 0), e.missing,
            case when i.state = 'written_off' then 'written_off' when coalesce(i.credit, 0) >= i.total - coalesce(i.paid, 0) then 'credit' when i.due_on >= {today} then 'grace' when i.due_on is null and i.on_day + {paid} >= {today} then 'timing' when coalesce(r.until, '-infinity') < least(coalesce(i.due_on, i.on_day + {paid}), {today} - 1) then 'too_little_evidence' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('read_until', r.until, 'said', i.state, 'credited', nullif(i.credit, 0), 'by', case when i.due_on is null then 'assumed' else 'invoice' end)), i.on_day, coalesce(i.due_on, i.on_day + {paid})
        from fabric_bills i left join leaks_reach r on r.dataset = 'bills' and r.source_id = i.connect_source_id cross join lateral (select case when i.total - coalesce(i.paid, 0) - coalesce(i.credit, 0) > 0 then i.total - coalesce(i.paid, 0) - coalesce(i.credit, 0) else i.total - coalesce(i.paid, 0) end as missing) e
        where i.legal_entity_id = {c} and i.on_day between {from} and {today} and i.gone_at is null and i.state in ('open', 'written_off') and i.currency is not null and i.total > 0 and e.missing > 0
            and not exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'invoice_payment' and x.about_kind = 'invoice' and x.about_origin = 'source:' || i.connect_source_id and x.about_key = i.key)
        SQL;

    /**
     * The period a subscription is in, and every earlier one that was asked about, with the bills over it. A draft is a bill
     * that is being written.
     */
    private const string PERIODS = <<<'SQL'
        usual as (
            select connect_source_id as source_id, percentile_disc(0.9) within group (order by greatest(on_day - from_day, 0)) as days from fabric_bills
            where legal_entity_id = {c} and gone_at is null and state not in ('void', 'draft') and subscription_key is not null and from_day >= {today} - {back} group by 1 having count(*) >= {often}
        ), asked as (
            select s.connect_source_id as source_id, s.key, p.day, (s.to_at at time zone {zone})::date as until, s.price, case when s.reduction > 0 and (s.reduction_ends_at is null or (s.reduction_ends_at at time zone {zone})::date > p.day) then least(s.reduction, s.price) when s.reduction is not null then 0 end as reduction,
                s.currency, s.state = 'trial' or coalesce((s.trial_ends_at at time zone {zone})::date > p.day, false) as is_trial, s.is_tax_inside, s.state, s.said_state from fabric_subscriptions s cross join lateral (select (s.from_at at time zone {zone})::date as day) p
            where s.legal_entity_id = {c} and s.gone_at is null and s.state in ('trial', 'active', 'overdue', 'ending') and s.price > 0 and s.currency is not null and p.day between {from} and {today}
            union
            -- What held in a period that is over is known from when it was asked about, for a subscription tells of the one it is in.
            select s.connect_source_id, s.key, p.day, (k.evidence -> 'terms' ->> 'until')::date, coalesce((k.evidence -> 'terms' ->> 'price')::numeric, k.expected), (k.evidence -> 'terms' ->> 'reduction')::numeric,
                k.currency, k.reason = 'trial' or coalesce((k.evidence -> 'terms' ->> 'trial')::boolean, false) or coalesce((s.trial_ends_at at time zone {zone})::date > p.day, false), s.is_tax_inside, 'active', s.said_state from enterprise_leaks k join fabric_subscriptions s on s.connect_source_id = k.connect_source_id and s.key = k.about_key and s.legal_entity_id = {c} cross join lateral (select nullif(k.period, '')::date as day) p
            where k.legal_entity_id = {c} and k.kind in ('subscription_unbilled', 'billed_too_little') and k.state in ('open', 'explained') and k.on_day >= {from} and p.day is not null and p.day is distinct from (s.from_at at time zone {zone})::date
        ), held as (
            select a.*, a.price - coalesce(a.reduction, 0) as due, jsonb_build_object('trial', a.is_trial, 'price', a.price, 'reduction', a.reduction, 'until', a.until) as terms,
                b.bills, b.drafts, b.written_off, case when a.is_tax_inside is false then b.net else b.total end as billed, b.tax, b.credited, b.shortest, r.source_id is not null as is_read, r.until as read_until,
                (select max(g.grace) from leaks_agreed g where g.source_id = a.source_id) as grace, coalesce(u.days, {billed})::int as days, u.days is not null as is_usual
            from asked a left join leaks_reach r on r.dataset = 'bills' and r.source_id = a.source_id left join usual u on u.source_id = a.source_id
            cross join lateral (select count(*) filter (where b.state <> 'draft') as bills, count(*) filter (where b.state = 'draft') as drafts, bool_or(b.state = 'written_off') as written_off, sum(b.total) filter (where b.state <> 'draft') as total, sum(b.total - coalesce(b.tax, 0)) filter (where b.state <> 'draft') as net,
                    sum(b.tax) filter (where b.state <> 'draft') as tax, sum(b.given_back) filter (where b.state <> 'draft') as credited, min(b.to_day - b.from_day) as shortest
                from (select f.*, f.credit as given_back from fabric_bills f where f.legal_entity_id = {c}) b where b.connect_source_id = a.source_id and b.subscription_key = a.key and b.gone_at is null and b.state <> 'void' and b.currency = a.currency and (b.from_day between a.day - 1 and a.day + 1 or (b.from_day is null and b.on_day between a.day - 3 and coalesce(a.until, a.day + 27)))) b
        )
        SQL;

    private const string SUBSCRIPTIONS = 'with '.self::PERIODS.<<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, period, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select distinct on (h.source_id, h.key, h.day, h.currency) 'subscription_unbilled', 'subscription', 'source:' || h.source_id, h.source_id, h.key, h.day::text, h.currency, h.price, null, case when h.due > 0 then h.due else h.price end,
            case when h.is_trial then 'trial' when h.due <= 0 then 'credit' when h.is_read is not true or h.read_until is null then 'too_little_evidence' when h.drafts > 0 then 'timing' when h.day + h.grace >= {today} then 'grace' when h.day + h.days >= {today} then 'timing'
                when h.read_until < least(h.day + greatest(h.days, h.grace), {today} - 1) then 'too_little_evidence' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('terms', h.terms, 'said', h.said_state, 'state', h.state, 'grace', h.grace, 'reduction', nullif(h.price - h.due, 0), 'read_until', h.read_until, 'by', case when h.grace is not null then 'agreed' when h.is_usual then 'usual' else 'assumed' end)), h.day, h.day + greatest(h.days, h.grace)
        from held h where h.bills = 0 order by h.source_id, h.key, h.day, h.currency, h.until nulls last
        SQL;

    private const string BILLED_LESS = 'with '.self::PERIODS.<<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, period, currency, expected, observed, exposure, reason, evidence, on_day)
        select distinct on (h.source_id, h.key, h.day, h.currency) 'billed_too_little', 'subscription', 'source:' || h.source_id, h.source_id, h.key, h.day::text, h.currency, h.due, h.billed, h.due - h.billed,
            case when h.is_trial then 'trial' when h.written_off then 'written_off' when h.credited >= h.due - h.billed then 'credit' when h.is_tax_inside is null and abs(h.due - h.billed - h.tax) <= {coin} then 'tax' when h.reduction is null then 'too_little_evidence' when h.until is not null and h.shortest < h.until - h.day - 1 then 'timing'
                when h.read_until is null or h.read_until < least(h.day + greatest(h.days, h.grace), {today} - 1) then 'too_little_evidence' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('terms', h.terms, 'price', h.price, 'reduction', nullif(h.price - h.due, 0), 'bills', h.bills)), h.day
        from held h where h.bills > 0 and h.drafts = 0 and h.billed is not null and h.due - h.billed > {coin} order by h.source_id, h.key, h.day, h.currency, h.until nulls last
        SQL;

    /** Delivered with its day, and no invoice, in a shop whose orders have invoices, but too few of them for a case of the money to say what is usual. */
    private const string DELIVERED = <<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select 'service_uninvoiced', 'order', 'source:' || o.connect_source_id, o.connect_source_id, o.key, o.currency, o.total, null, o.total, case when r.amount >= o.total then 'credit' when d.done + {paid} >= {today} then 'timing' when w.until < least(d.done + {paid}, {today} - 1) then 'too_little_evidence' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('read_until', case when isfinite(w.until) then w.until end, 'said', o.state, 'delivered', d.done, 'returned', nullif(r.amount, 0), 'by', 'assumed')), o.on_day, d.done + {paid}
        from fabric_orders o cross join lateral (select (o.delivered_at at time zone {zone})::date as done) d
        join lateral (select min(coalesce(r.until, '-infinity')) as until from (select 'orders' as dataset, o.connect_source_id as source_id union select distinct 'bills', t.to_source_id from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_source_id = o.connect_source_id and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null and t.to_source_id is not null and t.from_day >= {today} - {back}) f
            left join leaks_reach r on r.dataset = f.dataset and r.source_id = f.source_id) w on true
        cross join lateral (select coalesce(sum(r.amount), 0) as amount from fabric_ties t join fabric_returns r on r.connect_source_id = t.to_source_id and r.key = t.to_key
            where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'return' and t.state = 'tied' and t.valid_to is null and r.gone_at is null and r.currency = o.currency and r.stage in ('approved', 'received', 'refunded')) r
        where o.legal_entity_id = {c} and o.on_day between {from} and {today} and o.gone_at is null and o.is_test is not true and o.state in ('delivered', 'completed') and o.delivered_at is not null and o.total > 0
            and exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_source_id = o.connect_source_id and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null)
            and not exists (select 1 from {its} join fabric_ties t on t.from_origin = its.origin and t.from_key = its.key where t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null)
            and not exists (select 1 from {its} join fabric_cases x on x.about_origin = its.origin and x.about_key in (its.key, 'day:' || o.on_day) where x.legal_entity_id = {c} and x.kind = 'order_invoice' and x.about_kind = 'order')
        SQL;

    /** More was taken off than the code allows, or after it ended. What the platform paid itself cost nothing. */
    private const string REDUCTIONS = <<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, currency, expected, observed, exposure, reason, evidence, on_day)
        select distinct on (o.id) 'reduction_over', 'order', 'source:' || o.connect_source_id, o.connect_source_id, o.key, o.currency, a.allowed, o.reduction, o.reduction - a.allowed, 'suspected',
            jsonb_strip_nulls(jsonb_build_object('code', p.code, 'way', p.kind, 'value', p.value, 'ended', case when p.ends_at < o.placed_at then p.ends_at::date end)), o.on_day
        from fabric_orders o join fabric_promotions p on p.connect_source_id = o.connect_source_id and p.legal_entity_id = {c} and lower(p.code) = lower(o.coupon) and p.gone_at is null and p.is_platform_paid is not true
        cross join lateral (select case when p.starts_at > o.placed_at or p.ends_at < o.placed_at then 0 when p.kind = 'percent' then (o.goods * p.value / 100)::numeric(26, 6) when p.kind = 'amount' and p.currency = o.currency then p.value end as allowed) a
        where o.legal_entity_id = {c} and o.on_day between {from} and {today} and o.gone_at is null and o.is_test is not true and o.state not in ('cancelled', 'failed', 'unknown') and o.reduction > 0 and a.allowed is not null and o.reduction - a.allowed > {coin}
        order by o.id, a.allowed desc
        SQL;

    /** What a payer took in a month next to what was agreed. Only payments whose fee is told are in it. */
    private const string COMMISSIONS = <<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, period, currency, expected, observed, exposure, reason, evidence, on_day)
        select 'commission_over', 'agreement', 'source:' || c.connect_source_id, c.connect_source_id, 'commission', to_char(c.on_day, 'YYYY-MM'), c.currency, sum((c.captured * g.percent / 100 + g.each)::numeric(26, 6)), sum(c.fee), sum(c.fee) - sum((c.captured * g.percent / 100 + g.each)::numeric(26, 6)), 'suspected',
            jsonb_build_object('percent', min(g.percent), 'payments', count(*), 'where', min(g.said)), date_trunc('month', min(c.on_day))::date
        from fabric_charges c join leaks_agreed g on g.source_id = c.connect_source_id and g.percent is not null and (g.currency is null or g.currency = c.currency) and c.on_day >= g.from_day and (g.until_day is null or c.on_day <= g.until_day)
        where c.legal_entity_id = {c} and c.on_day between date_trunc('month', {from})::date and {today} and c.gone_at is null and c.is_test is not true and c.state in ('captured', 'partly_captured') and c.captured > 0 and c.fee is not null
        group by c.connect_source_id, to_char(c.on_day, 'YYYY-MM'), c.currency having sum(c.fee) - sum((c.captured * g.percent / 100 + g.each)::numeric(26, 6)) > {coin}
        SQL;

    /** In the books: delivered in full by their own word, and still to be invoiced. One a shop tells of as well is asked about there. */
    private function booksThatWait(int $company, array $with): void
    {
        $books = CompanyAuthority::companiesBehind($company);

        if ($books === []) {
            return;
        }

        $waiting = [];

        foreach (DB::select(strtr(<<<'SQL'
            select s.odoo_connection_id as books, s.odoo_id, s.name, s.currency_code as currency, s.amount_total as total, s.delivery_status as said, s.date_order::date as day, s.date_order::date + {paid} as due, s.date_order::date + {paid} >= {today} as is_early, i.move_type, i.amount_total as invoiced
            from sales_orders s left join invoices i on i.odoo_connection_id = s.odoo_connection_id and i.invoice_origin = s.name and i.currency_code = s.currency_code and i.state = 'posted' and i.removed_at is null and i.move_type in ('out_invoice', 'out_refund')
            where s.company_id = any({books}) and s.date_order::date between {from} and {today} and s.removed_at is null and s.state in ('sale', 'done') and s.invoice_status = 'to invoice' and s.delivery_status = 'full' and s.is_subscription is not true and s.currency_code is not null and s.amount_total > 0
                and not exists (select 1 from fabric_entity_links l join fabric_entity_links m on m.fabric_entity_id = l.fabric_entity_id and m.connect_source_id is not null and m.state = 'linked' and m.valid_to is null where l.legal_entity_id = {c} and l.kind = 'order' and l.origin = 'odoo:' || s.odoo_connection_id and l.key = s.odoo_id::text and l.state = 'linked' and l.valid_to is null)
            order by s.odoo_connection_id, s.odoo_id
            SQL, ['{books}' => 'array['.implode(',', array_map(intval(...), $books)).']::bigint[]'] + $with)) as $row) {
            $order = $waiting["{$row->books}:{$row->odoo_id}"] ??= (object) ['its' => $row, 'invoiced' => '0'];
            $order->invoiced = $row->invoiced === null ? $order->invoiced : ($row->move_type === 'out_refund' ? bcsub($order->invoiced, $row->invoiced, 6) : bcadd($order->invoiced, $row->invoiced, 6));
        }

        foreach (array_chunk($waiting, 500) as $some) {
            $found = [];

            foreach ($some as $order) {
                $its = $order->its;
                $missing = bcsub((string) $its->total, $order->invoiced, 6);
                $isPart = bccomp($order->invoiced, '0', 6) !== 0;
                bccomp($missing, self::COIN, 6) === 1 && $found[] = [
                    'kind' => 'service_uninvoiced', 'about_kind' => 'order', 'about_origin' => 'odoo:'.$its->books, 'about_key' => (string) $its->odoo_id, 'currency' => $its->currency, 'expected' => $its->total, 'observed' => $isPart ? $order->invoiced : null, 'exposure' => $missing,
                    'reason' => $its->is_early ? 'timing' : 'suspected', 'evidence' => json_encode(['said' => $its->said, 'number' => $its->name] + ($isPart ? ['invoiced' => $order->invoiced] : []) + ['by' => 'assumed'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), 'on_day' => $its->day, 'due_on' => $its->due,
                ];
            }

            DB::table('leaks_found')->insertOrIgnore($found);
        }
    }

    private function creditsOwed(int $company, string $today): void
    {
        foreach ($this->promised->credits($company) as $one) {
            $missing = bcsub($one['amount'], $one['credited'], 6);
            // Where no day was agreed it is given as long as a bill.
            $due = $one['due_on'] ?? CarbonImmutable::parse($one['on_day'])->addDays(self::DAYS_UNTIL_PAID)->toDateString();
            bccomp($missing, '0', 6) === 1 && DB::insert("insert into leaks_found (kind, about_kind, about_origin, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on) values ('credit_missing', 'agreement', 'agreement', ?, ?, ?, nullif(?::numeric, 0), ?, ?, jsonb_build_object('where', ?::text), ?, ?) on conflict do nothing",
                [$one['key'], $one['currency'], $one['amount'], $one['credited'], $missing, $due >= $today ? 'timing' : 'suspected', $one['where'], $one['on_day'], $due]);
        }
    }
}
