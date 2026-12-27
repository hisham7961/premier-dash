<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** One line may speak of several things, "3 duties are late". What it held when it was put off is kept, so that a fourth brings it back. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_inbox_marks', static fn (Blueprint $table) => $table->jsonb('holds')->nullable());
    }

    public function down(): void
    {
        Schema::table('strategy_inbox_marks', static fn (Blueprint $table) => $table->dropColumn('holds'));
    }
};
