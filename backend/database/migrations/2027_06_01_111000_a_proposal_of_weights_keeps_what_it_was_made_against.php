<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_score_proposals', static function (Blueprint $table): void {
            // The parts the score had and the weights that held, as a fingerprint. Nothing where nobody wrote it down.
            $table->char('made_against', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('strategy_score_proposals', static function (Blueprint $table): void {
            $table->dropColumn('made_against');
        });
    }
};
