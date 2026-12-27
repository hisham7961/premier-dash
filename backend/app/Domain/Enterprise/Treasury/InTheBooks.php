<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use Illuminate\Support\Facades\DB;

/** Whether the sales behind money that is on its way are invoiced in the books, as far as the ties of a company say it. */
final class InTheBooks
{
    public const YES = 'yes';

    public const NO = 'no';

    public const UNKNOWN = 'unknown';

    /** The orders, and the invoices of the books, behind things `t (g, kind, origin, key)`, counted for each `g`. */
    private const COUNT = <<<'SQL'
        select t.g, count(*) as things, count(*) filter (where o.has_order) as with_order, count(*) filter (where o.has_invoice or exists (
            select 1 from fabric_ties x where x.legal_entity_id = ? and x.from_kind = 'invoice' and x.from_origin like 'odoo:%' and x.to_kind = t.kind and x.to_origin = t.origin and x.to_key = t.key and x.state = 'tied' and x.valid_to is null)) as with_invoice
        from things t left join lateral (
            select count(*) > 0 as has_order, bool_or(exists (select 1 from fabric_ties i where i.legal_entity_id = ? and i.from_kind = 'order' and i.from_origin = w.origin and i.from_key = w.key and i.to_kind = 'invoice' and i.to_origin like 'odoo:%' and i.state = 'tied' and i.valid_to is null)) as has_invoice
            from (select t.origin, t.key where t.kind = 'order' union all select y.from_origin, y.from_key from fabric_ties y where y.legal_entity_id = ? and y.from_kind = 'order' and y.to_kind = t.kind and y.to_origin = t.origin and y.to_key = t.key and y.state = 'tied' and y.valid_to is null) w
        ) o on true group by t.g
        SQL;

    /**
     * @param  list<Payout>  $payouts  of one company
     * @return array<int, self::*> by the number of the payout
     */
    public static function payouts(int $company, array $payouts): array
    {
        if ($payouts === []) {
            return [];
        }

        $rows = DB::select("with things as (select p.id as g, x.from_kind as kind, x.from_origin as origin, x.from_key as key from fabric_payouts p
            join fabric_ties x on x.legal_entity_id = p.legal_entity_id and x.to_kind = 'payout' and x.to_origin = 'source:' || p.connect_source_id and x.to_key = p.key and x.from_kind in ('charge', 'order', 'parcel') and x.state = 'tied' and x.valid_to is null
            where p.legal_entity_id = ? and p.id = any(?::bigint[])) ".self::COUNT, [$company, '{'.implode(',', array_map(static fn (Payout $one): int => $one->id, $payouts)).'}', $company, $company, $company]);

        return self::judged($rows) + array_fill_keys(array_map(static fn (Payout $one): int => $one->id, $payouts), self::UNKNOWN);
    }

    /**
     * Parcels or payments of whole days, as a case of a day stands for them.
     *
     * @param  'parcel'|'charge'  $kind
     * @param  list<array{id: int, source: int, day: string}>  $days
     * @return array<int, self::*> by the number given
     */
    public static function days(int $company, string $kind, array $days): array
    {
        if ($days === []) {
            return [];
        }

        $table = ['parcel' => 'fabric_parcels', 'charge' => 'fabric_charges'][$kind];
        $which = ['parcel' => "f.cod_amount > 0 and (f.cod_collected_at is not null or f.state = 'delivered')", 'charge' => "f.state in ('captured', 'partly_captured')"][$kind];
        $rows = DB::select("with things as (select d.id as g, '{$kind}' as kind, 'source:' || f.connect_source_id as origin, f.key from jsonb_to_recordset(?::jsonb) as d(id bigint, source bigint, day date)
            join {$table} f on f.connect_source_id = d.source and f.on_day = d.day and f.legal_entity_id = ? and f.gone_at is null and {$which}
            where not exists (select 1 from fabric_ties x where x.legal_entity_id = ? and x.from_kind = '{$kind}' and x.from_origin = 'source:' || f.connect_source_id and x.from_key = f.key and x.to_kind = 'payout' and x.state = 'tied' and x.valid_to is null)) ".self::COUNT,
            [json_encode($days, JSON_THROW_ON_ERROR), $company, $company, $company, $company, $company]);

        return self::judged($rows) + array_fill_keys(array_column($days, 'id'), self::UNKNOWN);
    }

    /**
     * Subscriptions by what was paid for them before: whoever invoices them in the books does so again. One of which no
     * payment is known is not named.
     *
     * @param  list<int>  $sources
     * @return array<int, self::*> by the number of the subscription
     */
    public static function subscriptions(int $company, array $sources): array
    {
        return $sources === [] ? [] : self::judged(DB::select("with things as (select distinct f.id as g, x.to_kind as kind, x.to_origin as origin, x.to_key as key from fabric_subscriptions f
            join fabric_bills b on b.connect_source_id = f.connect_source_id and b.subscription_key = f.key and b.legal_entity_id = f.legal_entity_id and b.gone_at is null
            join fabric_ties x on x.legal_entity_id = f.legal_entity_id and x.from_kind = 'invoice' and x.from_origin = 'source:' || b.connect_source_id and x.from_key = b.key and x.to_kind = 'charge' and x.state = 'tied' and x.valid_to is null
            where f.legal_entity_id = ? and f.connect_source_id = any(?::bigint[]) and f.gone_at is null) ".self::COUNT, [$company, '{'.implode(',', $sources).'}', $company, $company, $company]));
    }

    /**
     * One invoiced sale is enough to leave the whole out: what of it the books count cannot be told from the rest.
     *
     * @param  list<object>  $rows
     * @return array<int, self::*>
     */
    private static function judged(array $rows): array
    {
        return array_combine(array_map(static fn (object $one): int => (int) $one->g, $rows), array_map(static fn (object $one): string => match (true) {
            (int) $one->with_invoice > 0 => self::YES,
            (int) $one->with_order === (int) $one->things => self::NO,
            default => self::UNKNOWN,
        }, $rows));
    }
}
