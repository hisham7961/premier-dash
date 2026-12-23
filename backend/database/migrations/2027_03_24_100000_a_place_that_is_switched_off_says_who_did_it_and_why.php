<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A place that is switched off brings no new duty to any company, so it says who did it, when and why.
 *
 * Whether it is in use was a column already. One switched off before this has no name and no reason
 * beside it, and is read as that and not given one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('jurisdictions', function (Blueprint $table): void {
            $table->timestampTz('switched_off_at')->nullable();
            $table->foreignId('switched_off_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('switched_off_because', 500)->nullable();
        });

        DB::statement(<<<'SQL'
            ALTER TABLE jurisdictions ADD CONSTRAINT jurisdictions_only_one_that_is_off_says_why CHECK (
                NOT is_active OR (switched_off_at IS NULL AND switched_off_by IS NULL AND switched_off_because IS NULL)
            )
        SQL);
        DB::statement(<<<'SQL'
            ALTER TABLE jurisdictions ADD CONSTRAINT jurisdictions_switched_off_on_a_day_for_a_reason CHECK (
                (switched_off_at IS NULL) = (switched_off_because IS NULL)
                AND (switched_off_because IS NULL OR btrim(switched_off_because) <> '')
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE jurisdictions DROP CONSTRAINT IF EXISTS jurisdictions_switched_off_on_a_day_for_a_reason');
        DB::statement('ALTER TABLE jurisdictions DROP CONSTRAINT IF EXISTS jurisdictions_only_one_that_is_off_says_why');

        Schema::table('jurisdictions', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('switched_off_by');
            $table->dropColumn(['switched_off_at', 'switched_off_because']);
        });
    }
};
