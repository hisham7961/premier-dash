<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Fabric\Contracts\Span;
use App\Models\FabricMovement;
use Illuminate\Support\Facades\DB;

/**
 * Which facts of one company belong to one another, found out for the facts of some days and whatever hangs on them,
 * into {@see self::TABLE}.
 *
 * What one side names of the other comes first, then what a payout lists, then the reference of a payout in the words of
 * the bank. An amount, a currency and a day that fit are a question, and only where nothing else fits either side. A
 * number that several carry decides nothing. Everything is asked inside one company.
 */
final class WhatFollows
{
    public const TABLE = 'ties_found';

    /** Whose ties are looked at again as a whole: each kind of fact that names others, by its number. */
    public const UNITS = 'ties_units';

    /** The version of each rule. */
    public const VERSIONS = [
        'names_it' => 1, 'named_by_it' => 1, 'carries_its_number' => 1, 'one_of_several' => 1, 'same_sale_in_the_books' => 1, 'credits_the_invoice' => 1, 'matched_in_the_books' => 1,
        'payout_lists_it' => 1, 'names_the_payout' => 1, 'reference_in_the_bank' => 1, 'reference_amount_and_day' => 1, 'same_amount_and_day' => 1, 'by_hand' => 1,
    ];

    /** A reference shorter than this stands in every other text. */
    private const SHORTEST_REFERENCE = 5;

    /** Days after it was sent that money may still arrive, and days either way in which an order is looked for by the number it names. */
    private const DAYS_TO_ARRIVE = 60;

    private const DAYS_AROUND = 120;

    /** So many days before an order something that only carries its number may lie; after it as many as an order is looked for. */
    private const DAYS_BEFORE = 10;

    /** A reference of figures alone that is shorter than this stands in other texts too: a flat, a cheque, a part of a number. */
    private const FIGURES_THAT_SAY_LITTLE = 8;

    /** Days between a payout and a movement, or an order and a payment, that nothing but their amount connects. */
    private const DAYS_BY_AMOUNT = 10;

    /** @var array<string, string> */
    private array $with = [];

    /**
     * @param  list<int>  $books  the companies of the mirror behind it
     * @param  list<int>  $sources  every source it was ever given
     */
    public function find(int $company, array $books, array $sources, Span $days): void
    {
        $this->with = [
            '{c}' => (string) $company, '{books}' => "'{".implode(',', $books)."}'::bigint[]", '{sources}' => "'{".implode(',', $sources)."}'::bigint[]",
            '{a}' => "'".$days->from->toDateString()."'::date", '{b}' => "'".$days->to->toDateString()."'::date",
            '{before}' => (string) self::DAYS_BEFORE, '{around}' => (string) self::DAYS_AROUND, '{arrive}' => (string) self::DAYS_TO_ARRIVE, '{near}' => (string) self::DAYS_BY_AMOUNT,
        ];
        $this->tables();
        $this->units($books !== []);

        foreach (['charge' => ['charges', 'payment'], 'parcel' => ['parcels', 'parcel'], 'return' => ['returns', null]] as $kind => [$dataset, $ref]) {
            $this->ofAnOrder($kind, $dataset, $ref);
        }

        foreach (['refund' => 'refunds', 'dispute' => 'disputes'] as $kind => $dataset) {
            $this->ofACharge($kind, $dataset);
            $this->ofAnOrder($kind, $dataset, null, "and not exists (select 1 from ties_found t where t.unit = '{$kind}' and t.to_source_id = n.connect_source_id and t.to_key = n.key and t.state = 'tied')");
        }

        $this->invoicesOfCharges($books !== []);
        $this->freights($books !== []);

        if ($books !== []) {
            $this->invoicesOfOrders();
            $this->paymentsInTheBooks();
        }

        $this->whatAPayoutLists();
        $this->payoutsAtTheBank($company);
        RateOfTheDay::confirm($company);
        $this->byAmountAndDay($books !== []);
    }

    private function tables(): void
    {
        DB::statement('drop table if exists pg_temp.ties_found, pg_temp.ties_units');
        DB::statement('create temporary table ties_units (unit varchar(12) not null, id bigint not null, origin varchar(28), key varchar(200), primary key (unit, id)) on commit drop');
        DB::statement(<<<'SQL'
            create temporary table ties_found (
                unit varchar(12) not null, from_kind varchar(10) not null, from_source_id bigint, from_origin varchar(28) not null, from_key varchar(200) not null, from_day date not null,
                to_kind varchar(10) not null, to_source_id bigint, to_origin varchar(28) not null, to_key varchar(200) not null, to_day date not null,
                how varchar(14) not null, rule varchar(40) not null, amount numeric(20, 6), currency char(3), to_amount numeric(20, 6), to_currency char(3), rate numeric(24, 12), rate_on date,
                state varchar(8) not null, evidence jsonb not null default '[]', against jsonb not null default '[]',
                -- The rate is only what the two amounts say of one another.
                is_implied boolean not null default false,
                primary key (from_kind, from_origin, from_key, to_kind, to_origin, to_key)
            ) on commit drop
            SQL);
    }

    /** What is looked at again: the facts of these days, and those that name one of these days or are named by it. */
    private function units(bool $hasBooks): void
    {
        $number = self::plain('o.number');

        foreach (['charge' => ['charges', true, 'payment'], 'parcel' => ['parcels', true, 'parcel'], 'return' => ['returns', false, null], 'refund' => ['refunds', false, null], 'dispute' => ['disputes', false, null]] as $unit => [$dataset, $hasNumber, $ref]) {
            $also = "union select n.id from fabric_orders o join fabric_{$dataset} n on n.legal_entity_id = {c} and n.order_key = o.key where o.legal_entity_id = {c} and o.on_day between {a} and {b}";

            if ($hasNumber) {
                $also .= " union select n.id from fabric_orders o join fabric_{$dataset} n on n.legal_entity_id = {c} and ".self::plain('n.order_number')." = {$number} where o.legal_entity_id = {c} and o.on_day between {a} and {b} and o.number is not null";
            }

            if ($ref !== null) {
                $also .= " union select n.id from fabric_orders o join fabric_{$dataset} n on n.connect_source_id = any({sources}) and n.key = o.refs ->> '{$ref}' where o.legal_entity_id = {c} and o.on_day between {a} and {b} and o.refs ->> '{$ref}' is not null";
            }

            if (in_array($unit, ['refund', 'dispute'], true)) {
                $also .= " union select n.id from fabric_charges o join fabric_{$dataset} n on n.legal_entity_id = {c} and n.charge_key = o.key where o.legal_entity_id = {c} and o.on_day between {a} and {b}";
            }

            $this->put("insert into ties_units (unit, id) select '{$unit}', id from (select id from fabric_{$dataset} where legal_entity_id = {c} and on_day between {a} and {b} {$also}) of_them");
        }

        $this->put("insert into ties_units (unit, id) select distinct 'charge', c.id from fabric_bills i join fabric_charges c on c.legal_entity_id = {c} and c.invoice_number = i.number where i.legal_entity_id = {c} and i.on_day between {a} and {b} on conflict do nothing");
        $this->put(<<<'SQL'
            insert into ties_units (unit, id) select 'payout', p.id from (
                select p.id from fabric_payouts p where p.legal_entity_id = {c} and p.on_day between {a} and {b}
                union select p.id from fabric_charges c join fabric_payouts p on p.connect_source_id = c.connect_source_id and p.key = c.payout_key where c.legal_entity_id = {c} and c.on_day between {a} and {b}
                union select p.id from fabric_parcels c join fabric_payouts p on p.connect_source_id = c.connect_source_id and p.key = c.cod_payout_key where c.legal_entity_id = {c} and c.on_day between {a} and {b}
                union select i.parent_id from fabric_charges c join fabric_payout_items i on i.legal_entity_id = {c} and i.for_key = c.key where c.legal_entity_id = {c} and c.on_day between {a} and {b}
                union select i.parent_id from fabric_refunds c join fabric_payout_items i on i.legal_entity_id = {c} and i.for_key = c.key where c.legal_entity_id = {c} and c.on_day between {a} and {b}
                union select i.parent_id from fabric_disputes c join fabric_payout_items i on i.legal_entity_id = {c} and i.for_key = c.key where c.legal_entity_id = {c} and c.on_day between {a} and {b}
                union select i.parent_id from fabric_parcels c join fabric_payout_items i on i.legal_entity_id = {c} and i.for_key = c.key where c.legal_entity_id = {c} and c.on_day between {a} and {b}
                union select i.parent_id from fabric_orders c join fabric_payout_items i on i.legal_entity_id = {c} and i.for_key in (c.key, c.number) where c.legal_entity_id = {c} and c.on_day between {a} and {b}
                union select i.parent_id from fabric_orders c join fabric_payout_items i on i.legal_entity_id = {c} and i.order_number = c.number where c.legal_entity_id = {c} and c.on_day between {a} and {b}
            ) p
            SQL);
        // A movement may have come long after what it pays.
        $this->put("insert into ties_units (unit, id) select 'at_the_bank', p.id from fabric_payouts p where p.legal_entity_id = {c} and p.on_day between {a} - {arrive} and {b} + {near}");
        $this->put('insert into ties_units (unit, id) select distinct \'freight\', f.id from fabric_freights f where f.legal_entity_id = {c} and (f.on_day between {a} and {b} or exists (select 1 from fabric_freight_lines l join fabric_supplies s on s.legal_entity_id = {c} and s.key = l.supply_key and s.on_day between {a} and {b} where l.parent_id = f.id))');
        $this->put('insert into ties_units (unit, id) select \'order\', id from fabric_orders where legal_entity_id = {c} and on_day between {a} and {b}');

        if ($hasBooks) {
            $this->put('insert into ties_units (unit, id) select distinct \'charge\', c.id from invoices i join fabric_charges c on c.legal_entity_id = {c} and c.invoice_number = i.name where i.company_id = any({books}) and i.date between {a} and {b} on conflict do nothing');
            $this->put(<<<'SQL'
                with named as (select distinct i.odoo_connection_id, i.company_id, btrim(one) as number from invoices i, regexp_split_to_table(coalesce(i.invoice_origin, '') || ',' || coalesce(i.ref, '') || ',' || coalesce(i.name, ''), ',') one where i.company_id = any({books}) and i.date between {a} and {b} and btrim(one) <> '')
                insert into ties_units (unit, id) select 'order', o.id from (
                    select o.id from named n join fabric_orders o on o.legal_entity_id = {c} and lower(btrim(o.number, ' #')) = lower(btrim(n.number, ' #'))
                    union select o.id from named n join sales_orders s on s.name = n.number and s.company_id = n.company_id
                        join fabric_entity_links l on l.legal_entity_id = {c} and l.kind = 'order' and l.origin = 'odoo:' || s.odoo_connection_id and l.key = s.odoo_id::text and l.state = 'linked' and l.valid_to is null
                        join fabric_entity_links m on m.fabric_entity_id = l.fabric_entity_id and m.state = 'linked' and m.valid_to is null and m.connect_source_id is not null
                        join fabric_orders o on o.connect_source_id = m.connect_source_id and o.key = m.key and o.legal_entity_id = {c}
                    union select o.id from fabric_ties t join invoices i on t.to_origin = 'odoo:' || i.odoo_connection_id and t.to_key = i.odoo_id::text and i.company_id = any({books}) and i.date between {a} and {b}
                        join fabric_orders o on o.connect_source_id = t.from_source_id and o.key = t.from_key where t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'invoice' and t.valid_to is null
                    union select o.id from fabric_orders o where o.legal_entity_id = {c} and o.on_day between {a} - {around} and {b} + {around} and o.refs ->> 'invoice' in (select number from named)
                ) o on conflict do nothing
                SQL);
        }

        foreach (['charge' => 'charges', 'parcel' => 'parcels', 'return' => 'returns', 'refund' => 'refunds', 'dispute' => 'disputes', 'payout' => 'payouts', 'at_the_bank' => 'payouts', 'freight' => 'freights', 'order' => 'orders'] as $unit => $dataset) {
            $this->put("update ties_units u set origin = 'source:' || f.connect_source_id, key = f.key from fabric_{$dataset} f where u.unit = '{$unit}' and f.id = u.id");
        }

        DB::statement('create index on ties_units (unit, origin, key)');
        DB::statement('analyze ties_units');
    }

    /**
     * What names an order: by its key in the same source, or is named by it, or carries the number people call it by, in
     * the same source first and then anywhere in the company. Two orders that are one sale are one answer. Where several
     * stand under the number nothing is decided, and only one that also fits by amount, currency and day is asked about.
     * A number that another source gave says nothing alone: where the amount, as a whole or a part, the currency or the
     * days do not go with it, it is a question.
     */
    private function ofAnOrder(string $kind, string $dataset, ?string $ref, string $unless = ''): void
    {
        [$amount, $day] = match ($kind) {
            'charge' => ['coalesce(nullif(n.captured, 0), n.amount)', 'on_day'],
            'parcel' => ['n.cod_amount', 'on_day'],
            default => ['n.amount', 'on_day'],
        };
        $currency = $kind === 'parcel' ? 'n.cod_currency' : 'n.currency';
        $named = in_array($kind, ['charge', 'parcel'], true) ? 'coalesce(n.order_number, n.order_key)' : 'n.order_key';
        $noTest = $kind === 'charge' ? 'and n.is_test is not true' : '';
        $byRef = $ref === null ? '' : "union all select n.id, o.id, 2, 'named_by_it' from ties_named n join fabric_orders o on o.legal_entity_id = {c} and o.refs ->> '{$ref}' = n.key and o.on_day between {a} - {around} and {b} + {around} where o.gone_at is null and o.is_test is not true";
        $number = self::plain('o.number');

        // Kept beside one another as tables that are counted: of a hundred thousand the planner would otherwise think one.
        DB::statement('drop table if exists pg_temp.ties_named, pg_temp.ties_could');
        $this->put(<<<SQL
            create temporary table ties_named on commit drop as
                select n.id, n.connect_source_id, n.key, n.{$day} as day, {$amount} as amount, {$currency} as currency, n.order_key, {$named} as said, lower(btrim({$named}, ' #')) as number
                from ties_units u join fabric_{$dataset} n on n.id = u.id where u.unit = '{$kind}' and n.gone_at is null {$noTest} {$unless}
            SQL);
        DB::statement('analyze ties_named');
        $this->put(<<<SQL
            create temporary table ties_could on commit drop as
            with could (n_id, o_id, tier, rule) as (
                select n.id, o.id, 1, 'names_it' from ties_named n join fabric_orders o on o.connect_source_id = n.connect_source_id and o.key = n.order_key where o.legal_entity_id = {c} and o.gone_at is null and o.is_test is not true
                {$byRef}
                union all select n.id, o.id, 3, 'carries_its_number' from ties_named n join fabric_orders o on o.legal_entity_id = {c} and {$number} = n.number where o.connect_source_id = n.connect_source_id and o.gone_at is null and o.is_test is not true and o.number is not null
                union all select n.id, o.id, 4, 'carries_its_number' from ties_named n join fabric_orders o on o.legal_entity_id = {c} and {$number} = n.number where o.connect_source_id <> n.connect_source_id and o.gone_at is null and o.is_test is not true and o.number is not null
                union all select n.id, o.id, 4, 'names_it' from ties_named n join fabric_orders o on o.connect_source_id = any({sources}) and o.key = n.order_key where o.legal_entity_id = {c} and o.connect_source_id <> n.connect_source_id and o.gone_at is null and o.is_test is not true
            )
            select distinct on (n_id, o_id) n_id, o_id, rule, tier from (select could.*, min(tier) over (partition by n_id) as first from could) c where tier = first order by n_id, o_id, rule desc
            SQL);
        DB::statement('analyze ties_could');
        $this->put(<<<SQL
            with sales as (
                select b.n_id, b.o_id, b.rule, b.tier, coalesce(l.fabric_entity_id, -o.id) as sale, o.connect_source_id, o.key, o.on_day, o.total, o.currency, count(*) over (partition by b.n_id) as several
                from ties_could b join fabric_orders o on o.id = b.o_id
                left join fabric_entity_links l on l.legal_entity_id = {c} and l.kind = 'order' and l.origin = 'source:' || o.connect_source_id and l.key = o.key and l.state = 'linked' and l.valid_to is null
            ), whole as (select n_id, count(distinct sale) as sales from sales group by n_id),
            chosen as (
                select distinct on (s.n_id) s.*, n.connect_source_id as n_source_id, n.key as n_key, n.day as n_day, n.amount as n_amount, n.currency as n_currency, n.said, w.sales, count(*) filter (where s.total = n.amount and s.currency = n.currency and abs(s.on_day - n.day) <= 3) over (partition by s.n_id) as fitting,
                    (s.total = n.amount and s.currency = n.currency and abs(s.on_day - n.day) <= 3) is true as fits,
                    s.tier < 4 or n.day between s.on_day - {before} and s.on_day + {around} as is_near, s.tier < 4 or coalesce(n.amount, 0) = 0 or (n.currency is distinct from s.currency) or (n.amount <= s.total) is true as has_room, s.tier < 4 or coalesce(n.amount, 0) = 0 or n.currency = s.currency as is_same_money
                from sales s join whole w using (n_id) join ties_named n on n.id = s.n_id
                order by s.n_id, (s.total = n.amount and s.currency = n.currency and abs(s.on_day - n.day) <= 3) is true desc, s.connect_source_id, s.o_id
            )
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, state, evidence, against)
            select '{$kind}', 'order', c.connect_source_id, 'source:' || c.connect_source_id, c.key, c.on_day, '{$kind}', c.n_source_id, 'source:' || c.n_source_id, c.n_key, c.n_day,
                'reference', case when c.sales = 1 then c.rule else 'one_of_several' end, case when c.n_currency = c.currency then c.n_amount end, case when c.n_currency = c.currency and c.n_amount is not null then c.currency end, c.n_amount, case when c.n_amount is not null then c.n_currency end,
                case when c.sales = 1 and c.is_near and c.has_room and c.is_same_money is true then 'tied' else 'proposed' end,
                jsonb_build_array(jsonb_build_object('code', c.rule, 'said', c.said)) || case when c.fits then '[{"code": "same_amount"}, {"code": "same_days"}]'::jsonb else '[]' end,
                (case when c.sales > 1 then jsonb_build_array(jsonb_build_object('code', 'stands_more_than_once', 'number', c.several)) else '[]' end)
                    || (case when c.n_currency <> c.currency then '[{"code": "currency_differs"}]'::jsonb else '[]' end) || (case when c.has_room then '[]' else '[{"code": "another_amount"}]'::jsonb end) || (case when c.is_near then '[]' else '[{"code": "far_away"}]'::jsonb end)
            from chosen c where c.sales = 1 or (c.fits and c.fitting = 1)
            on conflict do nothing
            SQL);
    }

    /** What was given back of a payment, and what was disputed of it. */
    private function ofACharge(string $kind, string $dataset): void
    {
        $this->put(<<<SQL
            with n as materialized (select n.* from ties_units u join fabric_{$dataset} n on n.id = u.id where u.unit = '{$kind}' and n.gone_at is null and n.charge_key is not null),
            could as (
                select n.id as n_id, c.id as c_id, (c.connect_source_id <> n.connect_source_id)::int as tier, c.connect_source_id = n.connect_source_id or (n.currency = c.currency and n.amount <= coalesce(nullif(c.captured, 0), c.amount) and n.on_day >= c.on_day - {before}) is true as is_sure from n join fabric_charges c on c.connect_source_id = any({sources}) and c.key = n.charge_key where c.legal_entity_id = {c} and c.gone_at is null and c.is_test is not true
            ), best as (select n_id, min(c_id) as c_id, bool_and(is_sure) as is_sure from (select could.*, min(tier) over (partition by n_id) as first from could) c where tier = first group by n_id having count(*) = 1)
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, state, evidence, against)
            select '{$kind}', 'charge', c.connect_source_id, 'source:' || c.connect_source_id, c.key, c.on_day, '{$kind}', n.connect_source_id, 'source:' || n.connect_source_id, n.key, n.on_day, 'reference', 'names_it',
                case when n.currency = c.currency then n.amount end, case when n.currency = c.currency and n.amount is not null then c.currency end, n.amount, case when n.amount is not null then n.currency end, case when b.is_sure then 'tied' else 'proposed' end, jsonb_build_array(jsonb_build_object('code', 'names_it', 'said', n.charge_key)),
                case when b.is_sure then '[]' when n.currency <> c.currency then '[{"code": "currency_differs"}]'::jsonb when n.on_day < c.on_day - {before} then '[{"code": "earlier_than_it"}]' else '[{"code": "another_amount"}]' end
            from best b join n on n.id = b.n_id join fabric_charges c on c.id = b.c_id
            SQL);
    }

    /** A payment that names an invoice: one of a source, or one of the books where the number stands once. */
    private function invoicesOfCharges(bool $hasBooks): void
    {
        $books = $hasBooks ? "union all select n.id, null, 'odoo:' || i.odoo_connection_id, i.odoo_id::text, i.date, 3, i.currency_code, i.amount_total from n join invoices i on i.name = n.invoice_number and i.company_id = any({books}) where i.state = 'posted' and i.removed_at is null and i.move_type = 'out_invoice'" : '';
        $this->put(<<<SQL
            with n as materialized (select n.* from ties_units u join fabric_charges n on n.id = u.id where u.unit = 'charge' and n.gone_at is null and n.is_test is not true and n.invoice_number is not null),
            could (n_id, source_id, origin, key, day, tier, currency, total) as (
                select n.id, i.connect_source_id, 'source:' || i.connect_source_id, i.key, i.on_day, case when i.connect_source_id = n.connect_source_id then 1 else 2 end, i.currency, i.total
                from n join fabric_bills i on i.legal_entity_id = {c} and i.number = n.invoice_number and i.gone_at is null
                {$books}
            ), best as (select *, count(*) over (partition by n_id) as several from (select could.*, min(tier) over (partition by n_id) as first from could) c where tier = first)
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, state, evidence, against)
            select 'charge', 'invoice', b.source_id, b.origin, b.key, b.day, 'charge', n.connect_source_id, 'source:' || n.connect_source_id, n.key, n.on_day, 'reference', 'carries_its_number',
                case when n.currency = b.currency then coalesce(nullif(n.captured, 0), n.amount) end, case when n.currency = b.currency then n.currency end, coalesce(nullif(n.captured, 0), n.amount), n.currency, case when b.tier = 1 or (w.is_same_money and w.has_room and w.is_near) is true then 'tied' else 'proposed' end, jsonb_build_array(jsonb_build_object('code', 'carries_its_number', 'said', n.invoice_number)),
                (case when w.is_same_money is false then '[{"code": "currency_differs"}]'::jsonb else '[]' end) || (case when b.tier > 1 and w.is_same_money and w.has_room is not true then '[{"code": "another_amount"}]'::jsonb else '[]' end) || (case when b.tier > 1 and w.is_near is not true then '[{"code": "far_away"}]'::jsonb else '[]' end)
            from best b join n on n.id = b.n_id cross join lateral (select n.currency = b.currency as is_same_money, coalesce(nullif(n.captured, 0), n.amount) <= b.total as has_room, n.on_day between b.day - {around} and b.day + 2 * {around} as is_near) w
            where b.several = 1
            SQL);
    }

    /**
     * The invoices of an order in the books: named by the order, or raised from the order of the mirror that is the same
     * sale, or naming a number that one order of the company alone carries. A credit note follows the invoice it takes
     * back. What the mirror says of a document is taken over by its number and not worked out again.
     */
    private function invoicesOfOrders(): void
    {
        $this->put(<<<'SQL'
            with own as materialized (select o.*, nullif(lower(btrim(o.number, ' #')), '') as plain from ties_units u join fabric_orders o on o.id = u.id where u.unit = 'order' and o.gone_at is null and o.is_test is not true),
            -- An invoice that names one of these may name others of other days, and is shared with them.
            beside as materialized (
                select distinct o.* from (select i.id, lower(btrim(one, ' #')) as plain, count(*) over (partition by i.id) as names from invoices i, regexp_split_to_table(coalesce(i.invoice_origin, '') || ',' || coalesce(i.ref, ''), ',') one
                    where i.company_id = any({books}) and i.date between (select least({a}, min(on_day)) - 15 from own) and (select greatest({b}, max(on_day)) + {around} from own) and i.state = 'posted' and i.removed_at is null and i.move_type in ('out_invoice', 'out_refund') and btrim(one, ' #') <> '') s
                join fabric_orders o on o.legal_entity_id = {c} and lower(btrim(o.number, ' #')) = s.plain and o.gone_at is null and o.is_test is not true where s.names > 1 and not exists (select 1 from own where own.id = o.id)
            ), o as materialized (select own.*, true as is_asked from own union all select b.*, nullif(lower(btrim(b.number, ' #')), ''), false from beside b),
            sale as materialized (
                select o.id as o_id, s.odoo_connection_id, s.company_id, s.name from o
                join fabric_entity_links m on m.legal_entity_id = {c} and m.kind = 'order' and m.origin = 'source:' || o.connect_source_id and m.key = o.key and m.state = 'linked' and m.valid_to is null
                join fabric_entity_links l on l.fabric_entity_id = m.fabric_entity_id and l.state = 'linked' and l.valid_to is null and l.connect_source_id is null
                join sales_orders s on 'odoo:' || s.odoo_connection_id = l.origin and s.odoo_id::text = l.key and s.company_id = any({books}) and s.removed_at is null
            ), reach as (select least({a}, min(on_day)) - 15 as since, greatest({b}, max(on_day)) + {around} as until from own),
            i as materialized (
                select i.id, i.odoo_connection_id, i.odoo_id, i.company_id, i.name, i.date, i.move_type, i.amount_total, i.currency_code, i.invoice_origin, i.ref, i.reversed_entry_odoo_id from invoices i, reach
                where i.company_id = any({books}) and i.date between reach.since and reach.until and i.state = 'posted' and i.removed_at is null and i.move_type in ('out_invoice', 'out_refund')
            ), said as materialized (
                select i.id, i.odoo_connection_id, i.company_id, btrim(one) as number, lower(btrim(one, ' #')) as plain from i, regexp_split_to_table(coalesce(i.invoice_origin, '') || ',' || coalesce(i.ref, ''), ',') one where btrim(one, ' #') <> ''
            ), could (o_id, i_id, tier, rule, said) as (
                select o.id, i.id, 1, 'names_it', i.name from o join i on i.name = o.refs ->> 'invoice'
                union all select sale.o_id, said.id, 2, 'same_sale_in_the_books', sale.name from sale join said on said.number = sale.name and said.company_id = sale.company_id
                union all select o.id, said.id, 3, 'carries_its_number', o.number from o join said on said.plain = o.plain
                    where (select count(*) from fabric_orders twin where twin.legal_entity_id = {c} and lower(btrim(twin.number, ' #')) = o.plain and twin.gone_at is null and twin.is_test is not true) = 1
            ), best as (
                select distinct on (o_id, i_id) c.* from (select could.*, min(tier) over (partition by o_id) as first from could) c where tier = first order by o_id, i_id
            ), whole as (
                select b.*, i.company_id, i.odoo_id as root from best b join i on i.id = b.i_id
                union select b.o_id, r.id, b.tier, 'credits_the_invoice', i.name, b.first, i.company_id, i.odoo_id from best b join i on i.id = b.i_id and i.move_type = 'out_invoice'
                    join i r on r.reversed_entry_odoo_id = i.odoo_id and r.odoo_connection_id = i.odoo_connection_id and r.move_type = 'out_refund'
                    where not exists (select 1 from best own where own.o_id = b.o_id and own.i_id = r.id)
            ), counted as (
                select w.*, o.is_asked, (select count(distinct x.company_id) from whole x where x.o_id = w.o_id and x.tier = 1) as in_companies,
                    count(*) over (partition by w.i_id) as orders, sum(o.total) over (partition by w.i_id) as of_all, count(*) filter (where o.currency <> i.currency_code) over (partition by w.i_id) as in_another
                from whole w join o on o.id = w.o_id join i on i.id = w.i_id
            )
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, state, evidence, against)
            select 'order', 'order', o.connect_source_id, 'source:' || o.connect_source_id, o.key, o.on_day, 'invoice', 'odoo:' || i.odoo_connection_id, i.odoo_id::text, i.date, 'reference', c.rule,
                p.part, case when p.part is not null then o.currency end, p.part, case when p.part is not null then i.currency_code end, case when c.in_companies > 1 or b.speaks_against is not null then 'proposed' else 'tied' end,
                jsonb_build_array(jsonb_build_object('code', c.rule, 'said', c.said)) || case when c.orders > 1 then jsonb_build_array(jsonb_build_object('code', 'invoice_of_several', 'number', c.orders)) else '[]' end,
                (case when c.in_companies > 1 then '[{"code": "stands_more_than_once"}]'::jsonb else '[]' end) || (case when o.currency <> i.currency_code then '[{"code": "currency_differs"}]'::jsonb else '[]' end)
                    || (case when p.part is null and o.currency = i.currency_code then '[{"code": "part_not_known"}]'::jsonb else '[]' end)
                    || (case when b.speaks_against in ('another_amount', 'far_away') then jsonb_build_array(jsonb_build_object('code', b.speaks_against)) else '[]' end)
            from counted c join o on o.id = c.o_id join i on i.id = c.i_id join i root on root.odoo_id = c.root and root.odoo_connection_id = i.odoo_connection_id
            -- One invoice over several orders tells what each has of it only where it is their sum.
            cross join lateral (select case when o.currency <> i.currency_code then null when c.orders = 1 then i.amount_total when c.of_all = i.amount_total and c.in_another = 0 then o.total end * case when i.move_type = 'out_refund' then -1 else 1 end as part) p
            -- Anybody writes a number as the reference of an invoice. It means this order where the amount and the days go with it.
            cross join lateral (select case when c.tier < 3 then null when root.currency_code is distinct from o.currency then 'currency_differs' when root.amount_total > c.of_all then 'another_amount' when root.date not between o.on_day - 15 and o.on_day + {around} then 'far_away' end as speaks_against) b
            where c.is_asked
            on conflict do nothing
            SQL);
    }

    /** What Odoo itself matched with the invoices of these orders. */
    private function paymentsInTheBooks(): void
    {
        $this->put(<<<'SQL'
            with i as materialized (
                select distinct i.odoo_connection_id, i.odoo_id, i.date, i.company_currency_code from ties_found t join invoices i on t.to_origin = 'odoo:' || i.odoo_connection_id and t.to_key = i.odoo_id::text where t.unit = 'order' and i.move_type = 'out_invoice'
            ), own as materialized (
                select i.*, l.odoo_id as line from i join accounting_entry_lines l on l.move_odoo_id = i.odoo_id and l.odoo_connection_id = i.odoo_connection_id and l.account_type = 'asset_receivable'
            ), matched as (
                select own.*, r.credit_move_line_odoo_id as other, r.amount from own join accounting_reconciliations r on r.debit_move_line_odoo_id = own.line and r.odoo_connection_id = own.odoo_connection_id and r.removed_at is null
            )
            insert into ties_found (unit, from_kind, from_origin, from_key, from_day, to_kind, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, state, evidence)
            select 'books', 'invoice', 'odoo:' || m.odoo_connection_id, m.odoo_id::text, m.date, 'charge', 'odoo:' || p.odoo_connection_id, p.odoo_id::text, p.date, 'reference', 'matched_in_the_books',
                sum(m.amount), m.company_currency_code, sum(m.amount), m.company_currency_code, 'tied', '[{"code": "matched_in_the_books"}]'
            from matched m join accounting_entry_lines l on l.odoo_id = m.other and l.odoo_connection_id = m.odoo_connection_id
            join payments p on p.move_odoo_id = l.move_odoo_id and p.odoo_connection_id = m.odoo_connection_id and p.company_id = any({books}) and p.removed_at is null
            group by m.odoo_connection_id, m.odoo_id, m.date, m.company_currency_code, p.odoo_connection_id, p.odoo_id, p.date
            on conflict do nothing
            SQL);
        DB::statement("insert into ties_units (unit, id, origin, key) select 'books', row_number() over (), to_origin, to_key from (select distinct to_origin, to_key from ties_found where unit = 'order') i");
    }

    /**
     * A payout names each thing it pays, several times where there is a line for the fee. Its lines about one are one tie.
     * What is held in reserve of a payment or given back of it later makes the payment neither smaller nor larger. The
     * number of the order that stands beside a payment speaks only where the payment itself is not known, and only where
     * no other payment of the payout has the same one.
     */
    private function whatAPayoutLists(): void
    {
        // As above: a payout may list a hundred thousand payments, and each of them finds its line by the key.
        DB::statement('drop table if exists pg_temp.ties_lines');
        $this->put(<<<'SQL'
            create temporary table ties_lines on commit drop as
                select p.id as p_id, p.connect_source_id, p.key as p_key, p.on_day as p_day, i.for_key, lower(btrim(i.for_key, ' #')) as number, lower(btrim(max(i.order_number), ' #')) as beside, count(*) over (partition by p.id, lower(btrim(max(i.order_number), ' #'))) as sharing,
                    case when i.for_kind in ('charge', 'refund', 'dispute', 'order', 'parcel') then i.for_kind when i.kind in ('charge', 'refund', 'dispute') then i.kind when i.kind = 'cod' then 'parcel' else 'charge' end as named,
                    sum(i.amount) as amount, sum(coalesce(i.net, i.amount - coalesce(i.fee, 0))) as net, min(coalesce(i.currency, p.currency)) as currency, count(distinct coalesce(i.currency, p.currency)) as currencies, count(*) as lines
                from ties_units u join fabric_payouts p on p.id = u.id join fabric_payout_items i on i.parent_id = p.id where u.unit = 'payout' and p.gone_at is null and i.for_key is not null and i.kind not in ('reserve', 'release')
                group by p.id, i.for_key, named
            SQL);
        DB::statement('create unique index on ties_lines (p_id, for_key, named)');
        DB::statement('analyze ties_lines');
        $this->put(<<<'SQL'
            with could (p_id, for_key, named, tier, kind, source_id, key, day, amount, currency) as (
                select l.p_id, l.for_key, l.named, 1, 'charge', c.connect_source_id, c.key, c.on_day, coalesce(nullif(c.captured, 0), c.amount), c.currency from ties_lines l join fabric_charges c on c.connect_source_id = l.connect_source_id and c.key = l.for_key where l.named = 'charge' and c.gone_at is null and c.is_test is not true
                union all select l.p_id, l.for_key, l.named, 1, 'refund', c.connect_source_id, c.key, c.on_day, -c.amount, c.currency from ties_lines l join fabric_refunds c on c.connect_source_id = l.connect_source_id and c.key = l.for_key where l.named = 'refund' and c.gone_at is null
                union all select l.p_id, l.for_key, l.named, 1, 'dispute', c.connect_source_id, c.key, c.on_day, -c.amount, c.currency from ties_lines l join fabric_disputes c on c.connect_source_id = l.connect_source_id and c.key = l.for_key where l.named = 'dispute' and c.gone_at is null
                union all select l.p_id, l.for_key, l.named, 1, 'parcel', c.connect_source_id, c.key, c.on_day, c.cod_amount, c.cod_currency from ties_lines l join fabric_parcels c on c.connect_source_id = l.connect_source_id and c.key = l.for_key where l.named = 'parcel' and c.gone_at is null
                union all select l.p_id, l.for_key, l.named, case when l.named = 'order' then 1 else 2 end, 'order', c.connect_source_id, c.key, c.on_day, c.total, c.currency from ties_lines l join fabric_orders c on c.connect_source_id = l.connect_source_id and c.key = l.for_key where l.named in ('order', 'charge', 'refund') and c.gone_at is null and c.is_test is not true
                union all select l.p_id, l.for_key, l.named, 2, 'charge', c.connect_source_id, c.key, c.on_day, coalesce(nullif(c.captured, 0), c.amount), c.currency from ties_lines l join fabric_charges c on c.connect_source_id = l.connect_source_id and c.key = l.for_key where l.named in ('refund', 'dispute') and c.gone_at is null and c.is_test is not true
                union all select l.p_id, l.for_key, l.named, 3, 'charge', c.connect_source_id, c.key, c.on_day, coalesce(nullif(c.captured, 0), c.amount), c.currency from ties_lines l join fabric_charges c on c.connect_source_id = any({sources}) and c.key = l.for_key where l.named = 'charge' and c.connect_source_id <> l.connect_source_id and c.gone_at is null and c.is_test is not true
                union all select l.p_id, l.for_key, l.named, 3, 'parcel', c.connect_source_id, c.key, c.on_day, c.cod_amount, c.cod_currency from ties_lines l join fabric_parcels c on c.connect_source_id = any({sources}) and c.key = l.for_key where l.named = 'parcel' and c.connect_source_id <> l.connect_source_id and c.gone_at is null
                union all select l.p_id, l.for_key, l.named, 3, 'order', c.connect_source_id, c.key, c.on_day, c.total, c.currency from ties_lines l join fabric_orders c on c.legal_entity_id = {c} and lower(btrim(c.number, ' #')) = l.number where l.named in ('order', 'charge', 'refund', 'parcel') and c.number is not null and c.gone_at is null and c.is_test is not true
                union all select l.p_id, l.for_key, l.named, 4, 'order', c.connect_source_id, c.key, c.on_day, c.total, c.currency from ties_lines l join fabric_orders c on c.legal_entity_id = {c} and lower(btrim(c.number, ' #')) = l.beside where l.beside is not null and l.sharing = 1 and c.number is not null and c.gone_at is null and c.is_test is not true
            ), best as (
                select * from (select b.*, count(*) over (partition by p_id, for_key, named) as several from (select could.*, min(tier) over (partition by p_id, for_key, named) as first from could) b where tier = first) c where several = 1
            ), paid as (
                select l.connect_source_id as p_source_id, l.p_key, l.p_day, b.kind, b.source_id, b.key, b.day, b.amount as whole, b.currency, min(b.tier) as tier, sum(l.amount) as listed, sum(l.net) as net, min(l.currency) as in_currency, bool_or(l.currencies > 1) or count(distinct l.currency) > 1 as is_mixed, sum(l.lines) as lines
                from best b join ties_lines l on l.p_id = b.p_id and l.for_key = b.for_key and l.named = b.named group by b.p_id, l.connect_source_id, l.p_key, l.p_day, b.kind, b.source_id, b.key, b.day, b.amount, b.currency
            )
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, rate, rate_on, state, evidence, against, is_implied)
            select 'payout', d.kind, d.source_id, 'source:' || d.source_id, d.key, d.day, 'payout', d.p_source_id, 'source:' || d.p_source_id, d.p_key, d.p_day, 'batch', 'payout_lists_it',
                case when d.is_mixed then null when d.in_currency = d.currency then d.listed else d.whole end, case when not d.is_mixed then coalesce(d.currency, d.in_currency) end, case when not d.is_mixed then d.net end, case when not d.is_mixed then d.in_currency end,
                r.rate, case when r.rate is not null then d.p_day end, case when w.speaks_against is null then 'tied' else 'proposed' end, jsonb_build_array(jsonb_build_object('code', 'payout_lists_it', 'number', d.lines)),
                case when w.speaks_against is null then '[]' else jsonb_build_array(jsonb_build_object('code', w.speaks_against)) end, r.rate is not null
            from paid d
            -- A number that another source gave means this one only where its amount and its days go with it.
            cross join lateral (select case when d.tier < 3 then null when d.is_mixed or d.in_currency is distinct from d.currency then 'currency_differs' when abs(d.listed) > abs(d.whole) or d.whole is null then 'another_amount' when d.p_day not between d.day - {before} and d.day + 2 * {around} then 'far_away' end as speaks_against) w
            -- What the two amounts say of the rate, with the day it was paid out. Whether it can be is asked afterwards.
            cross join lateral (select case when not d.is_mixed and d.in_currency <> d.currency and d.whole > 0 and d.listed > 0 then (d.listed / d.whole)::numeric(30, 12) end as rate) r
            on conflict do nothing
            SQL);
        $this->put(<<<'SQL'
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, rate, rate_on, state, evidence)
            select 'payout', d.kind, d.connect_source_id, 'source:' || d.connect_source_id, d.key, d.on_day, 'payout', p.connect_source_id, 'source:' || p.connect_source_id, p.key, p.on_day, 'reference', 'names_the_payout',
                d.amount, case when d.amount is not null then d.currency end, d.net, case when d.net is not null then d.in_currency end, d.rate, case when d.rate is not null then p.on_day end, 'tied', '[{"code": "names_the_payout"}]'
            from ties_units u join fabric_payouts p on p.id = u.id join lateral (
                select 'charge' as kind, c.connect_source_id, c.key, c.on_day, coalesce(nullif(c.captured, 0), c.amount) as amount, c.currency, c.payout_key,
                    coalesce(c.paid_amount, case when c.paid_currency is null or c.paid_currency = c.currency then coalesce(c.net, coalesce(nullif(c.captured, 0), c.amount) - c.fee - coalesce(c.fee_tax, 0)) end) as net, coalesce(c.paid_currency, c.currency) as in_currency, case when c.paid_currency <> c.currency and c.rate > 0 then c.rate end as rate
                from fabric_charges c where c.legal_entity_id = {c} and c.payout_key = p.key and c.connect_source_id = p.connect_source_id and c.gone_at is null and c.is_test is not true
                union all select 'parcel', c.connect_source_id, c.key, c.on_day, c.cod_amount, c.cod_currency, c.cod_payout_key, null, null, null
                from fabric_parcels c where c.legal_entity_id = {c} and c.cod_payout_key = p.key and c.connect_source_id = p.connect_source_id and c.gone_at is null
            ) d on true where u.unit = 'payout' and p.gone_at is null
            on conflict do nothing
            SQL);
    }

    /**
     * The movement that says the reference of a payout, or its number. One payout may come in parts, and is whole where one
     * movement is all of it. One movement may bring several: each has its amount where they are its sum, and otherwise it is
     * not known how much of it is whose. A reference the payer writes under every payout, and one that is no more than a
     * word or a short number, says nothing alone; with the amount it does.
     *
     * Every payout and movement that could have to do with these is looked at, whatever the days that are asked for: which
     * days they are changes how many ties are written, and never which.
     */
    private function payoutsAtTheBank(int $company): void
    {
        if (! DB::table(self::UNITS)->where('unit', 'at_the_bank')->exists()) {
            return;
        }

        $this->saidByTheBank($company);
        DB::statement('drop table if exists pg_temp.ties_near');
        $this->put(<<<'SQL'
            create temporary table ties_near on commit drop as
            select p.id as p_id, m.id as m_id, h.name, c.is_weak, count(*) over (partition by m.id, h.name) as payouts, p.amount as due, m.amount as came, p.currency = m.currency as is_one_money,
                (p.amount = m.amount and p.currency = m.currency and m.on_day <= coalesce(p.arrived_on, p.expected_on, p.made_on) + {near}) is true as is_same
            from ties_called c join ties_heard h using (name) join fabric_payouts p on p.id = c.payout_id join fabric_movements m on m.id = h.movement_id
            where m.on_day between p.on_day - 3 and p.on_day + {arrive} and sign(m.amount) = sign(p.amount) and not exists (select 1 from ties_copies k where k.movement_id = m.id)
                and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'payout' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.to_kind = 'movement' and t.to_origin = 'source:' || m.connect_source_id and t.to_key = m.key and t.state = 'refused' and t.valid_to is null)
            SQL);
        // A payout that shares a movement with one of these may have another part of it now.
        $this->put(<<<'SQL'
            insert into ties_units (unit, id, origin, key) select distinct 'at_the_bank', p.id, 'source:' || p.connect_source_id, p.key from ties_units u join ties_near n on n.p_id = u.id join ties_near o on o.m_id = n.m_id join fabric_payouts p on p.id = o.p_id where u.unit = 'at_the_bank'
            on conflict do nothing
            SQL);
        $this->put(<<<'SQL'
            with pair as (select distinct on (p_id, m_id) * from ties_near order by p_id, m_id, payouts, is_weak, name),
            alone as (select x.*, is_same and (payouts = 1 or (count(*) filter (where is_same) over (partition by p_id) = 1 and count(*) filter (where is_same) over (partition by m_id) = 1)) as is_it from pair x),
            whole as (select a.*, bool_or(is_it) over (partition by p_id) as has_its_own from alone a),
            taken as (
                select w.*, not is_weak or is_it or (bool_and(is_one_money) over (partition by p_id) and sum(came) over (partition by p_id) = due) or (bool_and(is_one_money) over (partition by m_id) and sum(due) over (partition by m_id) = came) as is_sure
                from whole w where is_it or (payouts = 1 and not has_its_own)
            ), brought as (
                select t.*, count(*) filter (where is_sure) over (partition by m_id) as brings, bool_and(is_one_money) filter (where is_sure) over (partition by m_id) and sum(due) filter (where is_sure) over (partition by m_id) = came as is_their_sum from taken t
            )
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, rate, rate_on, state, evidence, against, is_implied)
            select 'at_the_bank', 'payout', p.connect_source_id, 'source:' || p.connect_source_id, p.key, p.on_day, 'movement', m.connect_source_id, 'source:' || m.connect_source_id, m.key, m.on_day, 'reference',
                case when t.payouts = 1 then 'reference_in_the_bank' else 'reference_amount_and_day' end,
                case when not s.is_one then case when t.is_their_sum then p.amount end when t.is_one_money then m.amount when m.original_currency = p.currency then abs(m.original_amount) * sign(p.amount) else p.amount end, p.currency,
                case when not s.is_one then case when t.is_their_sum then p.amount end else m.amount end, m.currency, r.rate, case when r.rate is not null then m.on_day end, case when t.is_sure then 'tied' else 'proposed' end,
                jsonb_build_array(jsonb_build_object('code', case when t.payouts = 1 then 'reference_in_the_bank' else 'reference_amount_and_day' end, 'said', t.name))
                    || case when not s.is_one then jsonb_build_array(jsonb_build_object('code', 'brings_several', 'number', t.brings)) else '[]' end
                    || coalesce((select jsonb_agg(jsonb_build_object('code', 'also_told_by', 'said', twin.key, 'source', twin.connect_source_id) order by twin.id) from ties_copies k join fabric_movements twin on twin.id = k.movement_id where k.of_id = m.id), '[]'),
                case when not t.is_sure then '[{"code": "another_amount"}]'::jsonb when not s.is_one and not t.is_their_sum then '[{"code": "part_not_known"}]' else '[]' end, r.rate is not null and m.original_currency is distinct from p.currency
            from brought t join ties_units u on u.unit = 'at_the_bank' and u.id = t.p_id join fabric_payouts p on p.id = t.p_id join fabric_movements m on m.id = t.m_id
            cross join lateral (select t.brings = 1 or not t.is_sure as is_one) s
            cross join lateral (select case when m.currency <> p.currency and s.is_one then (m.amount / nullif(case when m.original_currency = p.currency then abs(m.original_amount) * sign(p.amount) else p.amount end, 0))::numeric(30, 12) end as rate) r
            on conflict do nothing
            SQL);
    }

    /**
     * Which of the references the bank wrote under which movement. Its words are kept sealed: they are opened here, looked
     * through and let go, and only the reference that was found in them goes to the database.
     */
    private function saidByTheBank(int $company): void
    {
        DB::statement('drop table if exists pg_temp.ties_called, pg_temp.ties_heard, pg_temp.ties_copies');
        DB::statement('create temporary table ties_called (payout_id bigint not null, name text not null, is_weak boolean not null, primary key (payout_id, name)) on commit drop');
        DB::statement('create temporary table ties_copies (movement_id bigint primary key, of_id bigint not null) on commit drop');
        DB::statement('create temporary table ties_heard (movement_id bigint not null, name text not null, primary key (movement_id, name)) on commit drop');
        $said = "btrim(regexp_replace(upper(%s), '[^[:alnum:]]+', ' ', 'g'))";
        $this->put('insert into ties_called select distinct p.id, called, called !~ \'[0-9]\' or (called ~ \'^[0-9 ]+$\' and length(replace(called, \' \', \'\')) < '.self::FIGURES_THAT_SAY_LITTLE.') from fabric_payouts p, lateral (values ('.sprintf($said, 'p.reference').'), ('.sprintf($said, 'p.key').")) v (called)
            where p.legal_entity_id = {c} and p.on_day between {a} - 3 * {arrive} - 10 and {b} + 2 * {arrive} + 2 * {near} and p.gone_at is null and p.state not in ('failed', 'cancelled') and length(replace(called, ' ', '')) >= ".self::SHORTEST_REFERENCE);
        $byLastWord = [];

        foreach (DB::table('ties_called')->distinct()->pluck('name') as $name) {
            $byLastWord[self::lastWord((string) $name)][] = (string) $name;
        }

        if ($byLastWord === []) {
            return;
        }

        $movements = FabricMovement::query()->where('legal_entity_id', (int) $this->with['{c}'])->whereNull('gone_at')->whereNotIn('kind', ['fee', 'interest', 'tax'])
            ->whereRaw(strtr('on_day between {a} - 3 * {arrive} - 15 and {b} + 3 * {arrive} + 2 * {near} and (reference is not null or about is not null)', $this->with))->select(['id', 'reference', 'about']);

        foreach ($movements->lazyById(2000)->chunk(1000) as $some) {
            $heard = [];

            foreach ($some as $one) {
                $text = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', mb_strtoupper($one->reference.' '.$one->about)));

                foreach (array_unique(explode(' ', $text)) as $word) {
                    foreach ($byLastWord[$word] ?? [] as $name) {
                        if (str_contains(" {$text} ", " {$name} ")) {
                            $heard[$one->id.'|'.$name] = ['movement_id' => $one->id, 'name' => $name];
                        }
                    }
                }
            }

            DB::table('ties_heard')->insertOrIgnore(array_values($heard));
        }

        // The interface of a bank and its statement tell the same line. It came once, and is heard from one of them.
        $this->put('insert into ties_copies select distinct on (id) id, of_id from (
                select id, first_value(id) over (partition by name, amount, currency, on_day, nth order by state = \'pending\', place, source, id) as of_id from (
                    select h.name, m.id, m.connect_source_id as source, m.amount, m.currency, m.on_day, m.state, ranks.place, row_number() over (partition by h.name, m.connect_source_id, m.amount, m.currency, m.on_day order by m.id) as nth
                    from ties_heard h join fabric_movements m on m.id = h.movement_id join '.FirstHand::rows($company, 'movements').' on ranks.source_id = m.connect_source_id and m.on_day between ranks.since and ranks.until
                ) one
            ) both_of_them where id <> of_id order by id, of_id');
    }

    private static function lastWord(string $name): string
    {
        return array_slice(explode(' ', $name), -1)[0];
    }

    /**
     * What only its amount, its currency and its day speak for: asked, never decided, and only where it is the one that
     * fits on both sides. Two payouts of one amount stay a question to nobody.
     */
    private function byAmountAndDay(bool $hasBooks): void
    {
        // A company whose bank is not connected may have the lines of its statements in the mirror.
        $books = $hasBooks ? "union all select null, 'odoo:' || l.odoo_connection_id, l.odoo_id::text, l.date, l.amount, l.currency_code, row_number() over (partition by l.amount, l.currency_code, l.date order by l.id) from bank_statement_lines l where l.company_id = any({books}) and l.removed_at is null and l.date between {a} - 3 * {arrive} - 15 and {b} + 3 * {arrive} + 2 * {near}
            and not exists (select 1 from connect_sources s where s.legal_entity_id = {c} and s.kind = 'bank_account')" : '';
        $this->put(<<<SQL
            with p as materialized (
                select p.*, exists (select 1 from ties_units u where u.unit = 'at_the_bank' and u.id = p.id) as is_asked from fabric_payouts p where p.legal_entity_id = {c} and p.on_day between {a} - 3 * {arrive} - 10 and {b} + 2 * {arrive} + 2 * {near} and p.gone_at is null and p.state not in ('failed', 'cancelled') and p.amount <> 0
                    and not exists (select 1 from ties_found t where t.unit = 'at_the_bank' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.state = 'tied')
                    and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.from_kind = 'payout' and t.from_origin = 'source:' || p.connect_source_id and t.from_key = p.key and t.to_kind = 'movement' and t.state = 'tied' and t.valid_to is null
                        and (t.decided_by is not null or not exists (select 1 from ties_units u where u.unit = 'at_the_bank' and u.id = p.id)))
            ), told (source_id, origin, key, day, amount, currency, place) as (
                select m.connect_source_id, 'source:' || m.connect_source_id, m.key, m.on_day, m.amount, m.currency, row_number() over (partition by m.amount, m.currency, m.on_day, m.connect_source_id order by m.id) from fabric_movements m
                where m.legal_entity_id = {c} and m.gone_at is null and m.state <> 'reversed' and m.kind in ('transfer', 'payout', 'other', 'unknown') and m.reverses_key is null and m.on_day between {a} - 3 * {arrive} - 15 and {b} + 3 * {arrive} + 2 * {near}
                {$books}
            ), m as materialized (
                -- Two sources that tell of the same amount on the same day may tell of one line. It is asked about once.
                select distinct on (amount, currency, day, place) * from told order by amount, currency, day, place, source_id nulls last, origin, key
            ), free as (
                select m.* from m where not exists (select 1 from ties_found t where t.to_kind = 'movement' and t.to_origin = m.origin and t.to_key = m.key and t.state = 'tied')
                    and not exists (select 1 from fabric_ties t where t.legal_entity_id = {c} and t.to_kind = 'movement' and t.to_origin = m.origin and t.to_key = m.key and t.state = 'tied' and t.valid_to is null
                        and (t.decided_by is not null or not exists (select 1 from ties_units u where u.unit = 'at_the_bank' and u.origin = t.from_origin and u.key = t.from_key)))
            ), pair as (
                select p.id as p_id, p.is_asked, f.*, count(*) over (partition by p.id) as here, count(*) over (partition by f.origin, f.key) as there from p join free f on f.amount = p.amount and f.currency = p.currency and f.day between p.on_day - 1 and coalesce(p.arrived_on, p.expected_on, p.made_on) + {near}
            )
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, state, evidence)
            select 'at_the_bank', 'payout', p.connect_source_id, 'source:' || p.connect_source_id, p.key, p.on_day, 'movement', x.source_id, x.origin, x.key, x.day, 'amount_and_day', 'same_amount_and_day', p.amount, p.currency, x.amount, x.currency, 'proposed',
                jsonb_build_array(jsonb_build_object('code', 'same_amount'), jsonb_build_object('code', 'same_days', 'number', x.day - p.on_day))
            from pair x join p on p.id = x.p_id where x.here = 1 and x.there = 1 and x.is_asked
            on conflict do nothing
            SQL);
        // What was found of the payments of these days stands in `ties_found`. Of the others it is what stands already, a question of another
        // rule as well: so an order and a payment are asked about, or not, whichever days are gone over.
        $elsewhere = "t.legal_entity_id = {c} and t.from_kind = 'order' and t.to_kind = 'charge' and t.valid_to is null and ((t.state = 'tied' and t.decided_by is not null)
                        or (t.state in ('tied', 'proposed') and t.rule <> 'same_amount_and_day' and not exists (select 1 from ties_units u where u.unit = 'charge' and u.origin = t.to_origin and u.key = t.to_key)))";
        $this->put(<<<SQL
            with n as materialized (
                select n.*, exists (select 1 from ties_units u where u.unit = 'charge' and u.id = n.id) as is_asked from fabric_charges n where n.legal_entity_id = {c} and n.on_day between {a} - 3 and {b} + 3 and n.gone_at is null and n.is_test is not true and n.state in ('captured', 'partly_captured', 'authorised')
                    and n.order_key is null and n.order_number is null and n.invoice_number is null and not exists (select 1 from ties_found t where t.unit = 'charge' and t.to_origin = 'source:' || n.connect_source_id and t.to_key = n.key)
                    and not exists (select 1 from fabric_ties t where t.to_origin = 'source:' || n.connect_source_id and t.to_key = n.key and {$elsewhere})
            ), pair as (
                select n.id as n_id, o.id as o_id, count(*) over (partition by n.id) as here, count(*) over (partition by o.id) as there from n join fabric_orders o on o.legal_entity_id = {c} and o.total = n.amount and o.currency = n.currency and o.on_day between n.on_day - 1 and n.on_day + 1 and o.on_day between {a} - 2 and {b} + 2
                where o.gone_at is null and o.is_test is not true and o.state not in ('cancelled', 'failed') and (o.customer is null or n.customer is null or o.customer = n.customer)
                    and not exists (select 1 from ties_found t where t.from_kind = 'order' and t.to_kind = 'charge' and t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key)
                    and not exists (select 1 from fabric_ties t where t.from_origin = 'source:' || o.connect_source_id and t.from_key = o.key and {$elsewhere})
            )
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, amount, currency, to_amount, to_currency, state, evidence)
            select 'charge', 'order', o.connect_source_id, 'source:' || o.connect_source_id, o.key, o.on_day, 'charge', n.connect_source_id, 'source:' || n.connect_source_id, n.key, n.on_day, 'amount_and_day', 'same_amount_and_day', n.amount, n.currency, n.amount, n.currency, 'proposed',
                jsonb_build_array(jsonb_build_object('code', 'same_amount'), jsonb_build_object('code', 'same_days', 'number', n.on_day - o.on_day)) || case when o.customer = n.customer then '[{"code": "same_customer"}]'::jsonb else '[]' end
            from pair x join n on n.id = x.n_id join fabric_orders o on o.id = x.o_id where x.here = 1 and x.there = 1 and n.is_asked
            on conflict do nothing
            SQL);
    }

    /** What travels for which order to a supplier, one of a source or one of the books. */
    private function freights(bool $hasBooks): void
    {
        $books = $hasBooks ? "union select f.id, null, 'odoo:' || s.odoo_connection_id, s.odoo_id::text, s.date_order::date from f join fabric_freight_lines l on l.parent_id = f.id join purchase_orders s on s.name = l.purchase_number and s.company_id = any({books}) and s.removed_at is null" : '';
        $this->put(<<<SQL
            with f as materialized (select f.* from ties_units u join fabric_freights f on f.id = u.id where u.unit = 'freight' and f.gone_at is null),
            of (f_id, source_id, origin, key, day) as (
                select f.id, s.connect_source_id, 'source:' || s.connect_source_id, s.key, s.on_day from f join fabric_freight_lines l on l.parent_id = f.id join fabric_supplies s on s.legal_entity_id = {c} and s.connect_source_id = any({sources}) and s.key = l.supply_key and s.gone_at is null
                    where s.connect_source_id = f.connect_source_id or (select count(*) from fabric_supplies twin where twin.connect_source_id = any({sources}) and twin.key = l.supply_key and twin.gone_at is null) = 1
                {$books}
            )
            insert into ties_found (unit, from_kind, from_source_id, from_origin, from_key, from_day, to_kind, to_source_id, to_origin, to_key, to_day, how, rule, state, evidence)
            select 'freight', 'supply', o.source_id, o.origin, o.key, o.day, 'freight', f.connect_source_id, 'source:' || f.connect_source_id, f.key, f.on_day, 'reference', 'names_it', 'tied', '[{"code": "names_it"}]' from of o join f on f.id = o.f_id
            on conflict do nothing
            SQL);
    }

    private function put(string $sql): void
    {
        DB::statement(strtr($sql, $this->with));
    }

    /** As the index of a number is written. */
    private static function plain(string $column): string
    {
        return "lower(btrim({$column}, ' #'))";
    }
}
