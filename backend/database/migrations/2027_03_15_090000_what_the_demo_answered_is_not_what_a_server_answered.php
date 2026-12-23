<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Take back what the demo data answered under the name of a server nobody asked.
 *
 * A test of an account that still showed demo data was answered by the demo, and its answer was kept as
 * the server's: its version, and that everything a synchronisation needs may be read. Such an account is
 * tested once more, and then its own server is asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::table('odoo_connections')->where('provider', 'mock')->update([
            'capability_ladder' => null,
            'capabilities_checked_at' => null,
            'server_capabilities' => null,
            'verified_at' => null,
            'version_info' => null,
            'server_series' => null,
            'server_major' => null,
            'server_detected_at' => null,
        ]);
    }

    /** What was taken back was never true, so there is nothing to put back. */
    public function down(): void {}
};
