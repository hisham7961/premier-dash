<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Assurance;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Enterprise\Contracts\WhatWasPromisedUs;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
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

    public function __construct(private SaysHowFarItIsRead $read, private WhatWasPromisedUs $promised) {}

    /** Inside a transaction. */
    public function find(int $company, string $today, string $from, string $zone): void
    {
        $this->tables($company);
        $with = ['{c}' => (string) $company, '{today}' => DB::escape($today).'::date', '{from}' => DB::escape($from).'::date', '{zone}' => DB::escape($zone), '{paid}' => (string) self::DAYS_UNTIL_PAID, '{billed}' => (string) self::DAYS_UNTIL_BILLED, '{often}' => (string) self::SEEN_OFTEN, '{back}' => (string) self::LOOKS_BACK, '{coin}' => self::COIN];

        foreach ([self::ORDERS, self::BILLS, self::SUBSCRIPTIONS, self::BILLED_LESS, self::DELIVERED, self::REDUCTIONS, self::COMMISSIONS] as $question) {
            DB::statement(strtr($question, $with));
        }

        $this->booksThatWait($company, $with);
        $this->creditsOwed($company, $today);
    }

    /** What came in of those that were suspected and are not found any more: paid, and not only billed. */
    public function came(int $company): void
    {
        DB::statement('create temporary table leaks_books (id bigint primary key, amount numeric(20, 6) not null) on commit drop');
        $paid = [];

        foreach (DB::select(<<<'SQL'
            select k.id, i.amount_total - i.amount_residual as paid
            from enterprise_leaks k join sales_orders s on 'odoo:' || s.odoo_connection_id = k.about_origin and s.odoo_id::text = k.about_key
            join invoices i on i.odoo_connection_id = s.odoo_connection_id and i.invoice_origin = s.name and i.currency_code = k.currency and i.state = 'posted' and i.removed_at is null and i.move_type = 'out_invoice'
            where k.legal_entity_id = ? and k.kind = 'service_uninvoiced' and k.connect_source_id is null and k.suspected is not null and k.state <> 'accepted'
            SQL, [$company]) as $row) {
            $paid[$row->id] = bcadd($paid[$row->id] ?? '0', (string) $row->paid, 6);
        }

        foreach ($paid as $id => $amount) {
            DB::insert('insert into leaks_books values (?, ?)', [$id, $amount]);
        }

        DB::statement(strtr(self::CAME, ['{c}' => (string) $company]));
    }

    private function tables(int $company): void
    {
        DB::statement('drop table if exists pg_temp.leaks_found, pg_temp.leaks_reach, pg_temp.leaks_agreed, pg_temp.leaks_came, pg_temp.leaks_books');
        DB::statement("create temporary table leaks_found (kind varchar(24) not null, about_kind varchar(12) not null, about_origin varchar(28) not null, source_id bigint, about_key varchar(200) not null, period varchar(10) not null default '', currency char(3) not null,
            expected numeric(20, 6) not null, observed numeric(20, 6), exposure numeric(20, 6) not null, reason varchar(20) not null, evidence jsonb not null default '{}', on_day date not null, due_on date, primary key (kind, about_origin, about_kind, about_key, period, currency)) on commit drop");
        DB::statement('create temporary table leaks_reach (source_id bigint primary key, until date) on commit drop');
        DB::statement('create temporary table leaks_agreed (source_id bigint not null, grace integer, percent numeric, each numeric, from_day date, until_day date, said text) on commit drop');

        foreach ($this->read->of([$company], 'bills') as $one) {
            $one->company === $company && DB::insert('insert into leaks_reach values (?, ?) on conflict do nothing', [$one->source, $one->isNothingYet() ? null : $one->to]);
        }

        foreach ($this->promised->graceDays($company) as $source => $days) {
            DB::insert('insert into leaks_agreed (source_id, grace) values (?, ?)', [$source, $days]);
        }

        foreach ($this->promised->commissions($company) as $one) {
            DB::insert('insert into leaks_agreed (source_id, percent, each, from_day, until_day, said) values (?, ?, ?, ?, ?, ?)', [$one['source'], $one['percent'], $one['each'], $one['from'], $one['until'], $one['where']]);
        }
    }

    /** Delivered, and the shop itself says that nobody paid. What a carrier holds, what a payment was tied to and what a bill says is told there. */
    private const string ORDERS = <<<'SQL'
        with usual as (
            select from_source_id as source_id, percentile_disc(0.9) within group (order by greatest(to_day - from_day, 0)) as days from fabric_ties
            where legal_entity_id = {c} and from_kind = 'order' and to_kind = 'charge' and state = 'tied' and valid_to is null and from_day >= {today} - {back} group by 1 having count(*) >= {often}
        )
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select 'order_unpaid', 'order', 'source:' || o.connect_source_id, o.connect_source_id, o.key, o.currency, e.expected, null, e.expected,
            case when r.amount >= o.total then 'credit' when o.payment_state = 'unknown' or o.pay_way = 'cod' then 'too_little_evidence' when b.due >= {today} then 'grace' when d.due >= {today} then 'timing' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('said', o.payment_state, 'way', o.pay_way, 'delivered', d.done, 'returned', nullif(r.amount, 0), 'by', case when b.due is not null then 'invoice' when u.days is not null then 'usual' else 'assumed' end)), o.on_day, d.due
        from fabric_orders o left join usual u on u.source_id = o.connect_source_id
        cross join lateral (select coalesce(sum(r.amount), 0) as amount from fabric_ties t join fabric_returns r on r.connect_source_id = t.to_source_id and r.key = t.to_key
            where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'return' and t.state = 'tied' and t.valid_to is null and r.gone_at is null and r.currency = o.currency and r.stage in ('approved', 'received', 'refunded')) r
        cross join lateral (select case when r.amount >= o.total then o.total else o.total - r.amount end as expected) e
        -- The invoice of the books says by when it was to be paid.
        cross join lateral (select max(i.invoice_date_due) as due, bool_or(i.payment_state in ('paid', 'in_payment', 'reversed')) as is_paid from fabric_ties t join invoices i on 'odoo:' || i.odoo_connection_id = t.to_origin and i.odoo_id::text = t.to_key and i.removed_at is null
            where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'invoice' and t.to_source_id is null and t.state = 'tied' and t.valid_to is null) b
        cross join lateral (select coalesce((o.delivered_at at time zone {zone})::date, o.on_day) as done) f
        cross join lateral (select f.done, coalesce(b.due, f.done + coalesce(u.days, {paid})::int) as due) d
        where o.legal_entity_id = {c} and o.on_day between {from} and {today} and o.gone_at is null and o.is_test is not true and o.state in ('delivered', 'completed') and o.payment_state in ('unpaid', 'failed', 'authorised', 'unknown') and o.total > 0 and b.is_paid is not true
            and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.state = 'tied' and t.valid_to is null
                and (t.to_kind = 'charge' or (t.to_kind = 'invoice' and t.to_source_id is not null) or (t.to_kind = 'parcel' and exists (select 1 from fabric_parcels p where p.connect_source_id = t.to_source_id and p.key = t.to_key and p.cod_amount > 0))))
            and not exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'invoice_payment' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key = o.key)
            -- One sale that two shops tell of is paid once.
            and not exists (select 1 from fabric_entity_links l join fabric_entity_links m on m.fabric_entity_id = l.fabric_entity_id and m.id <> l.id and m.state = 'linked' and m.valid_to is null join fabric_orders s on s.connect_source_id = m.connect_source_id and s.key = m.key
                where l.legal_entity_id = {c} and l.kind = 'order' and l.origin = 'source:' || o.connect_source_id and l.key = o.key and l.state = 'linked' and l.valid_to is null and s.payment_state in ('paid', 'partly_paid', 'refunded', 'partly_refunded'))
        SQL;

    /** Billed, and not paid by the day the bill itself names. */
    private const string BILLS = <<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select 'bill_unpaid', 'invoice', 'source:' || i.connect_source_id, i.connect_source_id, i.key, i.currency, i.total, nullif(coalesce(i.paid, 0), 0), e.missing,
            case when i.state = 'written_off' then 'written_off' when coalesce(i.credit, 0) >= i.total - coalesce(i.paid, 0) then 'credit' when i.due_on >= {today} then 'grace' when i.due_on is null and i.on_day + {paid} >= {today} then 'timing' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('said', i.state, 'credited', nullif(i.credit, 0), 'by', case when i.due_on is null then 'assumed' else 'invoice' end)), i.on_day, coalesce(i.due_on, i.on_day + {paid})
        from fabric_bills i cross join lateral (select case when i.total - coalesce(i.paid, 0) - coalesce(i.credit, 0) > 0 then i.total - coalesce(i.paid, 0) - coalesce(i.credit, 0) else i.total - coalesce(i.paid, 0) end as missing) e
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
            select s.connect_source_id as source_id, s.key, (s.from_at at time zone {zone})::date as day, (s.to_at at time zone {zone})::date as until, s.price, s.reduction, s.reduction_ends_at, s.currency, s.trial_ends_at, s.is_tax_inside, s.state, s.said_state from fabric_subscriptions s
            where s.legal_entity_id = {c} and s.gone_at is null and s.state in ('trial', 'active', 'overdue', 'ending') and s.price > 0 and s.currency is not null and (s.from_at at time zone {zone})::date between {from} and {today}
            union
            select s.connect_source_id, s.key, k.period::date, null, k.expected, 0, null, k.currency, null, s.is_tax_inside, 'active', s.said_state from enterprise_leaks k join fabric_subscriptions s on s.connect_source_id = k.connect_source_id and s.key = k.about_key and s.legal_entity_id = {c}
            where k.legal_entity_id = {c} and k.kind in ('subscription_unbilled', 'billed_too_little') and k.state in ('open', 'explained') and k.on_day >= {from} and k.period <> '' and k.period <> coalesce((s.from_at at time zone {zone})::date::text, '')
        ), held as (
            select a.*, a.price - case when a.reduction > 0 and (a.reduction_ends_at is null or (a.reduction_ends_at at time zone {zone})::date > a.day) then least(a.reduction, a.price) else 0 end as due,
                b.bills, b.drafts, b.written_off, case when a.is_tax_inside is false then b.net else b.total end as billed, b.tax, b.credited, b.shortest, r.source_id is not null as is_read, r.until as read_until,
                (select max(g.grace) from leaks_agreed g where g.source_id = a.source_id) as grace, coalesce(u.days, {billed})::int as days, u.days is not null as is_usual
            from asked a left join leaks_reach r on r.source_id = a.source_id left join usual u on u.source_id = a.source_id
            cross join lateral (select count(*) filter (where b.state <> 'draft') as bills, count(*) filter (where b.state = 'draft') as drafts, bool_or(b.state = 'written_off') as written_off, sum(b.total) filter (where b.state <> 'draft') as total, sum(b.total - coalesce(b.tax, 0)) filter (where b.state <> 'draft') as net,
                    sum(b.tax) filter (where b.state <> 'draft') as tax, sum(b.given_back) filter (where b.state <> 'draft') as credited, min(b.to_day - b.from_day) as shortest
                from (select f.*, f.credit as given_back from fabric_bills f where f.legal_entity_id = {c}) b where b.connect_source_id = a.source_id and b.subscription_key = a.key and b.gone_at is null and b.state <> 'void' and b.currency = a.currency and (b.from_day between a.day - 1 and a.day + 1 or (b.from_day is null and b.on_day between a.day - 3 and coalesce(a.until, a.day + 27)))) b
        )
        SQL;

    private const string SUBSCRIPTIONS = 'with '.self::PERIODS.<<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, period, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select distinct on (h.source_id, h.key, h.day, h.currency) 'subscription_unbilled', 'subscription', 'source:' || h.source_id, h.source_id, h.key, h.day::text, h.currency, h.price, null, case when h.due > 0 then h.due else h.price end,
            case when h.state = 'trial' or (h.trial_ends_at at time zone {zone})::date > h.day then 'trial' when h.due <= 0 then 'credit' when h.is_read is not true or h.read_until is null then 'too_little_evidence' when h.drafts > 0 then 'timing' when h.day + h.grace >= {today} then 'grace' when h.day + h.days >= {today} then 'timing'
                when h.read_until < least(h.day + greatest(h.days, h.grace), {today} - 1) then 'too_little_evidence' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('said', h.said_state, 'state', h.state, 'grace', h.grace, 'reduction', nullif(h.price - h.due, 0), 'read_until', h.read_until, 'by', case when h.grace is not null then 'agreed' when h.is_usual then 'usual' else 'assumed' end)), h.day, h.day + greatest(h.days, h.grace)
        from held h where h.bills = 0 order by h.source_id, h.key, h.day, h.currency, h.until nulls last
        SQL;

    private const string BILLED_LESS = 'with '.self::PERIODS.<<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, period, currency, expected, observed, exposure, reason, evidence, on_day)
        select distinct on (h.source_id, h.key, h.day, h.currency) 'billed_too_little', 'subscription', 'source:' || h.source_id, h.source_id, h.key, h.day::text, h.currency, h.due, h.billed, h.due - h.billed,
            case when h.written_off then 'written_off' when h.credited >= h.due - h.billed then 'credit' when h.is_tax_inside is null and abs(h.due - h.billed - h.tax) <= {coin} then 'tax' when h.reduction is null then 'too_little_evidence' when h.until is not null and h.shortest < h.until - h.day - 1 then 'timing' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('price', h.price, 'reduction', nullif(h.price - h.due, 0), 'bills', h.bills)), h.day
        from held h where h.bills > 0 and h.drafts = 0 and h.billed is not null and h.due - h.billed > {coin} order by h.source_id, h.key, h.day, h.currency, h.until nulls last
        SQL;

    /** Delivered with its day, and no invoice, in a shop whose orders have invoices, but too few of them for a case of the money to say what is usual. */
    private const string DELIVERED = <<<'SQL'
        insert into leaks_found (kind, about_kind, about_origin, source_id, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on)
        select 'service_uninvoiced', 'order', 'source:' || o.connect_source_id, o.connect_source_id, o.key, o.currency, o.total, null, o.total, case when r.amount >= o.total then 'credit' when d.done + {paid} >= {today} then 'timing' else 'suspected' end,
            jsonb_strip_nulls(jsonb_build_object('said', o.state, 'delivered', d.done, 'returned', nullif(r.amount, 0), 'by', 'assumed')), o.on_day, d.done + {paid}
        from fabric_orders o cross join lateral (select (o.delivered_at at time zone {zone})::date as done) d
        cross join lateral (select coalesce(sum(r.amount), 0) as amount from fabric_ties t join fabric_returns r on r.connect_source_id = t.to_source_id and r.key = t.to_key
            where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'return' and t.state = 'tied' and t.valid_to is null and r.gone_at is null and r.currency = o.currency and r.stage in ('approved', 'received', 'refunded')) r
        where o.legal_entity_id = {c} and o.on_day between {from} and {today} and o.gone_at is null and o.is_test is not true and o.state in ('delivered', 'completed') and o.delivered_at is not null and o.total > 0
            and exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_source_id = o.connect_source_id and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null)
            and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and t.to_kind = 'invoice' and t.state = 'tied' and t.valid_to is null)
            and not exists (select 1 from fabric_cases x where x.legal_entity_id = {c} and x.kind = 'order_invoice' and x.about_kind = 'order' and x.about_origin = 'source:' || o.connect_source_id and x.about_key in (o.key, 'day:' || o.on_day))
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
        from fabric_charges c join leaks_agreed g on g.source_id = c.connect_source_id and g.percent is not null and c.on_day >= g.from_day and (g.until_day is null or c.on_day <= g.until_day)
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
            bccomp($missing, '0', 6) === 1 && DB::insert("insert into leaks_found (kind, about_kind, about_origin, about_key, currency, expected, observed, exposure, reason, evidence, on_day, due_on) values ('credit_missing', 'agreement', 'agreement', ?, ?, ?, nullif(?::numeric, 0), ?, ?, jsonb_build_object('where', ?::text), ?, ?) on conflict do nothing",
                [$one['key'], $one['currency'], $one['amount'], $one['credited'], $missing, $one['due_on'] !== null && $one['due_on'] >= $today ? 'timing' : 'suspected', $one['where'], $one['on_day'], $one['due_on']]);
        }
    }

    private const string CAME = <<<'SQL'
        create temporary table leaks_came on commit drop as
        select k.id, least(k.suspected, greatest(0, case k.kind
            when 'order_unpaid' then coalesce((select sum(c.captured) from fabric_ties t join fabric_charges c on c.connect_source_id = t.to_source_id and c.key = t.to_key and c.gone_at is null and c.currency = k.currency and c.state in ('captured', 'partly_captured')
                where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = k.about_origin and t.from_key = k.about_key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null), (select o.total from fabric_orders o where o.connect_source_id = k.connect_source_id and o.key = k.about_key and o.gone_at is null and o.payment_state = 'paid'))
            when 'bill_unpaid' then (select case when b.state = 'paid' then b.total else b.paid end - (k.expected - k.suspected) from fabric_bills b where b.connect_source_id = k.connect_source_id and b.key = k.about_key and b.gone_at is null)
            when 'subscription_unbilled' then paid.amount
            when 'billed_too_little' then paid.amount - (k.expected - k.suspected)
            when 'service_uninvoiced' then coalesce(books.amount - (k.expected - k.suspected), (select sum(c.captured) from fabric_ties t join fabric_charges c on c.connect_source_id = t.to_source_id and c.key = t.to_key and c.gone_at is null and c.currency = k.currency and c.state in ('captured', 'partly_captured')
                where t.legal_entity_id = {c} and t.from_kind = 'order' and t.from_origin = k.about_origin and t.from_key = k.about_key and t.to_kind = 'charge' and t.state = 'tied' and t.valid_to is null and c.captured_at > k.suspected_at))
        end)) as amount
        from enterprise_leaks k
        left join lateral (select sum(case when b.state = 'paid' then b.total else coalesce(b.paid, 0) end) as amount from fabric_bills b where k.about_kind = 'subscription' and b.legal_entity_id = {c} and b.connect_source_id = k.connect_source_id and b.subscription_key = k.about_key and b.gone_at is null and b.state <> 'void' and b.currency = k.currency and k.period <> '' and b.from_day between k.period::date - 1 and k.period::date + 1) paid on true
        left join leaks_books books on books.id = k.id
        where k.legal_entity_id = {c} and k.suspected is not null and k.state <> 'accepted'
        SQL;
}
