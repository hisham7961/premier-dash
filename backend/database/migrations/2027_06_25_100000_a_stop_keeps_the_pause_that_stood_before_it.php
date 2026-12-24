<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A stop takes the place of a pause without ending it: since when, by whom, why and until when it was set stays. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_companies', static function (Blueprint $table): void {
            $table->jsonb('pause_before_the_stop')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('strategy_companies', static function (Blueprint $table): void {
            $table->dropColumn('pause_before_the_stop');
        });
    }
};
