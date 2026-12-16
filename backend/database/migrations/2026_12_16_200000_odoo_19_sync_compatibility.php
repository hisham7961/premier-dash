<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Odoo 19 live-sync compatibility. Additive only: no column is dropped, no row is deleted,
 * and every existing value keeps its meaning.
 *
 *  - `units_of_measure` learns Odoo 19's unit tree. 19.0 removed `uom.category`, `factor_inv`
 *    and `uom_type`; a unit now points at the unit it is defined against (`relative_uom_id`,
 *    `relative_factor`) and Odoo stores `factor` as the unit's size in the root unit of its
 *    tree — the INVERSE of what `factor` meant up to 18.0. `unit_group` names the set of
 *    units that convert into each other under either scheme, so the analytics engine never
 *    has to know which version the mirror came from.
 *  - `sync_checkpoints` remembers whether the last failure was deterministic (a request
 *    Odoo will refuse again until it is corrected) or transient, so the scheduler stops
 *    re-sending a request that cannot succeed.
 *  - `sync_jobs` records the provider a run read from, so demo and live runs can always be
 *    told apart afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units_of_measure', function (Blueprint $table): void {
            $table->string('unit_group', 48)->nullable()->after('category_name');
            $table->unsignedBigInteger('relative_uom_odoo_id')->nullable()->after('unit_group');
            $table->decimal('relative_factor', 28, 12)->nullable()->after('relative_uom_odoo_id');
            $table->unsignedBigInteger('reference_uom_odoo_id')->nullable()->after('relative_factor');
            // Odoo 19's own `factor`, unchanged: how many root units one of this unit holds.
            $table->decimal('absolute_factor', 28, 12)->nullable()->after('reference_uom_odoo_id');
            $table->index(['odoo_connection_id', 'unit_group']);
        });

        // Every unit mirrored so far came from a category-based Odoo (or the demo dataset).
        DB::statement("UPDATE units_of_measure SET unit_group = 'category:' || category_odoo_id WHERE category_odoo_id IS NOT NULL AND unit_group IS NULL");

        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->string('last_failure_kind', 16)->nullable()->after('consecutive_failures');
            $table->string('last_error_code', 48)->nullable()->after('last_failure_kind');
        });

        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->string('provider', 16)->nullable();
            $table->string('stage', 24)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sync_jobs', function (Blueprint $table): void {
            $table->dropColumn(['provider', 'stage']);
        });

        Schema::table('sync_checkpoints', function (Blueprint $table): void {
            $table->dropColumn(['last_failure_kind', 'last_error_code']);
        });

        Schema::table('units_of_measure', function (Blueprint $table): void {
            $table->dropIndex(['odoo_connection_id', 'unit_group']);
            $table->dropColumn(['unit_group', 'relative_uom_odoo_id', 'relative_factor', 'reference_uom_odoo_id', 'absolute_factor']);
        });
    }
};
