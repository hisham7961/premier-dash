<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Whether a source tells of lines, items or claims at all is asked with every figure over them. */
return new class extends Migration
{
    private const PARTS = ['fabric_order_lines', 'fabric_payout_items', 'fabric_ad_claims'];

    public function up(): void
    {
        foreach (self::PARTS as $part) {
            Schema::table($part, static fn (Blueprint $table) => $table->index('connect_source_id'));
        }
    }

    public function down(): void
    {
        foreach (self::PARTS as $part) {
            Schema::table($part, static fn (Blueprint $table) => $table->dropIndex(['connect_source_id']));
        }
    }
};
