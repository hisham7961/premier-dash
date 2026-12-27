<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** A number of an order can be given twice, one of a payment cannot. A line of a payout that has both keeps both. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('fabric_payout_items', static function (Blueprint $table): void {
            $table->string('order_number', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('fabric_payout_items', static function (Blueprint $table): void {
            $table->dropColumn('order_number');
        });
    }
};
