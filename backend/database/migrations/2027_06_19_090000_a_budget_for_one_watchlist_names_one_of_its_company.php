<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What bounds or stops the work of one watchlist points at a watchlist of the same company. A list is stopped and never deleted. */
return new class extends Migration
{
    private const TABLES = ['research_budgets', 'ai_budgets', 'research_pauses'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table) use ($name): void {
                $table->index(['watchlist_id', 'legal_entity_id'], $name.'_watchlist');
                $table->foreign(['watchlist_id', 'legal_entity_id'], $name.'_watchlist_of_the_company')->references(['id', 'legal_entity_id'])->on('strategy_watchlists')->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table) use ($name): void {
                $table->dropForeign($name.'_watchlist_of_the_company');
                $table->dropIndex($name.'_watchlist');
            });
        }
    }
};
