<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Reconcile;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Fabric\Contracts\Reference;
use Illuminate\Support\Facades\DB;

/** The facts ties and cases are about, of the sources and of the books. Only those of the company, and only those that still stand. */
final class Sides
{
    /** Its day, amount, what comes of it, currency, state and name in the table of its dataset. */
    private const OF_A_SOURCE = [
        'order' => ['fabric_orders', 'total', null, 'currency', 'state', 'coalesce(number, key)'],
        'charge' => ['fabric_charges', "coalesce(captured, case when state = 'captured' then amount end)", 'coalesce(net, captured - fee - coalesce(fee_tax, 0))', 'currency', 'state', 'key'],
        'refund' => ['fabric_refunds', 'amount', null, 'currency', 'state', 'key'],
        'dispute' => ['fabric_disputes', 'amount', null, 'currency', 'state', 'key'],
        'payout' => ['fabric_payouts', 'amount', 'amount', 'currency', 'state', 'key'],
        'movement' => ['fabric_movements', 'amount', 'amount', 'currency', 'state', 'key'],
        'invoice' => ['fabric_bills', 'total', null, 'currency', 'state', 'coalesce(number, key)'],
        'parcel' => ['fabric_parcels', 'cod_amount', null, 'cod_currency', 'state', 'key'],
        'return' => ['fabric_returns', 'amount', null, 'currency', 'stage', 'key'],
        'supply' => ['fabric_supplies', 'total', null, 'currency', 'state', 'coalesce(number, key)'],
        'freight' => ['fabric_freights', 'null::numeric', null, 'null::text', 'state', 'key'],
    ];

    /** @var array<string, string> what stands in the books under the same kind */
    private const OF_THE_BOOKS = [
        'order' => "select 'odoo:' || odoo_connection_id as origin, odoo_id::text as key, date_order::date::text as day, amount_total as amount, null as net, currency_code as currency, state, name from sales_orders where company_id = any(:books::bigint[]) and removed_at is null",
        'invoice' => "select 'odoo:' || odoo_connection_id as origin, odoo_id::text as key, date::text as day, case when move_type like '%refund' then -amount_total else amount_total end as amount, null as net, currency_code as currency, coalesce(payment_state, state) as state, name from invoices where company_id = any(:books::bigint[]) and removed_at is null",
        'charge' => "select 'odoo:' || odoo_connection_id as origin, odoo_id::text as key, date::text as day, amount, null as net, currency_code as currency, state, name from payments where company_id = any(:books::bigint[])",
        'supply' => "select 'odoo:' || odoo_connection_id as origin, odoo_id::text as key, date_order::date::text as day, amount_total as amount, null as net, currency_code as currency, state, name from purchase_orders where company_id = any(:books::bigint[])",
        'movement' => "select 'odoo:' || odoo_connection_id as origin, odoo_id::text as key, date::text as day, amount, amount as net, currency_code as currency, 'booked' as state, odoo_id::text as name from bank_statement_lines where company_id = any(:books::bigint[])",
    ];

    /**
     * @param  list<Reference>  $of
     * @return array<string, Side> by `kind|origin|key`; what is gone or belongs to somebody else is not in it
     */
    public static function read(int $company, array $of): array
    {
        $asked = [];

        foreach ($of as $one) {
            $asked[$one->source() === null ? 'books' : 'source'][$one->kind][] = ['origin' => $one->origin, 'key' => $one->key];
        }

        $found = [];

        foreach ($asked as $where => $kinds) {
            foreach ($kinds as $kind => $these) {
                $given = ['these' => json_encode($these, JSON_THROW_ON_ERROR)];

                if ($where === 'books') {
                    if (! isset(self::OF_THE_BOOKS[$kind])) {
                        continue;
                    }

                    // The numbers of the mirror come first, so that its key is used.
                    $table = str_replace(':books::bigint[]) ', ':books::bigint[]) and odoo_id = any(:ids::bigint[]) ', self::OF_THE_BOOKS[$kind].' ');
                    $given += ['books' => '{'.implode(',', CompanyAuthority::companiesBehind($company)).'}', 'ids' => '{'.implode(',', array_filter(array_column($these, 'key'), ctype_digit(...))).'}'];
                } else {
                    [$name, $amount, $net, $currency, $state, $called] = self::OF_A_SOURCE[$kind] ?? [null, null, null, null, null, null];

                    if ($name === null) {
                        continue;
                    }

                    $table = "select 'source:' || connect_source_id as origin, key, on_day::text as day, {$amount} as amount, ".($net ?? 'null::numeric')." as net, {$currency} as currency, {$state} as state, {$called} as name".($kind === 'movement' ? ', original_amount as original, original_currency' : '')." from {$name} where legal_entity_id = :company and gone_at is null
                        and (connect_source_id, key) in (select replace(origin, 'source:', '')::bigint, key from jsonb_to_recordset(:these::jsonb) w (origin text, key text))";
                    $given += ['company' => $company];
                }

                foreach (DB::select("select f.* from ({$table}) f join jsonb_to_recordset(:these::jsonb) w (origin text, key text) on w.origin = f.origin and w.key = f.key", $given) as $row) {
                    $found["{$kind}|{$row->origin}|{$row->key}"] = new Side(new Reference($kind, $row->origin, $row->key), $row->day, $row->amount, $row->net, $row->currency === null ? null : trim($row->currency), $row->state, $row->name, $row->original ?? null, isset($row->original_currency) ? trim($row->original_currency) : null);
                }
            }
        }

        return $found;
    }

    public static function one(int $company, Reference $of): ?Side
    {
        return self::read($company, [$of])["{$of->kind}|{$of->origin}|{$of->key}"] ?? null;
    }
}
