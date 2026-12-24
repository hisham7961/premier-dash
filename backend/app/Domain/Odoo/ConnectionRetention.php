<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

use App\Domain\Support\AccountVersion;
use App\Models\OdooConnection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * What a connection holds, and what it would cost to remove it.
 *
 * Every foreign key that references `odoo_connections.id` is ON DELETE CASCADE — 39 of them
 * — and `companies` is one of them, with 33 more cascading keys of its own. So
 * `$connection->delete()` would take out every mirrored invoice, payment, order, customer
 * and product of that account, and with them the owner's OWN work: sales targets, inventory
 * thresholds, notification rules, tax settings, tax category assignments, and which staff
 * could see which company. One statement, no prompt, nothing recoverable.
 *
 * V3 §9 says deleting a connection must not silently delete its data, and asks for a
 * separate explicit retention or deletion workflow with safeguards. This is that workflow,
 * and it has two answers rather than one:
 *
 *   KEEP THE DATA — disable the connection. Nothing is read from Odoo for it again; every
 *   mirrored row stays exactly where it is and keeps reading correctly, because the rows are
 *   addressed by `(odoo_connection_id, odoo_id)` and that id still resolves. This is the
 *   right answer for an account the owner has stopped using but whose history still matters.
 *   There is deliberately no way to drop the connection row and keep its rows: the row IS
 *   the provenance those records are required to preserve (V3 §13).
 *
 *   DELETE THE DATA — purge the mirror explicitly, then remove the connection. Two separate
 *   authorised steps, in that order, each confirmed. The model refuses to be deleted while
 *   it still holds anything, so there is no path — HTTP, console or tinker — where the
 *   cascade fires as a side effect of something else.
 */
final class ConnectionRetention
{
    /**
     * Every table keyed by `odoo_connection_id`, except the connection itself.
     *
     * `ConnectionRetentionTest::the_table_list_covers_every_table_keyed_by_a_connection`
     * compares this, together with {@see self::CONNECTION_RECORD_TABLES}, with the live schema,
     * so a table added later cannot quietly escape the inventory and be deleted without ever
     * being counted.
     *
     * @var list<string>
     */
    public const SCOPED_TABLES = [
        'document_papers', 'bank_statement_lines', 'bank_statements',
        'accounting_reconciliations', 'accounting_entry_lines', 'accounting_entries',
        'invoice_taxes', 'invoice_items', 'invoices', 'payments',
        // Before `sales_orders`, whose cascade would otherwise take the observations with it
        // mid-purge and leave the count in the returned inventory describing rows that an
        // earlier statement had already removed.
        'subscription_observations', 'subscription_observation_runs',
        'sales_order_items', 'sales_orders', 'purchase_order_items', 'purchase_orders',
        'inventory_movements', 'shipments', 'inventory_balances', 'inventory_lots',
        'inventory_locations', 'warehouses',
        'product_company_costs', 'products', 'product_categories', 'partners',
        'taxes', 'tax_groups', 'fiscal_positions', 'journals', 'accounting_accounts',
        // `currencies` beside the rates it prices: both are res.currency's, and both belong to
        // the account that published them, since the migration that gave the table an
        // odoo_connection_id so one account's administrator could not rewrite another's
        // precision. A row no account claims — the column is nullable — is not this account's
        // and is left alone by the purge's own `where odoo_connection_id = ?`.
        'currencies', 'currency_rates', 'units_of_measure', 'subscription_plans',
        // Before `companies`, for the same reason the observations are before `sales_orders`:
        // a reconciliation line is keyed to a company and would be taken by its cascade.
        'reconciliation_checks', 'reconciliation_runs',
        'sync_completeness_checks', 'sync_errors', 'sync_jobs', 'sync_checkpoints',
        'sync_runs', 'odoo_capabilities',
        // Last: 33 further cascading keys hang off it, which is the point of listing it here.
        'companies',
    ];

    /**
     * Tables that describe the connection rather than hold anything under it.
     *
     * Keyed by `odoo_connection_id` like the rest, and deleted with the connection like the
     * rest, but deliberately NOT part of the mirror: a host approval is a security record about
     * where this account may connect, not a row of the owner's business. Keeping it out of
     * `holdsData()` matters, because otherwise a connection that was added and approved and has
     * never synchronised anything would report that it holds data and refuse to be removed until
     * the owner "purged" a single approval row. The inventory exists so the choice is made with
     * accurate numbers; one of its numbers meaning something else would defeat it.
     *
     * Still purged, and still counted — under its own heading, where it reads as what it is.
     *
     * @var list<string>
     */
    public const CONNECTION_RECORD_TABLES = [
        'odoo_host_approvals',
        'odoo_private_destinations',
        'quality_findings_kept',
    ];

    /**
     * Tables that name a connection as a FILTER and survive its removal.
     *
     * A dashboard the owner arranged is their own work, and §38 lets them point one at a single
     * connection the way it can be pointed at a single company. That key is `nullOnDelete`, not
     * `cascadeOnDelete`: removing the connection widens the dashboard back to everything the
     * reader may see, and keeps the layout they built.
     *
     * Listed so the schema check still accounts for every `odoo_connection_id` in the database,
     * and listed apart so the purge never touches it: counting a dashboard as mirrored data
     * would have the owner "purge" their own screens to remove an account, and cascading it
     * would delete work Odoo never held.
     *
     * The same holds for the rule that gives the products of one category a brand: the owner made it.
     * Without its account it matches nothing, and the page of brands says so.
     *
     * @var list<string>
     */
    public const CONNECTION_FILTER_TABLES = [
        'dashboards',
        'product_brand_mappings',
    ];

    /**
     * Tables that hold the owner's own LEGAL work and cascade away with the connection.
     *
     * V4's `legal_entity_companies` is the only one so far. It says that a legal entity and one
     * Odoo-mirrored company are the same business, and it carries `odoo_connection_id` as
     * provenance, cascading. So it fits none of the three lists above:
     *
     *   Not {@see self::SCOPED_TABLES}: a link is not mirrored from Odoo. Odoo has never heard
     *   of it, a resync cannot restore it, and counting it as mirrored data would make
     *   `holdsData()` report a never-synchronised connection as holding business records — the
     *   same mis-reporting the `odoo_host_approvals` note above exists to avoid.
     *
     *   Not {@see self::CONNECTION_RECORD_TABLES}: it describes a business, not where this
     *   account may connect.
     *
     *   Not {@see self::CONNECTION_FILTER_TABLES}: that list's contract is "survives its
     *   removal". This key cascades, so it does not.
     *
     * Reported under its own heading, and refused under its own message, because what is lost is
     * specific and nobody expects it: the legal entity itself survives — it is not keyed on any
     * connection — but its route to that account's books does not, and an entity whose only
     * verified link was in this account becomes unreachable to every reader who held it only
     * through that company. §29 asks that provenance be explicit; silently dropping the one row
     * that records it is the opposite.
     *
     * @var list<string>
     */
    public const LEGAL_IDENTITY_TABLES = [
        'legal_entity_companies',
    ];

    /**
     * Local configuration that is NOT Odoo's and would go with the companies: the owner's own
     * work, reported separately because losing it is the part nobody expects.
     *
     * @var list<string>
     */
    public const LOCAL_CONFIGURATION_TABLES = [
        'sales_targets', 'inventory_thresholds', 'notification_rules',
        'company_tax_settings', 'company_tax_setting_versions', 'tax_category_assignments', 'user_company_access',
        'company_business_activities',
    ];

    /**
     * Legal work that rests on a mirrored row and is evidence: a product's file in a market, a
     * recall, what a shipment was, the invoice behind an agreement, what was filed and paid. And what
     * the guardians of the strategic center found in a set of books, with what was decided about it.
     *
     * Their keys restrict, so a purge stops at the first of them. They are counted beforehand and
     * the purge is refused in words, instead of failing with the database's. Nothing here deletes
     * one: an account nobody uses any more is disabled, and its rows stay where they are.
     *
     * Each is a table, the column that reaches the mirror, the mirrored table, and what it is called.
     *
     * @var list<array{0: string, 1: string, 2: string, 3: string}>
     */
    public const LEGAL_RECORDS = [
        ['product_compliance_profiles', 'company_id', 'companies', 'product files'],
        ['product_formulations', 'company_id', 'companies', 'product compositions'],
        ['product_claims', 'company_id', 'companies', 'product claims'],
        ['product_adverse_events', 'company_id', 'companies', 'adverse event reports'],
        ['product_recalls', 'company_id', 'companies', 'product recalls'],
        ['product_parties', 'company_id', 'companies', 'product parties'],
        ['product_sites', 'company_id', 'companies', 'manufacturing sites'],
        ['product_site_certificates', 'company_id', 'companies', 'site certificates'],
        ['supply_classifications', 'product_id', 'products', 'supply classifications'],
        ['cross_border_facts', 'invoice_id', 'invoices', 'cross-border descriptions'],
        ['intercompany_arrangement_evidence', 'invoice_id', 'invoices', 'invoices attached to an agreement'],
        ['intercompany_arrangement_evidence', 'payment_id', 'payments', 'payments attached to an agreement'],
        ['legal_filings', 'company_id', 'companies', 'filings'],
        ['legal_tax_adjustments', 'company_id', 'companies', 'tax adjustments'],
        ['legal_tax_place_figures', 'company_id', 'companies', 'figures of a place that taxes the profit'],
        ['legal_tax_payments', 'company_id', 'companies', 'tax payments'],
        ['legal_tax_book_entries', 'company_id', 'companies', 'taxes tied to an entry in the books'],
        ['legal_tax_refund_claims', 'company_id', 'companies', 'tax refund claims'],
        ['legal_tax_liability_events', 'company_id', 'companies', 'assessments and other changes to a tax'],
        ['legal_standing_tasks', 'company_id', 'companies', 'repeating tasks'],
        ['consolidation_group_companies', 'company_id', 'companies', 'consolidation groups'],
        ['strategy_incidents', 'book_id', 'companies', 'incidents of the autopilot'],
    ];

    /**
     * What this account holds right now.
     *
     * @return array{mirror: array<string, int>, mirror_total: int, connection_records: array<string, int>, connection_records_total: int, local_configuration: array<string, int>, local_configuration_total: int, legal_identity: array<string, int>, legal_identity_total: int, legal_records: array<string, int>, legal_records_total: int, legal_entities_losing_their_last_company: list<array{id:int, name:string}>, companies: list<array{id:int, name:string}>}
     */
    public static function inventory(OdooConnection $connection): array
    {
        $companyIds = DB::table('companies')->where('odoo_connection_id', $connection->id)->pluck('id')->all();

        $mirror = [];

        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            $count = DB::table($table)->where('odoo_connection_id', $connection->id)->count();

            if ($count > 0) {
                $mirror[$table] = $count;
            }
        }

        $records = [];

        foreach (self::CONNECTION_RECORD_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            $count = DB::table($table)->where('odoo_connection_id', $connection->id)->count();

            if ($count > 0) {
                $records[$table] = $count;
            }
        }

        $legal = [];

        foreach (self::LEGAL_IDENTITY_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            $count = DB::table($table)->where('odoo_connection_id', $connection->id)->count();

            if ($count > 0) {
                $legal[$table] = $count;
            }
        }

        $local = [];

        foreach (self::LOCAL_CONFIGURATION_TABLES as $table) {
            if ($companyIds === [] || ! Schema::hasTable($table) || ! Schema::hasColumn($table, 'company_id')) {
                continue;
            }

            $count = DB::table($table)->whereIn('company_id', $companyIds)->count();

            if ($count > 0) {
                $local[$table] = $count;
            }
        }

        $evidence = self::legalRecords($connection);

        return [
            'mirror' => $mirror,
            'mirror_total' => array_sum($mirror),
            'connection_records' => $records,
            'connection_records_total' => array_sum($records),
            'local_configuration' => $local,
            'local_configuration_total' => array_sum($local),
            'legal_identity' => $legal,
            'legal_identity_total' => array_sum($legal),
            'legal_records' => $evidence,
            'legal_records_total' => array_sum($evidence),
            'legal_entities_losing_their_last_company' => self::entitiesLosingTheirLastCompany($connection),
            'companies' => DB::table('companies')
                ->where('odoo_connection_id', $connection->id)
                ->orderBy('sequence')
                ->get(['id', 'name'])
                ->map(fn (object $c): array => ['id' => (int) $c->id, 'name' => (string) $c->name])
                ->all(),
        ];
    }

    /**
     * The legal evidence that rests on this account's rows, by what it is called.
     *
     * @return array<string, int>
     */
    public static function legalRecords(OdooConnection $connection): array
    {
        $held = [];

        foreach (self::LEGAL_RECORDS as [$table, $column, $mirror, $called]) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $count = DB::table($table)
                ->whereIn($column, DB::table($mirror)->where('odoo_connection_id', $connection->id)->select('id'))
                ->count();

            if ($count > 0) {
                $held[$called] = $count;
            }
        }

        return $held;
    }

    /** Why the data of this account cannot be purged, or null when it can. */
    public static function whyItIsKept(OdooConnection $connection, string $locale = 'en'): ?string
    {
        $held = self::legalRecords($connection);
        // In Arabic the number follows the name, because the noun after one changes with the number.
        $counted = static fn (string $what, int $count): string => $locale === 'ar'
            ? __('odoo.removal.records.'.$what, locale: 'ar').' '.number_format($count)
            : number_format($count).' '.$what;

        return $held === [] ? null : (string) __('odoo.removal.legal_records', [
            'name' => $connection->name,
            'what' => implode($locale === 'ar' ? '، ' : ', ', array_map($counted, array_keys($held), $held)),
        ], $locale);
    }

    /**
     * Legal entities whose ONLY live company route runs through this account.
     *
     * Not every entity with a link here: one that also holds a verified company in another Odoo
     * account keeps a route, and one a reader was granted directly was never reached through a
     * company at all. This is the list whose members become unreachable to everyone who held
     * them only through this account's companies — which is the number the owner has to see
     * before choosing, and the reason `assertSafeToDelete()` refuses.
     *
     * Counts live links only (`proposed` or `verified`): an unlinked row is already history.
     *
     * @return list<array{id:int, name:string}>
     */
    public static function entitiesLosingTheirLastCompany(OdooConnection $connection): array
    {
        if (! Schema::hasTable('legal_entity_companies') || ! Schema::hasTable('legal_entities')) {
            return [];
        }

        return DB::table('legal_entity_companies as mine')
            ->join('legal_entities as e', 'e.id', '=', 'mine.legal_entity_id')
            ->where('mine.odoo_connection_id', $connection->id)
            ->whereIn('mine.link_state', ['proposed', 'verified'])
            ->whereNotExists(fn ($q) => $q
                ->from('legal_entity_companies as other')
                ->whereColumn('other.legal_entity_id', 'mine.legal_entity_id')
                ->where('other.odoo_connection_id', '!=', $connection->id)
                ->whereIn('other.link_state', ['proposed', 'verified']))
            ->distinct()
            ->orderBy('e.id')
            ->get(['e.id', 'e.name'])
            ->map(fn (object $r): array => ['id' => (int) $r->id, 'name' => (string) $r->name])
            ->all();
    }

    /**
     * Whether this account holds any live legal link.
     *
     * Deliberately NOT folded into {@see self::holdsData()}, whose contract is "holds mirrored
     * Odoo data" and whose answer gates `purge()`. Two predicates, because the two refusals say
     * different things and have different remedies: mirrored rows are purged, a legal link is
     * ended through the Legal & Compliance Center by whoever is entitled to decide it.
     *
     * As the schema stands, a live link always implies a mirrored company — a link needs one, and
     * `companies` is itself a mirror table — so `holdsData()` is true wherever this is, and this
     * predicate never decides a refusal on its own. It is checked FIRST all the same, because the
     * two messages are not interchangeable: "3 mirrored rows, purge them" tells the owner to do
     * something that silently takes the legal links with it. And it is the backstop for the day a
     * link exists without a mirrored company beside it — §5 already allows a legal entity whose
     * books are kept elsewhere.
     */
    public static function holdsLegalIdentity(OdooConnection $connection): bool
    {
        if (! Schema::hasTable('legal_entity_companies')) {
            return false;
        }

        return DB::table('legal_entity_companies')
            ->where('odoo_connection_id', $connection->id)
            ->whereIn('link_state', ['proposed', 'verified'])
            ->exists();
    }

    public static function holdsData(OdooConnection $connection): bool
    {
        foreach (self::SCOPED_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            if (DB::table($table)->where('odoo_connection_id', $connection->id)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Delete this account's mirrored rows, and the local configuration that hangs off its
     * companies. Odoo is not contacted and nothing is written to it.
     *
     * One transaction: a purge that half-finished would leave orders without their lines and
     * a dashboard quietly reporting smaller numbers.
     *
     * @return array{mirror: array<string, int>, mirror_total: int, connection_records: array<string, int>, connection_records_total: int, local_configuration: array<string, int>, local_configuration_total: int, legal_identity: array<string, int>, legal_identity_total: int, legal_records: array<string, int>, legal_records_total: int, legal_entities_losing_their_last_company: list<array{id:int, name:string}>, companies: list<array{id:int, name:string}>}
     */
    public static function purge(OdooConnection $connection): array
    {
        if (($why = self::whyItIsKept($connection)) !== null) {
            throw new RuntimeException($why);
        }

        $inventory = self::inventory($connection);

        DB::transaction(function () use ($connection): void {
            // Legal links first, for the reason the observations come before `sales_orders`:
            // `legal_entity_companies.company_id` cascades too, so once `companies` goes the rows
            // are gone and this statement would find nothing to delete. Deleting them here keeps
            // the purge's own account of what it removed truthful.
            foreach ([...self::LEGAL_IDENTITY_TABLES, ...self::SCOPED_TABLES, ...self::CONNECTION_RECORD_TABLES] as $table) {
                if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                    continue;
                }

                DB::table($table)->where('odoo_connection_id', $connection->id)->delete();
            }
        });

        AccountVersion::raise((int) $connection->id);

        // Its history is gone, so the claim that history was fully imported goes with it.
        $connection->forceFill([
            'initial_sync_completed_at' => null,
            'verified_at' => null,
            'health_state' => 'unknown',
            'last_error' => null,
            'last_error_code' => null,
        ])->save();

        return $inventory;
    }

    /**
     * Refuse to let a connection be deleted while it still holds anything.
     *
     * Registered on the model's `deleting` event, so it guards every path rather than one
     * controller: a console script, a tinker session and a future endpoint are all stopped
     * the same way.
     */
    public static function assertSafeToDelete(OdooConnection $connection): void
    {
        if (self::holdsLegalIdentity($connection)) {
            $orphaned = self::entitiesLosingTheirLastCompany($connection);

            throw new RuntimeException(sprintf(
                "Connection '%s' is still named by live legal company links (%s). Deleting it would "
                .'drop them, and Odoo cannot restore what it never held%s. '
                .'End those links in the Legal & Compliance Center, or purge this connection\'s data, '
                .'which removes them with the companies they point at.',
                $connection->name,
                number_format(DB::table('legal_entity_companies')
                    ->where('odoo_connection_id', $connection->id)
                    ->whereIn('link_state', ['proposed', 'verified'])
                    ->count()),
                $orphaned === []
                    ? ''
                    : sprintf(
                        '; %s would be left with no company at all (%s)',
                        count($orphaned) === 1 ? '1 legal entity' : count($orphaned).' legal entities',
                        implode(', ', array_column($orphaned, 'name')),
                    ),
            ));
        }

        if (! self::holdsData($connection)) {
            return;
        }

        $inventory = self::inventory($connection);

        throw new RuntimeException(sprintf(
            "Connection '%s' still holds mirrored rows (rows: %s, tables: %d)%s. "
            .'Deleting it would cascade through all of them. Disable the connection to keep its data, '
            .'or purge the data explicitly first.',
            $connection->name,
            number_format($inventory['mirror_total']),
            count($inventory['mirror']),
            $inventory['local_configuration_total'] > 0
                ? sprintf(
                    ', and local configuration (rows: %s, of %s)',
                    number_format($inventory['local_configuration_total']),
                    implode(', ', array_keys($inventory['local_configuration'])),
                )
                : '',
        ));
    }
}
