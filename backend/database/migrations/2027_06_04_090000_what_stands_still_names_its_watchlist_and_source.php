<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** A budget for one watchlist or one paid source stops that, so a pause says which one it is. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('research_pauses', static function (Blueprint $table): void {
            $table->unsignedBigInteger('watchlist_id')->nullable();
            $table->string('provider', 48)->nullable();
        });
        DB::statement('UPDATE research_pauses SET watchlist_id = b.watchlist_id, provider = b.provider FROM research_budgets b WHERE b.id = research_pauses.research_budget_id');
        DB::statement('DROP INDEX research_pauses_one_open');
        DB::statement("CREATE UNIQUE INDEX research_pauses_one_open ON research_pauses
            (legal_entity_id, (cause = 'person'), coalesce(module, ''), coalesce(watchlist_id, 0), coalesce(provider, '')) WHERE resumed_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX research_pauses_one_open');
        // One open pause for each kind of work is all the older index has room for. The first of them stays.
        DB::statement("UPDATE research_pauses SET resumed_at = now() WHERE resumed_at IS NULL AND id NOT IN
            (SELECT min(id) FROM research_pauses WHERE resumed_at IS NULL GROUP BY legal_entity_id, (cause = 'person'), coalesce(module, ''))");
        DB::statement("CREATE UNIQUE INDEX research_pauses_one_open ON research_pauses (legal_entity_id, (cause = 'person'), coalesce(module, '')) WHERE resumed_at IS NULL");
        Schema::table('research_pauses', static fn (Blueprint $table) => $table->dropColumn(['watchlist_id', 'provider']));
    }
};
