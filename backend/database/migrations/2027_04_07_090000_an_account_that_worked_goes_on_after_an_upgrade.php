<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * An account that was being read before the upgrade is read after it, and nobody has to press anything.
 *
 * ## Where the permission to reach its host came from
 *
 * An installation that names its hosts in `ODOO_ALLOWED_HOSTS` had no row in `odoo_authorized_hosts`,
 * so the page could not say who allowed the host of the account that works. Each such host gets one
 * row whose origin is the server. It names nobody, because nobody authorised it by name, and it is no
 * permission of its own: the server's list still decides, as before. A row somebody wrote is left as
 * it is, a withdrawn one too.
 *
 * ## What this release asks of an account that an earlier one did not
 *
 * Whether it can discover fields and read companies and records, and what its Odoo user may do. An
 * account set up now answers that before its first synchronisation. One that already brought records
 * across would have stood still until somebody tested it, so it is marked, and the platform asks by
 * itself with the next reading. The mark goes with a full answer, with a refusal, or when the
 * account is given another key or address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_authorized_hosts', function (Blueprint $table): void {
            $table->string('origin', 16)->default('person');
        });

        DB::statement("alter table odoo_authorized_hosts add constraint odoo_authorized_hosts_origin_known
            check (origin in ('person', 'server') and (origin = 'person' or authorized_by is null))");

        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->timestampTz('carried_over_at')->nullable();
        });

        // In SQL and with the comparison written out here, so that a later change to a class cannot
        // change what this did.
        $named = array_filter(array_map(static fn (mixed $host): string => strtolower(trim((string) $host)), (array) config('odoo.allowed_hosts', [])));

        foreach (DB::table('odoo_connections')->pluck('base_url') as $address) {
            $host = strtolower((string) parse_url((string) $address, PHP_URL_HOST));
            $allowed = array_filter($named, static fn (string $name): bool => $name === $host
                || (str_starts_with($name, '*.') && str_ends_with($host, substr($name, 1)) && strlen($host) > strlen($name) - 1));

            if ($host !== '' && $allowed !== []) {
                DB::table('odoo_authorized_hosts')->insertOrIgnore([
                    'host' => $host,
                    'origin' => 'server',
                    'authorized_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        DB::statement("update odoo_connections set carried_over_at = now()
            where provider = 'json2' and is_active
              and (verified_at is null or capability_ladder is null or coalesce(server_capabilities ->> 'read_only_confirmed', 'false') <> 'true')
              and exists (select 1 from sync_checkpoints
                  where sync_checkpoints.odoo_connection_id = odoo_connections.id
                    and sync_checkpoints.last_success_at is not null
                    and sync_checkpoints.cursor_write_date is not null
                    and coalesce(sync_checkpoints.step_key, '') <> 'companies')");
    }

    /** The rows go first: the release before this one would take them for permissions somebody gave. */
    public function down(): void
    {
        DB::table('odoo_authorized_hosts')->where('origin', 'server')->delete();
        DB::statement('alter table odoo_authorized_hosts drop constraint odoo_authorized_hosts_origin_known');

        Schema::table('odoo_authorized_hosts', static fn (Blueprint $table) => $table->dropColumn('origin'));
        Schema::table('odoo_connections', static fn (Blueprint $table) => $table->dropColumn('carried_over_at'));
    }
};
