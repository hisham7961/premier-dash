<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One ledger of money for models and for paid sources of research.
 *
 * A row that names no company is what it was before: a question somebody asked the assistant. A budget
 * that names one bounds the rows of that company alone, and one that names none goes on bounding all.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_budgets', static function (Blueprint $table): void {
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->restrictOnDelete();
            $table->string('module', 32)->nullable();
            $table->unsignedBigInteger('watchlist_id')->nullable();
            $table->string('provider', 48)->nullable();
            $table->jsonb('paid_sources')->nullable();
            $table->unsignedBigInteger('limit_tokens')->nullable();
            $table->date('ends_on')->nullable();
            // What it was made of, by a person's decision. The two of the assistant were set by hand.
            $table->foreignId('research_budget_id')->nullable()->constrained('research_budgets')->restrictOnDelete();
            $table->foreignId('research_ceiling_id')->nullable()->constrained('research_ceilings')->cascadeOnDelete();
            $table->unique(['research_budget_id', 'period']);
            $table->unique(['research_ceiling_id', 'period']);
            $table->index('legal_entity_id');
        });

        DB::statement("ALTER TABLE ai_budgets
            ADD CONSTRAINT ai_budgets_scope_names_its_own CHECK (
                (scope IN ('global', 'user') AND num_nonnulls(legal_entity_id, module, watchlist_id, provider, research_budget_id, research_ceiling_id) = 0)
                OR (scope IN ('company', 'company_module') AND legal_entity_id IS NOT NULL AND research_budget_id IS NOT NULL AND user_id IS NULL)
                OR (scope IN ('module', 'group') AND legal_entity_id IS NULL AND research_ceiling_id IS NOT NULL AND user_id IS NULL)),
            ADD CONSTRAINT ai_budgets_period_known CHECK (period IN ('daily', 'monthly', 'run'))");

        Schema::table('ai_spend', static function (Blueprint $table): void {
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->restrictOnDelete();
            $table->string('module', 32)->nullable();
            $table->unsignedBigInteger('watchlist_id')->nullable();
            $table->string('provider', 48)->nullable();
            $table->string('run_key', 80)->nullable();
            // The most words the calls under way may take, for a limit in words.
            $table->unsignedBigInteger('tokens_held')->nullable();
            // What else was used: searches of the web, words served from a cache.
            $table->jsonb('units')->nullable();
            $table->index(['legal_entity_id', 'state', 'reserved_at']);
            $table->index('run_key');
        });
    }

    public function down(): void
    {
        DB::table('ai_budgets')->whereNotIn('scope', ['global', 'user'])->delete();
        DB::statement('ALTER TABLE ai_budgets DROP CONSTRAINT ai_budgets_scope_names_its_own, DROP CONSTRAINT ai_budgets_period_known');

        Schema::table('ai_spend', static function (Blueprint $table): void {
            $table->dropIndex(['legal_entity_id', 'state', 'reserved_at']);
            $table->dropIndex(['run_key']);
            $table->dropConstrainedForeignId('legal_entity_id');
            $table->dropColumn(['module', 'watchlist_id', 'provider', 'run_key', 'tokens_held', 'units']);
        });
        Schema::table('ai_budgets', static function (Blueprint $table): void {
            $table->dropUnique(['research_budget_id', 'period']);
            $table->dropUnique(['research_ceiling_id', 'period']);
            $table->dropConstrainedForeignId('research_ceiling_id');
            $table->dropConstrainedForeignId('research_budget_id');
            $table->dropConstrainedForeignId('legal_entity_id');
            $table->dropColumn(['module', 'watchlist_id', 'provider', 'paid_sources', 'limit_tokens', 'ends_on']);
        });
    }
};
