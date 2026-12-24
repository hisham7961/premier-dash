<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When it was last the turn of a site or a channel to be read stands apart from when somebody last knocked there.
 * What a person decided about is kept in short, so that something else on the same page is something new.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_presence_places', function (Blueprint $table): void {
            $table->timestampTz('turn_at')->nullable();
        });
        Schema::table('strategy_presence_findings', function (Blueprint $table): void {
            $table->char('gist', 64)->nullable();
        });
        Schema::table('strategy_mentions', function (Blueprint $table): void {
            $table->char('gist', 64)->nullable();
            // The last time its page was asked for, also where nothing came of it.
            $table->timestampTz('looked_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('strategy_mentions', static fn (Blueprint $table) => $table->dropColumn(['gist', 'looked_at']));
        Schema::table('strategy_presence_findings', static fn (Blueprint $table) => $table->dropColumn('gist'));
        Schema::table('strategy_presence_places', static fn (Blueprint $table) => $table->dropColumn('turn_at'));
    }
};
