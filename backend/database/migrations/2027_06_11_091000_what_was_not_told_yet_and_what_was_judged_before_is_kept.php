<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * News of an incident stands on the incident until somebody was told, what was said of it before it came
 * back is kept, and a remedy or a forecast that cannot be measured yet says what it waits for.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_incidents', static function (Blueprint $table): void {
            $table->string('news', 8)->nullable();
            $table->jsonb('judged_before')->default('[]');
        });
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_news CHECK (news IS NULL OR news IN ('new', 'worse', 'back', 'due'))");
        DB::statement("UPDATE strategy_incidents SET news = 'new' WHERE told_at IS NULL AND state IN ('open', 'taken')");

        Schema::table('strategy_remedies', static fn (Blueprint $table) => $table->jsonb('waits')->nullable());
        Schema::table('strategy_forecasts', static fn (Blueprint $table) => $table->jsonb('waits')->nullable());

        // A member of a dimension is asked for by its number alone.
        DB::statement(<<<'SQL'
            UPDATE strategy_remedies SET measure_of = regexp_replace(measure_of::text, '"(product|category|country|sales_team|customer|supplier):', '"', 'g')::jsonb
            WHERE measure_of::text ~ '"(product|category|country|sales_team|customer|supplier):'
            SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE strategy_incidents DROP CONSTRAINT IF EXISTS strategy_incidents_news');
        Schema::table('strategy_incidents', static fn (Blueprint $table) => $table->dropColumn(['news', 'judged_before']));
        Schema::table('strategy_remedies', static fn (Blueprint $table) => $table->dropColumn('waits'));
        Schema::table('strategy_forecasts', static fn (Blueprint $table) => $table->dropColumn('waits'));
    }
};
