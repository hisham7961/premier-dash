<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Who ends an experiment as soon as a difference shows can take an accident for a result. So the last day that was planned
 * stays beside the day it ended on. Of those that have ended already nobody can say it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('enterprise_experiments', static function (Blueprint $table): void {
            $table->date('planned_until')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('enterprise_experiments', static function (Blueprint $table): void {
            $table->dropColumn('planned_until');
        });
    }
};
