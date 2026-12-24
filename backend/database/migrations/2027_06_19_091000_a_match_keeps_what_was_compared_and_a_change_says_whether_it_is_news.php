<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_item_matches', static function (Blueprint $table): void {
            // A digest of both sides as they stood when a person decided. Where it no longer agrees, the decision is looked at again.
            $table->char('compared', 64)->nullable();
        });

        Schema::table('strategy_rival_changes', static function (Blueprint $table): void {
            // False where somebody filled in what was long ago: it belongs to the history and nobody is told.
            $table->boolean('is_news')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('strategy_rival_changes', static fn (Blueprint $table) => $table->dropColumn('is_news'));
        Schema::table('strategy_item_matches', static fn (Blueprint $table) => $table->dropColumn('compared'));
    }
};
