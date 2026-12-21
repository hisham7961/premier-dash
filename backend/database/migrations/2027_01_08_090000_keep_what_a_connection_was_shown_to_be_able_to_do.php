<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a connection was last shown to be able to do, and when it was shown.
 *
 * `health_state` said `healthy` and `verified_at` carried a timestamp, and between them they
 * recorded that one probe had not thrown. The owner's second account sat under that tick while
 * every field discovery failed. The capability ladder now asks the eight
 * questions separately, and the answers have to outlive the request that asked them: a health
 * tick whose evidence is gone is the same tick as before.
 *
 * Two columns, because the two facts are different. The ladder says WHAT was shown; the timestamp
 * says WHEN, and an answer from three weeks ago is a different thing from one taken just now. A
 * connection that has never been asked has null in both, and the screens say so rather than
 * presenting an empty ladder as a passing one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            // The rungs as the ladder published them: capability, state, required, both detail
            // sentences. Stored whole rather than as a set of booleans, because the sentence that
            // says WHY a rung failed is the part an owner can act on.
            $table->json('capability_ladder')->nullable()->after('version_info');

            // Separate from `verified_at`, which is the read-only guarantee's own marker and
            // means something else. Nothing reads one for the other.
            $table->timestamp('capabilities_checked_at')->nullable()->after('capability_ladder');
        });
    }

    public function down(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropColumn(['capability_ladder', 'capabilities_checked_at']);
        });
    }
};
