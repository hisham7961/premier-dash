<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Which parts of the compliance centre are on: for everybody, for a place, and for one legal entity.
 *
 * A row is a decision somebody took. No row means the part is on, which is how every part is
 * shipped, so an installation that never opens this page behaves as if the tables were not here.
 *
 * Two tables, because a legal entity's own decision is that entity's record and stands behind the
 * same scope as every other one, and a decision for everybody or for a place belongs to no entity.
 * The names of the parts are declared in code and not checked here: one more part would otherwise be
 * a change to the database.
 *
 * Reversible: nothing but the decisions themselves goes with the tables, and without them every
 * part is on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_module_switches', function (Blueprint $table): void {
            $table->id();
            $table->string('module', 32);
            // Empty for the whole installation. Restricted, because a place removed from under a
            // decision would turn "off in this country" into "off everywhere".
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->boolean('is_on');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();
        });

        // One decision for each part in each place, and one for the whole installation.
        DB::statement('CREATE UNIQUE INDEX legal_module_switches_one_per_place ON legal_module_switches (module, COALESCE(jurisdiction_id, 0))');

        Schema::create('legal_entity_module_switches', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('module', 32);
            $table->boolean('is_on');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'module']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_entity_module_switches');
        Schema::dropIfExists('legal_module_switches');
    }
};
