<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Domain\Business\AccountsThatCarryTax;
use App\Domain\Business\ExpenseKinds\KindsApplied;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\RateCalendar;
use App\Domain\Support\AccountVersion;
use App\Models\OdooCapability;
use App\Models\OdooConnection;
use App\Models\ProductBrand;
use App\Models\ProductBrandMapping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Work that can only be done once a whole model has landed.
 *
 * These passes are cheap, idempotent and run after each sync cycle.
 */
final class PostSyncPasses
{
    public function __construct(
        private readonly OdooConnection $connection,
    ) {}

    /**
     * Every pass, and the number of the account's kept answers raised where one of them changed a row.
     *
     * @return array<string, mixed>
     */
    public function runAll(): array
    {
        // How many decimals a currency has is kept for a while, and this account may just have said it.
        CurrencyPrecision::flush();

        $done = $this->everyPass();

        if (self::changedSomething($done)) {
            AccountVersion::raise((int) $this->connection->id);
        }

        return $done;
    }

    /**
     * Each pass answers how many rows it changed, so a cycle that found everything in place says nought.
     * The calendar of rates is another way of reading the same rates and is no change.
     *
     * @param  array<string, mixed>  $done
     */
    private static function changedSomething(array $done): bool
    {
        unset($done['rate_calendar']);
        $done['expense_kinds'] = $done['expense_kinds']['given_way'] + $done['expense_kinds']['applied'];
        $done['subscription_observations'] = $done['subscription_observations']['written'];

        return array_sum($done) > 0;
    }

    /** @return array<string, mixed> */
    private function everyPass(): array
    {
        return [
            'location_tree' => $this->recomputeLocationTree(),
            'brands' => $this->assignBrands(),
            'brands_on_lines' => self::brandsOntoLines($this->connection->id),
            'denormalised_dates' => $this->refreshDenormalisedDates(),
            // After the lines were given their account.
            'accounts_that_carry_tax' => AccountsThatCarryTax::mark((int) $this->connection->id),
            'rates_of_the_own_currency' => $this->quoteAgainstTheOwnCurrency(),
            'rate_calendar' => $this->rebuildRateCalendar(),
            'uom_tree_factors' => $this->normaliseUnitTree(),
            'uom_reference_names' => $this->nameUnitReferences(),
            'relinked_references' => $this->relinkReferences(),
            'expense_kinds' => $this->kindsOfExpenses(),
            'subscription_observations' => $this->observeSubscriptions(),
        ];
    }

    /**
     * Record what each subscription is worth today — V3 §17.
     *
     * The only pass here that *adds* a measurement rather than deriving one from rows already
     * present, and it is here for the same reason as the others: it can only be done once
     * `sales_orders` has landed. Odoo keeps no history of a subscription's amount, so a comparison
     * over time is possible only because this ran yesterday. See `SubscriptionObserver` for what
     * is recorded, and `SubscriptionCoverage` for how a reader is told which periods it covers.
     *
     * @return array{observed: bool, observed_on: ?string, subscriptions: int, written: int, reason: ?string}
     */
    public function observeSubscriptions(): array
    {
        return (new SubscriptionObserver($this->connection))->observe();
    }

    /**
     * Give new postings the kind that was approved here for their account, and let what Odoo says by
     * now stand over it.
     *
     * After the postings were given their account and what Odoo says of it.
     *
     * @return array{given_way: int, applied: int}
     */
    public function kindsOfExpenses(): array
    {
        return app(KindsApplied::class)->afterSync($this->connection);
    }

    /**
     * Give every unit of measure the name of its category's reference unit.
     *
     * Two quantities can be added only inside one unit category, and the sum is expressed in
     * that category's reference unit — the one Odoo types `reference`, whose factor is 1. The analytics engine needs
     * that unit's *name* to say what a converted total is counted in, and reaching it in SQL
     * means a self-join on every quantity query. Odoo changes it about as often as it changes
     * the definition of a kilogram, so it is derived once per sync and stored.
     *
     * A category with no reference unit — which should not happen, and does if a sync was
     * interrupted mid-model — leaves the name null, and the engine then reports a mixed-unit
     * total as unconvertible rather than inventing a label for it.
     */
    public function nameUnitReferences(): int
    {
        return DB::update(<<<'SQL'
            update units_of_measure as u
               set reference_name = r.name
              from units_of_measure as r
             where r.odoo_connection_id = u.odoo_connection_id
               and coalesce(r.unit_group, 'category:' || r.category_odoo_id)
                 = coalesce(u.unit_group, 'category:' || u.category_odoo_id)
               and (
                    -- Up to 18.0: the category's reference unit.
                    (r.reference_uom_odoo_id is null and (r.uom_type = 'reference' or r.factor = 1))
                    -- 19.0: the root of the unit tree, once it is of size one.
                 or (r.reference_uom_odoo_id is not null and r.odoo_id = r.reference_uom_odoo_id and r.factor_inv = 1)
               )
               and u.odoo_connection_id = ?
               and coalesce(u.unit_group, 'category:' || u.category_odoo_id) is not null
               and (u.reference_name is distinct from r.name)
        SQL, [$this->connection->id]);
    }

    /**
     * Express every Odoo 19 unit in its root unit.
     *
     * Odoo 19's `factor` is a unit's size relative to "factor one", and the root of a unit
     * tree is of size one in every standard database (its `relative_factor` defaults to 1).
     * Where an owner has given a root some other size, the mapper's figure is in an abstract
     * unit nobody can name; dividing by the root's own factor puts it back in the root unit,
     * which is what a converted total is then labelled with. A root of size one is unchanged.
     */
    public function normaliseUnitTree(): int
    {
        return DB::update(<<<'SQL'
            update units_of_measure as u
               set factor_inv = u.absolute_factor / r.absolute_factor
              from units_of_measure as r
             where r.odoo_connection_id = u.odoo_connection_id
               and r.odoo_id = u.reference_uom_odoo_id
               and u.odoo_connection_id = ?
               and u.absolute_factor > 0
               and r.absolute_factor > 0
               and u.factor_inv is distinct from round(u.absolute_factor / r.absolute_factor, 12)
        SQL, [$this->connection->id]);
    }

    /**
     * Fill local links that were left empty because their target had not synced yet.
     *
     * A line is mirrored with Odoo's id for its partner, product or unit alongside the local
     * link. When the target model failed to synchronise — as `res.partner` and `uom.uom` did
     * against Odoo 19 — the link is written as null and Odoo's id is kept. Once a retry
     * brings the target in, this joins the two back up. It only ever fills a null: a link
     * that is already set is never changed, and nothing is guessed — a row whose target is
     * still missing stays null.
     */
    public function relinkReferences(): int
    {
        $pairs = [
            // [table, local link, Odoo id column, target table]
            ['sales_orders', 'partner_id', 'partner_odoo_id', 'partners'],
            ['purchase_orders', 'partner_id', 'partner_odoo_id', 'partners'],
            ['invoices', 'partner_id', 'partner_odoo_id', 'partners'],
            ['invoices', 'fiscal_position_id', 'fiscal_position_odoo_id', 'fiscal_positions'],
            ['payments', 'partner_id', 'partner_odoo_id', 'partners'],
            ['shipments', 'partner_id', 'partner_odoo_id', 'partners'],
            ['accounting_entry_lines', 'partner_id', 'partner_odoo_id', 'partners'],
            ['sales_order_items', 'product_id', 'product_odoo_id', 'products'],
            ['sales_order_items', 'uom_id', 'uom_odoo_id', 'units_of_measure'],
            ['purchase_order_items', 'product_id', 'product_odoo_id', 'products'],
            ['purchase_order_items', 'uom_id', 'uom_odoo_id', 'units_of_measure'],
            ['invoice_items', 'product_id', 'product_odoo_id', 'products'],
            ['invoice_items', 'uom_id', 'uom_odoo_id', 'units_of_measure'],
            ['inventory_movements', 'product_id', 'product_odoo_id', 'products'],
            ['inventory_movements', 'uom_id', 'uom_odoo_id', 'units_of_measure'],
            ['inventory_balances', 'product_id', 'product_odoo_id', 'products'],
            ['inventory_lots', 'product_id', 'product_odoo_id', 'products'],
            ['products', 'uom_id', 'uom_odoo_id', 'units_of_measure'],
            ['invoice_taxes', 'tax_id', 'tax_odoo_id', 'taxes'],
            ['invoice_taxes', 'tax_group_id', 'tax_group_odoo_id', 'tax_groups'],
            ['taxes', 'tax_group_id', 'tax_group_odoo_id', 'tax_groups'],
        ];

        $filled = 0;

        foreach ($pairs as [$table, $local, $odoo, $target]) {
            if (! Schema::hasColumn($table, $local) || ! Schema::hasColumn($table, $odoo)) {
                continue;
            }

            // Every name here is this class's own literal, never input.
            $filled += DB::update(<<<SQL
                UPDATE {$table} AS t
                   SET {$local} = r.id
                  FROM {$target} AS r
                 WHERE r.odoo_connection_id = t.odoo_connection_id
                   AND r.odoo_id = t.{$odoo}
                   AND t.odoo_connection_id = ?
                   AND t.{$local} IS NULL
                   AND t.{$odoo} IS NOT NULL
            SQL, [$this->connection->id]);
        }

        return $filled;
    }

    /**
     * Re-derive the day-by-day exchange rate calendar the SQL conversion path joins against.
     *
     * A sync that brings in one new rate row changes which rate applies on every later day,
     * so the calendar is rebuilt rather than appended to. Until it is rebuilt it reports
     * itself stale and the engine converts in PHP instead — slower, same figures — so this
     * pass is an optimisation being restored, never a correctness step. A failure is
     * therefore not allowed to fail the cycle: it leaves the slow path in place.
     *
     * Returns the number of calendar rows built, or -1 when the rebuild itself failed.
     */
    public function rebuildRateCalendar(): int
    {
        $calendar = RateCalendar::make();

        if ($calendar->isFresh()) {
            return 0;
        }

        try {
            return $calendar->rebuild()['rows'];
        } catch (\Throwable $e) {
            report($e);

            return -1;
        }
    }

    /**
     * Set the rates of an Odoo 14 against the company's own currency.
     *
     * That release only says how much of a currency one unit of the first currency buys. A rate between
     * two currencies is the one divided by the other on the same day, and which rate counts on a day is
     * read as Odoo reads it: the company's own before a shared one, the latest up to that day, and one
     * where the currency has none. A shared rate is quoted against the first company's currency, as it is
     * everywhere here. It cannot be done while they arrive, because the own currency may come last.
     */
    public function quoteAgainstTheOwnCurrency(): int
    {
        return DB::update(<<<'SQL'
            with quoted as (
                select r.id, r.rate_as_given,
                       coalesce((
                           select own.rate_as_given
                             from currency_rates as own
                            where own.odoo_connection_id = r.odoo_connection_id
                              and own.currency_code = r.base_currency_code
                              and own.rate_as_given is not null
                              and (own.company_key in (r.company_key, 0) or (r.company_key = 0 and own.company_id = (
                                  select c.id from companies as c
                                   where c.odoo_connection_id = r.odoo_connection_id and c.is_active
                                   order by c.odoo_id limit 1
                              )))
                              and own.rate_date <= r.rate_date
                            order by own.company_key desc, own.rate_date desc
                            limit 1
                       ), 1) as own_rate
                  from currency_rates as r
                 where r.odoo_connection_id = ?
                   and r.rate_as_given is not null
            )
            update currency_rates as r
               set rate = round(q.rate_as_given / q.own_rate, 12),
                   inverse_rate = round(q.own_rate / q.rate_as_given, 12),
                   updated_at = now()
              from quoted as q
             where q.id = r.id
               and r.rate is distinct from round(q.rate_as_given / q.own_rate, 12)
        SQL, [$this->connection->id]);
    }

    /**
     * Say which warehouse a place of an Odoo 14 belongs to.
     *
     * Later releases say it, and find it the same way: the warehouse whose own tree the place stands in.
     * Only where the account does not say it, because a place without a warehouse is an answer too.
     */
    private function placeLocationsInWarehouses(): int
    {
        $says = OdooCapability::query()
            ->where('odoo_connection_id', $this->connection->id)
            ->where('model', 'stock.location')
            ->first();

        if ($says === null || blank($says->fields) || $says->hasField('warehouse_id')) {
            return 0;
        }

        return DB::update(<<<'SQL'
            with recursive beneath as (
                select w.id as warehouse_id, w.view_location_odoo_id as odoo_id, 0 as steps
                  from warehouses as w
                 where w.odoo_connection_id = ?
                   and w.active
                   and w.view_location_odoo_id is not null
                union all
                select b.warehouse_id, l.odoo_id, b.steps + 1
                  from beneath as b
                  join inventory_locations as l on l.parent_odoo_id = b.odoo_id
                 where l.odoo_connection_id = ?
                   and b.steps < 60
            ), nearest as (
                select distinct on (odoo_id) odoo_id, warehouse_id from beneath order by odoo_id, steps
            )
            update inventory_locations as l
               set warehouse_id = n.warehouse_id
              from nearest as n
             where l.odoo_connection_id = ?
               and l.odoo_id = n.odoo_id
               and l.warehouse_id is distinct from n.warehouse_id
        SQL, [$this->connection->id, $this->connection->id, $this->connection->id]);
    }

    /**
     * Mark which locations are leaves.
     *
     * A location is a leaf when no other active location names it as parent. Only leaf
     * internal locations are summed for physical stock — summing a parent 'view' location
     * together with its children double counts every unit beneath it.
     */
    public function recomputeLocationTree(): int
    {
        $connectionId = $this->connection->id;

        // Everything is a leaf unless something stands beneath it, and a 'view' location is never
        // physical stock, whether or not it has children.
        $updated = DB::update(<<<'SQL'
            UPDATE inventory_locations AS l
               SET is_leaf = said.is_leaf
              FROM (
                    SELECT one.id, one.usage IS DISTINCT FROM 'view' AND NOT EXISTS (
                               SELECT 1
                                 FROM inventory_locations AS c
                                WHERE c.odoo_connection_id = one.odoo_connection_id
                                  AND c.parent_odoo_id = one.odoo_id
                                  AND c.active = true
                           ) AS is_leaf
                      FROM inventory_locations AS one
                     WHERE one.odoo_connection_id = ?
                   ) AS said
             WHERE said.id = l.id
               AND l.is_leaf IS DISTINCT FROM said.is_leaf
        SQL, [$connectionId]);

        $updated += $this->placeLocationsInWarehouses();

        // Keep the denormalised usage on quants in step with the location tree, and the warehouse of a
        // quant whose own release does not name one.
        $updated += DB::update(<<<'SQL'
            UPDATE inventory_balances AS b
               SET location_usage = l.usage,
                   inventory_location_id = l.id,
                   warehouse_id = COALESCE(b.warehouse_id, l.warehouse_id)
              FROM inventory_locations AS l
             WHERE l.odoo_connection_id = b.odoo_connection_id
               AND l.odoo_id = b.location_odoo_id
               AND b.odoo_connection_id = ?
               AND (b.location_usage IS DISTINCT FROM l.usage
                    OR b.inventory_location_id IS NULL
                    OR (b.warehouse_id IS NULL AND l.warehouse_id IS NOT NULL))
        SQL, [$connectionId]);

        return $updated;
    }

    /**
     * Assign products to locally-defined brands.
     *
     * Odoo has no first-class brand field, so brands live here and are matched by rule.
     * Rules are evaluated in ascending priority; the first match wins. A product whose
     * brand was set by hand (brand_locked) is never overwritten by a rule.
     *
     * Nothing here is ever written back to Odoo.
     */
    public function assignBrands(): int
    {
        $rules = ProductBrandMapping::query()
            ->where('is_active', true)
            ->orderBy('priority')
            ->get();

        if ($rules->isEmpty()) {
            return 0;
        }

        $assigned = 0;

        foreach ($rules as $rule) {
            $query = DB::table('products')
                ->where('odoo_connection_id', $this->connection->id)
                ->where('brand_locked', false)
                ->whereNull('product_brand_id');

            $value = $rule->match_value;

            $query = match ($rule->match_type) {
                'sku_prefix' => $query->where('default_code', 'like', $value.'%'),
                'name_contains' => $query->where('name', 'ilike', '%'.$value.'%'),
                // The number of a category is another category in the next account.
                'category' => $rule->odoo_connection_id === $this->connection->id
                    ? $query->where('category_odoo_id', (int) $value)
                    : null,
                // So is every other number Odoo gives, and this kind of rule names no account.
                'odoo_field' => str_ends_with((string) $rule->match_field, '_id') ? null : $query->where($rule->match_field ?: 'default_code', 'ilike', '%'.$value.'%'),
                default => null,
            };

            if ($query === null) {
                continue;
            }

            $assigned += $query->update([
                'product_brand_id' => $rule->product_brand_id,
                'updated_at' => now(),
            ]);
        }

        return $assigned;
    }

    /**
     * Give the lines of every document the brand their product has now.
     *
     * The brand is kept on the line so that a report by brand needs no join. It follows the product
     * however the product came by it: from a rule, by hand, or by losing the one it had. Run at the
     * end of every synchronisation, and for the products of one act right after it.
     *
     * @param  list<int>|null  $productIds  only the lines of these
     */
    public static function brandsOntoLines(int $connectionId, ?array $productIds = null): int
    {
        $written = 0;
        $only = $productIds === null ? '' : 'AND p.id = ANY(?::bigint[])';

        foreach (['sales_order_items', 'invoice_items', 'purchase_order_items'] as $table) {
            $written += DB::update(<<<SQL
                UPDATE {$table} AS i
                   SET product_brand_id = p.product_brand_id
                  FROM products AS p
                 WHERE p.id = i.product_id
                   AND i.odoo_connection_id = ?
                   AND i.product_brand_id IS DISTINCT FROM p.product_brand_id
                   {$only}
            SQL, [$connectionId, ...($productIds === null ? [] : ['{'.implode(',', array_map(intval(...), $productIds)).'}'])]);
        }

        return $written;
    }

    /**
     * Repair denormalised values that depend on a parent synced in a later pass.
     *
     * A line can arrive before its order on a busy database. Rather than fail the row, the
     * mapper writes what it has and this pass fills in the rest.
     */
    public function refreshDenormalisedDates(): int
    {
        $connectionId = $this->connection->id;

        $fixed = DB::update(<<<'SQL'
            UPDATE sales_order_items AS i
               SET order_date = o.date_order,
                   sales_order_id = o.id
              FROM sales_orders AS o
             WHERE o.odoo_connection_id = i.odoo_connection_id
               AND o.odoo_id = i.order_odoo_id
               AND i.odoo_connection_id = ?
               AND (i.order_date IS DISTINCT FROM o.date_order)
        SQL, [$connectionId]);

        // Odoo writes the order and leaves its lines as they were when the day, the company or the
        // currency of an order is corrected, so the lines are not read again and follow it here.
        $fixed += DB::update(<<<'SQL'
            UPDATE purchase_order_items AS i
               SET order_date = o.date_order,
                   company_id = o.company_id,
                   currency_code = o.currency_code,
                   purchase_order_id = o.id
              FROM purchase_orders AS o
             WHERE o.odoo_connection_id = i.odoo_connection_id
               AND o.odoo_id = i.order_odoo_id
               AND i.odoo_connection_id = ?
               AND (i.order_date IS DISTINCT FROM o.date_order
                    OR i.company_id IS DISTINCT FROM o.company_id
                    OR i.currency_code IS DISTINCT FROM o.currency_code
                    OR i.purchase_order_id IS DISTINCT FROM o.id)
        SQL, [$connectionId]);

        // `company_id`, `sign` and `invoice_id` are repaired here too, and the guard names
        // every column the statement sets.
        //
        // It did not. The guard was `invoice_date IS DISTINCT FROM … OR move_state IS DISTINCT
        // FROM …`, so a line whose `invoice_id` pointed at ANOTHER ACCOUNT's invoice that
        // happened to share a date and a state was never visited at all; and `company_id` and
        // `sign` were absent from the SET list, so even a visited row kept the wrong company
        // stamp and the wrong credit-note direction for good. Lines written while the mapper
        // preloads keyed the mirror on `odoo_id` alone are exactly the rows in that state, and
        // nothing short of a mirror reset would have corrected them.
        //
        // A guard that covers the whole SET list repairs them and still writes nothing when
        // there is nothing to repair, which is what makes running it every cycle affordable.
        $fixed += DB::update(<<<'SQL'
            UPDATE invoice_items AS i
               SET invoice_date = v.invoice_date,
                   move_state = v.state,
                   move_type = v.move_type,
                   company_id = v.company_id,
                   sign = CASE WHEN v.move_type IN ('out_refund', 'in_refund') THEN -1 ELSE 1 END,
                   invoice_id = v.id
              FROM invoices AS v
             WHERE v.odoo_connection_id = i.odoo_connection_id
               AND v.odoo_id = i.move_odoo_id
               AND i.odoo_connection_id = ?
               AND (i.invoice_date IS DISTINCT FROM v.invoice_date
                    OR i.move_state IS DISTINCT FROM v.state
                    OR i.move_type IS DISTINCT FROM v.move_type
                    OR i.company_id IS DISTINCT FROM v.company_id
                    OR i.invoice_id IS DISTINCT FROM v.id
                    OR i.sign IS DISTINCT FROM CASE WHEN v.move_type IN ('out_refund', 'in_refund') THEN -1 ELSE 1 END)
        SQL, [$connectionId]);

        // An order belongs to the customer that gets invoiced, not to the contact that
        // placed it. SalesOrderMapper reads that from the partner mirror, which leaves two
        // gaps for this pass to close: an order read before its contact was mirrored, and
        // every order already in the mirror from before the mapper drew the distinction —
        // Odoo will not touch those again, so nothing else would ever go back for them.
        $fixed += DB::update(<<<'SQL'
            UPDATE sales_orders AS o
               SET commercial_partner_odoo_id = p.commercial_partner_odoo_id
              FROM partners AS p
             WHERE p.odoo_connection_id = o.odoo_connection_id
               AND p.odoo_id = o.partner_odoo_id
               AND o.odoo_connection_id = ?
               AND p.commercial_partner_odoo_id IS NOT NULL
               AND o.commercial_partner_odoo_id IS DISTINCT FROM p.commercial_partner_odoo_id
        SQL, [$connectionId]);

        // Ledger lines gain their invoice link once the document has landed.
        $fixed += DB::update(<<<'SQL'
            UPDATE accounting_entry_lines AS l
               SET invoice_id = v.id
              FROM invoices AS v
             WHERE v.odoo_connection_id = l.odoo_connection_id
               AND v.odoo_id = l.move_odoo_id
               AND l.odoo_connection_id = ?
               AND l.invoice_id IS NULL
        SQL, [$connectionId]);

        /*
         * ...and their copy of the move's state and kind, from whichever table mirrors the move. Up to
         * Odoo 15 a line does not say what kind of entry it is in, so the kind is only ever filled in.
         *
         * `accounting_entry_lines.move_state` is a denormalised copy of the header's state,
         * written once by AccountingEntryLineMapper from `parent_state` and, until this
         * statement, repaired by nothing. Odoo does not touch a line when the move it belongs
         * to is cancelled or reset to draft — the state lives on the header — so the lines kept
         * saying `posted` until something else happened to re-read them.
         *
         * What the owner saw: a cancellation in Odoo left the receivable, its ageing bucket and
         * ledger revenue including the voided document, while net invoiced sales beside them on
         * the same screen excluded it. Two headline numbers disagreeing by the cancelled amount,
         * and a receivables figure money gets chased against.
         *
         * The sibling copy on `invoice_items` has been repaired above since it was written; this
         * is the same repair for the ledger. Both predicates carry `odoo_connection_id`: two
         * installations number their moves independently, so a join on `odoo_id` alone would
         * take the other account's state.
         */
        foreach (['accounting_entries', 'invoices'] as $header) {
            $fixed += DB::update(<<<SQL
                UPDATE accounting_entry_lines AS l
                   SET move_state = h.state,
                       move_type = COALESCE(l.move_type, h.move_type)
                  FROM {$header} AS h
                 WHERE h.odoo_connection_id = l.odoo_connection_id
                   AND h.odoo_id = l.move_odoo_id
                   AND h.company_id = l.company_id
                   AND l.odoo_connection_id = ?
                   AND (l.move_state IS DISTINCT FROM h.state
                        OR (l.move_type IS NULL AND h.move_type IS NOT NULL))
            SQL, [$connectionId]);
        }

        // ...and what the chart of accounts says of their account, where it was read later or has
        // changed since. Odoo does not touch a line when somebody gives its account another type,
        // so without this the lines already read keep the old one, those read afterwards carry the
        // new one, and a statement shows one account in two places.
        $fixed += DB::transaction(static function () use ($connectionId): int {
            $moved = DB::update(<<<'SQL'
                UPDATE accounting_entry_lines AS l
                   SET accounting_account_id = a.id,
                       account_code = a.code,
                       account_type = a.account_type,
                       internal_group = a.internal_group
                  FROM accounting_accounts AS a
                 WHERE a.odoo_connection_id = l.odoo_connection_id
                   AND a.odoo_id = l.account_odoo_id
                   AND l.odoo_connection_id = ?
                   AND (l.accounting_account_id IS DISTINCT FROM a.id
                        OR l.account_code IS DISTINCT FROM a.code
                        OR l.account_type IS DISTINCT FROM a.account_type
                        OR l.internal_group IS DISTINCT FROM a.internal_group)
            SQL, [$connectionId]);

            // A line that brings a tax to an account is not to be read before the account says so.
            if ($moved > 0) {
                AccountsThatCarryTax::mark($connectionId);
            }

            return $moved;
        });

        return $fixed;
    }

    /**
     * Seed the default brand rules from SKU prefixes the catalogue actually uses.
     * Only ever creates what is missing; never renames or deletes the owner's own brands.
     */
    public static function seedBrandsFromSkuPrefixes(OdooConnection $connection): int
    {
        $prefixes = DB::table('products')
            ->where('odoo_connection_id', $connection->id)
            ->whereNotNull('default_code')
            ->selectRaw("split_part(default_code, '-', 1) AS prefix, count(*) AS n")
            ->groupBy('prefix')
            ->havingRaw('count(*) >= 3')
            ->orderByDesc('n')
            ->limit(40)
            ->pluck('prefix');

        $created = 0;

        foreach ($prefixes as $prefix) {
            if (! is_string($prefix) || strlen($prefix) < 2 || strlen($prefix) > 12) {
                continue;
            }

            $brand = ProductBrand::firstOrCreate(
                ['slug' => strtolower($prefix)],
                ['name' => $prefix, 'is_active' => true],
            );

            if ($brand->wasRecentlyCreated) {
                $created++;
            }

            ProductBrandMapping::firstOrCreate(
                [
                    'product_brand_id' => $brand->id,
                    'match_type' => 'sku_prefix',
                    'match_value' => $prefix.'-',
                ],
                ['priority' => 100, 'is_active' => true],
            );
        }

        return $created;
    }
}
