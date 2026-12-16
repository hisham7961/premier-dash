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
        'product_categories', 'products', 'product_company_costs', 'warehouses',
        'inventory_locations', 'inventory_lots', 'sales_orders', 'sales_order_items',
        'purchase_orders', 'purchase_order_items', 'invoices', 'invoice_items', 'invoice_taxes',
        'accounting_entries', 'accounting_entry_lines', 'payments', 'accounting_reconciliations',
        'shipments', 'inventory_movements', 'inventory_balances',
    ];

    public static function isDemo(): bool
    {
        return self::describe()['state'] !== 'live';
    }

    /**
     * @return array{provider: ?string, state: 'demo'|'live'|'mixed'|'unknown', is_demo: bool, live_since: ?string}
     */
    public static function describe(): array
    {
        $connection = OdooConnection::active();

        if ($connection === null) {
            $demo = (bool) config('premier.demo_mode');

            return ['provider' => null, 'state' => $demo ? 'demo' : 'unknown', 'is_demo' => $demo, 'live_since' => null];
        }

        if ($connection->isMock()) {
            return ['provider' => $connection->provider, 'state' => 'demo', 'is_demo' => true, 'live_since' => null];
        }

        $liveSince = self::liveSince($connection);

        // Cached briefly: this answers every /auth/me, and a leftover does not appear or
        // vanish between two page loads.
        $mixed = $liveSince !== null && Cache::remember(
            "data-source:mixed:{$connection->id}:{$liveSince->getTimestamp()}",
            600,
            static fn (): bool => self::hasResidue($connection, $liveSince, self::BADGE_TABLES),
        );

        return [
            'provider' => $connection->provider,
            'state' => $mixed ? 'mixed' : 'live',
            'is_demo' => $mixed,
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
