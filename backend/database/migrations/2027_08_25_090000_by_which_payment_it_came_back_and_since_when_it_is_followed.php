<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enterprise_leaks', static function (Blueprint $table): void {
            // What was there already when it was first suspected. Only what is there beyond it came in since.
            $table->decimal('was_there', 20, 6)->nullable();
            // `{sale: amount}`: of which sale or bill each part of `recovered` is, so that one payment is counted once.
            $table->jsonb('came_by')->default('{}');
        });
        DB::statement("ALTER TABLE enterprise_leaks ADD CONSTRAINT enterprise_leaks_came_by_shaped CHECK (jsonb_typeof(came_by) = 'object' AND (was_there IS NULL OR was_there >= 0))");
        DB::statement('UPDATE enterprise_leaks SET was_there = greatest(0, expected - suspected) WHERE suspected IS NOT NULL');

        // What had come in of it when the improvement took hold of it: that is not its result.
        Schema::table('enterprise_improvement_links', static fn (Blueprint $table) => $table->decimal('came_before', 20, 6)->nullable());

        // What was laid before the board, so that a yes is to that and to nothing else.
        Schema::table('enterprise_improvements', static fn (Blueprint $table) => $table->char('asked_digest', 64)->nullable());
    }

    public function down(): void
    {
        Schema::table('enterprise_improvements', static fn (Blueprint $table) => $table->dropColumn('asked_digest'));
        Schema::table('enterprise_improvement_links', static fn (Blueprint $table) => $table->dropColumn('came_before'));
        Schema::table('enterprise_leaks', static fn (Blueprint $table) => $table->dropColumn(['was_there', 'came_by']));
    }
};
