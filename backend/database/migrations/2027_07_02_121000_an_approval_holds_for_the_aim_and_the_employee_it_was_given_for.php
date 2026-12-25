<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** What was approved of a piece of work: its aim, and the employee who had it. Changed since, it is asked for anew. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_orders', static function (Blueprint $table): void {
            $table->string('approved_as', 90)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('workforce_orders', static function (Blueprint $table): void {
            $table->dropColumn('approved_as');
        });
    }
};
