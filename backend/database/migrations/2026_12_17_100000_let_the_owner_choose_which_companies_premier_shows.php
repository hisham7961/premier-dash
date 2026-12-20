<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which companies the owner actually wants in Premier.
 *
 * V3 §9 lists "selected companies" among the things each connection must carry, and §11's
 * step 8 is "select the companies to import". Neither existed. Every company the sync found
 * was mirrored, scoped and offered in every picker, and an owner connecting an Odoo account
 * holding twelve companies when three matter had no way to say so.
 *
 * `companies.is_active` could not be that way of saying so: it is ODOO's answer, mirrored by
 * `CompanyMapper` from `res.company.active`, so anything the owner set there would be
 * overwritten by the next sync — silently, and only at whatever hour the scheduler next ran.
 * That is why this is a column of its own, owned locally, written by nothing in the sync
 * path. `CompanySelectionTest` syncs a company, deselects it, syncs again and checks that it
 * stayed deselected, because that is precisely the failure mode `is_active` has.
 *
 * Defaults to true. An existing installation sees exactly what it saw before, and deselecting
 * is a decision the owner makes rather than one they have to undo.
 *
 * Selection hides and excludes; it does not delete. A deselected company's mirrored rows stay
 * where they are, the same answer the Integration Center gives for a disabled connection, and
 * for the same reason: `(odoo_connection_id, odoo_id)` is the provenance V3 §13 requires those
 * records to keep.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->boolean('is_selected')->default(true)->after('is_active');
            $table->timestamp('deselected_at')->nullable()->after('is_selected');
            // Every scope resolution reads "which companies are selected", so it is worth an
            // index even at a dozen rows: it is on the path of every request.
            $table->index(['is_selected', 'sequence']);
        });
    }

    public function down(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            $table->dropIndex(['is_selected', 'sequence']);
            $table->dropColumn(['is_selected', 'deselected_at']);
        });
    }
};
