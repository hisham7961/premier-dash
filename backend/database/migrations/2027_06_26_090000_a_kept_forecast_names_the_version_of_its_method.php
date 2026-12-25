<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A forecast kept before methods had numbers stays without one: which calculation it was is not on record. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_forecasts', static fn (Blueprint $table) => $table->string('method_version', 16)->nullable());
    }

    public function down(): void
    {
        Schema::table('strategy_forecasts', static fn (Blueprint $table) => $table->dropColumn('method_version'));
    }
};
