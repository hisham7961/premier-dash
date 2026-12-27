<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A platform tells the same purchases by click, by view and in several windows. Which of them counts is said with the claim. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fabric_ad_claims', static fn (Blueprint $table) => $table->boolean('is_counted')->nullable());
    }

    public function down(): void
    {
        Schema::table('fabric_ad_claims', static fn (Blueprint $table) => $table->dropColumn('is_counted'));
    }
};
