<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** On what terms a competitor shows its prices is said by somebody on a day, and may have been said in two ways of two who are one. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_rivals', static function (Blueprint $table): void {
            $table->foreignId('terms_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('terms_at')->nullable();
            // Which of the terms were said in two ways, until a person says which holds.
            $table->jsonb('terms_disputed')->default('[]');
            $table->index('terms_by');
        });
        DB::statement("ALTER TABLE strategy_rivals ADD CONSTRAINT strategy_rivals_terms_disputed_known CHECK (terms_disputed <@ '[\"tax\", \"shipping\"]'::jsonb)");
    }

    public function down(): void
    {
        Schema::table('strategy_rivals', static function (Blueprint $table): void {
            $table->dropConstrainedForeignId('terms_by');
            $table->dropColumn(['terms_at', 'terms_disputed']);
        });
    }
};
