<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A question ends with the engagement it was put under, and nobody took it back by hand then. The row says
 * why it ended. One without a reason was taken back by a person, as all of them were before.
 */
return new class extends Migration
{
    private const TABLES = ['legal_advice_reviews', 'legal_advice_requests'];

    public function up(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->string('withdrawn_because', 20)->nullable();
            });

            DB::statement("alter table {$name} add constraint {$name}_reason_known check (withdrawn_because is null or (state = 'withdrawn' and withdrawn_because in ('engagement_ended', 'not_opened')))");
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $name) {
            Schema::table($name, static function (Blueprint $table): void {
                $table->dropColumn('withdrawn_because');
            });
        }
    }
};
