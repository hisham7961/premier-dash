<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One matter comes more than once: a competitor lowers one price today and all of them in half a year. An incident
 * keeps each time it holds, so that a verdict on one says nothing of the next.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_incidents', static function (Blueprint $table): void {
            $table->jsonb('events')->default('[]');
        });

        self::news("'new', 'worse', 'back', 'due', 'more'");

        // Whoever opened a question again did not answer it, so an open one names nobody who decided.
        foreach (['strategy_presence_findings', 'strategy_mentions'] as $table) {
            DB::table($table)->where('state', 'open')->whereNotNull('decided_by')->update(['decided_by' => null, 'decided_at' => null, 'because' => null]);
        }
    }

    public function down(): void
    {
        DB::table('strategy_incidents')->where('news', 'more')->update(['news' => 'back']);
        self::news("'new', 'worse', 'back', 'due'");
        Schema::table('strategy_incidents', static fn (Blueprint $table) => $table->dropColumn('events'));
    }

    private static function news(string $kinds): void
    {
        DB::statement('ALTER TABLE strategy_incidents DROP CONSTRAINT strategy_incidents_news');
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_news CHECK (news IS NULL OR news IN ({$kinds}))");
    }
};
