<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What each Odoo server actually is, recorded rather than assumed.
 *
 * V3 §9 asks that every connection carry its own hosting type, edition, detected version,
 * API transport and source identity. The table held none of them: `version_info` is whatever
 * `testConnection()` last returned, as JSON, which is a transcript rather than something a
 * screen or a decision can read.
 *
 * Two of these are DECLARED and three are DETECTED, and the difference matters enough to be
 * in the column names' documentation rather than only in a comment somewhere:
 *
 *   hosting_type, edition  — declared by the owner. Odoo does not reliably tell a read-only
 *     integration user either one. `ir.module.module`, the only model that would answer the
 *     edition question, is restricted to the system group in Odoo's own ACLs, so a correctly
 *     minimal integration user is refused — which is already why the version probe falls back
 *     to "unknown". V3 §10 says not to assume an edition or hosting choice determines the
 *     installed modules, so these are labels for the owner's benefit; what the platform
 *     actually relies on stays the capability probe.
 *
 *   server_series, server_major, detected_at — detected, from the version probe, when it
 *     answers at all.
 *
 * `transport` is not added: the existing `provider` column already names it (`mock` or
 * `json2`), and a second column meaning the same thing is how the two drift apart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            // odoo_online | odoo_sh | self_hosted | other — declared, nullable while unknown.
            $table->string('hosting_type', 24)->nullable()->after('database_name');
            // enterprise | community — declared, nullable while unknown.
            $table->string('edition', 16)->nullable()->after('hosting_type');
            // '19.0' as Odoo reports it, and 19 for comparing.
            $table->string('server_series', 16)->nullable()->after('edition');
            $table->unsignedSmallInteger('server_major')->nullable()->after('server_series');
            $table->timestamp('server_detected_at')->nullable()->after('server_major');
            // A name for the source itself, distinct from the connection's label: two
            // connections can point at one Odoo database (a second key, a narrower user), and
            // without this nothing records that they are the same source.
            $table->string('source_identity', 120)->nullable()->after('base_url');

            $table->index('server_major');
        });

        // Nothing is backfilled. An existing connection's series is unknown until its next
        // connection test says otherwise, and writing a guess here — "it must be 19, that is
        // the only transport we have" — is exactly the claim V3 §10 says not to make.
    }

    public function down(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropIndex(['server_major']);
            $table->dropColumn([
                'hosting_type', 'edition', 'server_series', 'server_major',
                'server_detected_at', 'source_identity',
            ]);
        });
    }
};
