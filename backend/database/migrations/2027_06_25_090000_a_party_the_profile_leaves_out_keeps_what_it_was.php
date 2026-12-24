<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Somebody the approved profile leaves out is followed no more, and comes back as what they were once it does not. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('strategy_parties', static function (Blueprint $table): void {
            $table->string('left_out_from', 16)->nullable();
        });
    }

    public function down(): void
    {
        DB::table('strategy_parties')->whereNotNull('left_out_from')->update(['state' => DB::raw('left_out_from')]);
        Schema::table('strategy_parties', static function (Blueprint $table): void {
            $table->dropColumn('left_out_from');
        });
    }
};
