<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Beside the rule versions a scenario was last answered under: a treaty is approved and replaced in a
 * register of its own, and an answer that rested on one has to notice in the same way.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('what_if_scenarios', function (Blueprint $table): void {
            $table->jsonb('pinned_treaty_versions')->nullable();
        });

        DB::statement('ALTER TABLE what_if_scenarios ADD CONSTRAINT what_if_scenarios_only_a_legal_one_names_a_treaty
            CHECK (legal_scenario_type IS NOT NULL OR pinned_treaty_versions IS NULL)');
    }

    public function down(): void
    {
        Schema::table('what_if_scenarios', function (Blueprint $table): void {
            $table->dropColumn('pinned_treaty_versions');
        });
    }
};
