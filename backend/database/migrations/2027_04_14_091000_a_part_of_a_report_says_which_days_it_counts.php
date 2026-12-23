<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which days a part of a report counts, so that the entries of exactly those days are found behind it,
 * and which day a rate was given on, which can be earlier than the day it was used for.
 *
 * Reports from before say neither. They are read as they always were.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('consolidation_run_parts', function (Blueprint $table): void {
            // Null for everything there is up to the last of them.
            $table->date('counted_from')->nullable();
            $table->date('counted_to')->nullable();
        });

        Schema::table('consolidation_run_rates', function (Blueprint $table): void {
            $table->date('given_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('consolidation_run_parts', static fn (Blueprint $table) => $table->dropColumn(['counted_from', 'counted_to']));
        Schema::table('consolidation_run_rates', static fn (Blueprint $table) => $table->dropColumn('given_on'));
    }
};
