<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A sign is never changed, so which of them is the newest of its question stands with the opportunity. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_opportunities', static fn (Blueprint $table) => $table->jsonb('newest_signs')->default('{}'));
    }

    public function down(): void
    {
        Schema::table('strategy_opportunities', static fn (Blueprint $table) => $table->dropColumn('newest_signs'));
    }
};
