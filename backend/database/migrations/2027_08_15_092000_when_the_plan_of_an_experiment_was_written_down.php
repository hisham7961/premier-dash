<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Chance shows something only where the rule was written before the first day. So the moment the plan was last written is
 * kept: a draft was last touched when its plan was, and of what is begun already nobody can say it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enterprise_experiments', static function (Blueprint $table): void {
            $table->timestampTz('planned_at', 6)->nullable();
        });
        DB::statement("update enterprise_experiments set planned_at = updated_at where state = 'drafted'");
    }

    public function down(): void
    {
        Schema::table('enterprise_experiments', static function (Blueprint $table): void {
            $table->dropColumn('planned_at');
        });
    }
};
