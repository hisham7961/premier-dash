<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The reason a scheduled report did not come was kept in one language, whoever read it. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('report_schedules', static function (Blueprint $table): void {
            $table->string('last_reason_ar', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('report_schedules', static function (Blueprint $table): void {
            $table->dropColumn('last_reason_ar');
        });
    }
};
