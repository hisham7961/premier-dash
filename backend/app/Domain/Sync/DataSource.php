<?php

declare(strict_types=1);

namespace App\Domain\Sync;

use App\Models\AuditLog;
use App\Models\OdooConnection;
use App\Models\SyncJob;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where the figures on screen come from: the demo dataset, a live Odoo, or — after a switch
 * from one to the other without clearing the mirror — a mixture of both.
 *
 * The demo badge used to follow `PREMIER_DEMO_MODE`, an environment flag, so a deployment
 * reading live Odoo could still say "Demo data" (and one serving the mock could, in principle,
 * say nothing). It now follows the active connection's provider.
 *
 * "Mixed" is the case that matters most. Demo records are written into the same mirror tables
 * as live ones, keyed by the same (connection, Odoo id). A live sync overwrites the demo rows
 * whose ids it happens to read again and leaves every other one in place. Those leftovers
 * are recognisable: every live read stamps `synced_at`, so a row last stamped before the
 * connection went live has not been confirmed by the live Odoo since. Nothing here deletes
 * them; it reports them, and labels the data accordingly.
 */
final class DataSource
{
    /** The tables a demo leftover would show up in first, checked for the badge. */
    private const BADGE_TABLES = ['companies', 'partners', 'products', 'sales_orders', 'invoices', 'payments'];

    /** Every mirror table that stamps `synced_at`, for the full report. */
    public const MIRROR_TABLES = [
        'companies', 'currencies', 'currency_rates', 'accounting_accounts', 'journals',
        'tax_groups', 'taxes', 'fiscal_positions', 'partners', 'units_of_measure',
        'subscription_plans',
        'product_categories', 'products', 'product_company_costs', 'warehouses',
        'inventory_locations', 'inventory_lots', 'sales_orders', 'sales_order_items',
        'purchase_orders', 'purchase_order_items', 'invoices', 'invoice_items', 'invoice_taxes',
        'accounting_entries', 'accounting_entry_lines', 'payments', 'accounting_reconciliations',
        'shipments', 'inventory_movements', 'inventory_balances',
        'bank_statements', 'bank_statement_lines', 'document_papers',
    ];

    /** @param  list<int>|null  $accounts  as {@see describe()} takes them */
    public static function isDemo(?array $accounts = null): bool
    {
        return self::describe($accounts)['is_demo'];
    }

    /**
     * What the mirror as a whole is holding.
     *
     * This answers every `/auth/me`, and the badge it drives is a claim about the figures on
     * screen — all of them. It used to read `OdooConnection::active()` and describe that one
     * row, so with a demo account connected beside a live one it described whichever was
     * older and said nothing about the other: a dashboard combining both would be labelled
     * "live" while half of what it showed was invented. V3 §14 asks for strict separation
     * between demo and live data, and a badge that reports one account out of two is not
     * separation, it is a guess.
     *
     * So every ACTIVE account is asked, and the answers are folded:
     *
     *   every account on the demo fixtures            → demo
     *   every account live, none holding leftovers    → live
     *   anything else                                 → mixed
     *
     * A disabled account is not read from, so it does not colour the answer.
     *
     * Somebody who reads some of the accounts is answered from those alone. The name of an account is
     * itself a fact about the owner's business, and one they do not read is on no screen of theirs.
     *
     * @param  list<int>|null  $accounts  null for every one there is
     * @return array{provider: ?string, state: 'demo'|'live'|'mixed'|'unknown', is_demo: bool, live_since: ?string, connections: list<array{id:int, name:string, provider:string, state:string, live_since:?string}>}
     */
    public static function describe(?array $accounts = null): array
    {
        $connections = OdooConnection::activeConnections()
            ->filter(static fn (OdooConnection $connection): bool => $accounts === null || in_array((int) $connection->id, $accounts, true))
            ->values();

        if ($connections->isEmpty()) {
            $demo = (bool) config('premier.demo_mode');

            return [
                'provider' => null,
                'state' => $demo ? 'demo' : 'unknown',
                'is_demo' => $demo,
                'live_since' => null,
                'connections' => [],
            ];
        }

        $described = $connections->map(static fn (OdooConnection $connection): array => self::describeOne($connection))->all();

        $states = array_unique(array_column($described, 'state'));
        $providers = array_unique(array_column($described, 'provider'));

        // One shared state only when every account agrees; otherwise the mirror holds both
        // kinds of record at once, and that is what the badge has to say.
        $state = count($states) === 1 ? $states[array_key_first($states)] : 'mixed';

        $liveSince = collect($described)
            ->pluck('live_since')
            ->filter()
            ->sort()
            ->first();

        return [
            'provider' => count($providers) === 1 ? $providers[array_key_first($providers)] : 'mixed',
            'state' => $state,
            'is_demo' => $state !== 'live',
            // The earliest moment any account went live: the window demo leftovers could
            // predate anywhere in the mirror.
            'live_since' => $liveSince,
            'connections' => $described,
        ];
    }

    /**
     * What one account holds: `demo`, `live`, or `mixed` where it reads a live Odoo and records of the
     * demo data are still among its own.
     */
    public static function stateOf(OdooConnection $connection): string
    {
        return self::describeOne($connection)['state'];
    }

    /**
     * One account's own answer.
     *
     * @return array{id:int, name:string, provider:string, state:string, live_since:?string}
     */
    private static function describeOne(OdooConnection $connection): array
    {
        $base = ['id' => $connection->id, 'name' => (string) $connection->name, 'provider' => (string) $connection->provider];

        if ($connection->isMock()) {
            return $base + ['state' => 'demo', 'live_since' => null];
        }

        $liveSince = self::liveSince($connection);

        // Cached briefly: a leftover does not appear or vanish between two page loads.
        $mixed = $liveSince !== null && Cache::remember(
            "data-source:mixed:{$connection->id}:{$liveSince->getTimestamp()}",
            600,
            static fn (): bool => self::hasResidue($connection, $liveSince, self::BADGE_TABLES),
        );

        return $base + [
            'state' => $mixed ? 'mixed' : 'live',
            'live_since' => $liveSince?->toIso8601String(),
        ];
    }

    /**
     * Drop the cached demo-residue answer, so a sync that just replaced rows is reflected on
     * the next page load rather than up to ten minutes later.
     */
    public static function forget(OdooConnection $connection): void
    {
        $liveSince = self::liveSince($connection);

        if ($liveSince !== null) {
            Cache::forget("data-source:mixed:{$connection->id}:{$liveSince->getTimestamp()}");
        }
    }

    /**
     * When this connection started reading a real Odoo: the last switch to the live provider,
     * or failing a recorded switch, its first live sync run.
     */
    public static function liveSince(OdooConnection $connection): ?CarbonImmutable
    {
        $switched = AuditLog::query()
            ->where('action', 'odoo.provider_switched')
            ->where('subject_type', OdooConnection::class)
            ->where('subject_id', (string) $connection->id)
            ->orderByDesc('id')
            ->get(['context', 'created_at'])
            ->first(static fn (AuditLog $log): bool => (($log->context ?? [])['to'] ?? null) === 'json2');

        if ($switched?->created_at !== null) {
            return CarbonImmutable::parse($switched->created_at);
        }

        $firstLive = SyncJob::query()
            ->where('odoo_connection_id', $connection->id)
            ->where('provider', 'json2')
            ->min('started_at');

        return $firstLive !== null ? CarbonImmutable::parse($firstLive) : null;
    }

    /**
     * Rows per mirror table that no live read has confirmed since the connection went live.
     *
     * @param  list<string>|null  $tables
     * @return array<string, int>
     */
    public static function residue(OdooConnection $connection, ?CarbonImmutable $liveSince = null, ?array $tables = null): array
    {
        $liveSince ??= self::liveSince($connection);

        if ($liveSince === null) {
            return [];
        }

        $counts = [];

        foreach ($tables ?? self::MIRROR_TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'synced_at') || ! Schema::hasColumn($table, 'odoo_connection_id')) {
                continue;
            }

            $counts[$table] = DB::table($table)
                ->where('odoo_connection_id', $connection->id)
                ->where(static fn ($q) => $q->where('synced_at', '<', $liveSince)->orWhereNull('synced_at'))
                ->count();
        }

        return $counts;
    }

    /**
     * @param  list<string>  $tables
     */
    private static function hasResidue(OdooConnection $connection, CarbonImmutable $liveSince, array $tables): bool
    {
        foreach ($tables as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'synced_at')) {
                continue;
            }

            $exists = DB::table($table)
                ->where('odoo_connection_id', $connection->id)
                ->where('synced_at', '<', $liveSince)
                ->exists();

            if ($exists) {
                return true;
            }
        }

        return false;
    }
}
