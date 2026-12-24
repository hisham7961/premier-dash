<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Off for every company until somebody turns it on. A row stays when it is turned off again. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_companies', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->unique()->constrained('legal_entities')->restrictOnDelete();
            $table->boolean('is_on')->default(false);
            $table->timestampTz('turned_at')->nullable();
            $table->foreignId('turned_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('turned_because')->nullable();
            // Stops the work nobody asked for. What is there is read as before.
            $table->boolean('is_paused')->default(false);
            $table->timestampTz('paused_at')->nullable();
            $table->foreignId('paused_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->text('paused_because')->nullable();
            $table->timestampsTz();

            $table->index('turned_by');
            $table->index('paused_by');
        });

        DB::statement('ALTER TABLE strategy_companies ADD CONSTRAINT strategy_companies_on_since CHECK (NOT is_on OR turned_at IS NOT NULL)');
        DB::statement('ALTER TABLE strategy_companies ADD CONSTRAINT strategy_companies_paused_since CHECK (NOT is_paused OR paused_at IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('strategy_companies');
    }
};
