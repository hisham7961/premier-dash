<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Every page asks from which day to which a source tells of orders and of advertising. Without this it reads all of them for it. */
return new class extends Migration
{
    private const TABLES = ['fabric_orders', 'fabric_ad_days'];

    public function up(): void
    {
        foreach (self::TABLES as $one) {
            Schema::table($one, static fn (Blueprint $table) => $table->index(['connect_source_id', 'on_day']));
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $one) {
            Schema::table($one, static fn (Blueprint $table) => $table->dropIndex(['connect_source_id', 'on_day']));
        }
    }
};
