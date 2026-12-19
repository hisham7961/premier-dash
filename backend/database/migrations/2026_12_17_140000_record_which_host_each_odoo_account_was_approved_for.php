<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Per-connection host approval — V3 §12.
 *
 * §12 lists "explicit approval of custom hosts" among the protections a custom Odoo domain must
 * come with. Every other item on that list was already enforced by `HostGuard`: HTTPS only,
 * certificate validation, the port, the allowlist, DNS re-resolution at request time so a
 * rebinding attack is caught after the save as well as during it, and the cloud-metadata and
 * private-range blocks. The approval was the one clause with nothing behind it.
 *
 * What was missing is a record that **a person approved this host for this account**. The
 * allowlist is one environment variable, `ODOO_ALLOWED_HOSTS`, shared by every connection: to
 * add a second account on its own domain the owner edits that variable, and the moment they do,
 * the new host is reachable by *every* connection, including one whose key belongs to a
 * different company. Nothing recorded who widened it, when, or for which account.
 *
 * An approval is **a second gate, never a bypass.** `HostGuard` runs first and unchanged — the
 * allowlist, the port, the scheme, the resolved address — and the approval is then checked on
 * top of it. Approving a host adds it to no allowlist and makes nothing newly reachable; it can
 * only stop a request that the guard would otherwise have allowed.
 *
 * ## Why existing connections are recorded as grandfathered, not approved
 *
 * Enforcing this on a mirror that is already synchronising would stop the owner's live
 * connection at the next cycle, which is the one thing this work is not allowed to do. So every
 * connection that exists at migration time gets a row for the host it is already using, marked
 * `grandfathered`: the guard accepts it, so nothing stops, and the Integration Center can say
 * plainly that this host has never actually been approved by anyone. Recording it as an
 * approval with a null approver would have been a lie in a security record, which is a worse
 * thing to have than an awkward label.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('odoo_host_approvals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();

            // The host alone, lowercased, no scheme and no port: what the guard compares.
            $table->string('host', 255);

            // 'approved' — a person said yes, and `approved_by` names them.
            // 'grandfathered' — recorded from a connection that predates this table.
            $table->string('state', 24)->default('approved');

            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();

            // Why this host is reachable, in the owner's own words.
            $table->string('note', 500)->nullable();

            $table->timestamps();

            // One row per host per account, so approving twice is not two records to reason
            // about and revoking is unambiguous.
            $table->unique(['odoo_connection_id', 'host']);
            $table->index(['odoo_connection_id', 'revoked_at']);
        });

        // Every account that already exists keeps working, and says honestly that nobody
        // approved it. Done in SQL rather than through the model so that a later change to the
        // model's casts or its global scopes cannot change what this migration did.
        foreach (DB::table('odoo_connections')->select('id', 'base_url')->get() as $connection) {
            $host = strtolower((string) parse_url((string) $connection->base_url, PHP_URL_HOST));

            if ($host === '') {
                continue;
            }

            DB::table('odoo_host_approvals')->insert([
                'odoo_connection_id' => $connection->id,
                'host' => $host,
                'state' => 'grandfathered',
                'approved_by' => null,
                'approved_at' => null,
                'note' => 'Recorded when per-connection host approval was introduced, from the host this connection was already using. Nobody has approved it.',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('odoo_host_approvals');
    }
};
