<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A question that is open again was decided by nobody. Who decided it last, when and why stands in its history,
 * with what that answer took to be read.
 */
return new class extends Migration
{
    private const TABLES = ['strategy_presence_advice', 'strategy_presence_findings', 'strategy_mentions', 'strategy_market_gaps', 'strategy_markets', 'strategy_market_entries'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, static function (Blueprint $any): void {
                $any->jsonb('former_answers')->default('[]');
            });
        }

        // Advice came back by itself only after it had been done.
        DB::statement(<<<'SQL'
            UPDATE strategy_presence_advice SET former_answers = jsonb_build_array(jsonb_build_object('state', 'done', 'by', decided_by, 'at', decided_at, 'because', because, 'needs', needs)),
                decided_by = NULL, decided_at = NULL, because = NULL
            WHERE state IN ('proposed', 'past') AND decided_by IS NOT NULL
            SQL);
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            Schema::table($table, static fn (Blueprint $any) => $any->dropColumn('former_answers'));
        }
    }
};
