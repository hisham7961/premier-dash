<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Whether a model can search the web while it answers, and what a provider asks for one search.
 *
 * Both may be empty, and empty is that nobody has established it. A search is charged apart from the
 * words, so one without a price is no more free than a model without a price is.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->boolean('supports_web_search')->nullable()->after('supports_transcription');
            $table->decimal('cost_per_web_search', 12, 6)->nullable()->after('cost_output_per_million');
        });

        DB::statement('alter table ai_models add constraint ai_models_a_search_costs_no_less_than_nothing check (cost_per_web_search >= 0)');
    }

    public function down(): void
    {
        Schema::table('ai_models', function (Blueprint $table): void {
            $table->dropColumn(['supports_web_search', 'cost_per_web_search']);
        });
    }
};
