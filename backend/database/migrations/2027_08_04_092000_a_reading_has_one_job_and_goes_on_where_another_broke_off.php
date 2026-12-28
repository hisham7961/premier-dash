<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('connect_runs', static function (Blueprint $table): void {
            // The one job that may take it up next. Any other that comes for it finds nothing to do.
            $table->uuid('turn')->nullable();
            // The reading that broke off, whose question and place it took over.
            $table->unsignedBigInteger('goes_on_from')->nullable();
            $table->foreign(['goes_on_from', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('connect_runs')->restrictOnDelete();
            $table->index(['goes_on_from', 'legal_entity_id']);
        });
        Schema::table('connect_streams', static function (Blueprint $table): void {
            // When the clock last asked itself whether there is a hole to read, and whether nothing came for too long.
            // The one it looked at longest ago is next, whatever came of it.
            $table->timestampTz('holes_looked_at')->nullable();
            $table->timestampTz('late_looked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('connect_streams', static fn (Blueprint $table) => $table->dropColumn(['holes_looked_at', 'late_looked_at']));
        Schema::table('connect_runs', static function (Blueprint $table): void {
            $table->dropForeign(['goes_on_from', 'legal_entity_id']);
            $table->dropColumn(['turn', 'goes_on_from']);
        });
    }
};
