<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What a way out of an incident costs nobody can read anywhere: it is somebody's word, and says whose and of when. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_remedies', static function (Blueprint $table): void {
            $table->foreignId('cost_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('cost_at')->nullable();
            $table->index('cost_by');
        });
        DB::statement('ALTER TABLE strategy_remedies ADD CONSTRAINT strategy_remedies_cost_is_a_word CHECK (cost_by IS NULL OR (cost IS NOT NULL AND cost_at IS NOT NULL))');
    }

    public function down(): void
    {
        Schema::table('strategy_remedies', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('cost_by');
            $table->dropColumn('cost_at');
        });
    }
};
