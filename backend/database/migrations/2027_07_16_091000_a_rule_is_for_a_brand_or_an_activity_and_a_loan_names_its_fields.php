<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const ONE = 'CREATE UNIQUE INDEX workforce_policies_one_of_a_kind ON workforce_policies (office_id, coalesce(act, \'\'), coalesce(data, \'\'), coalesce(department_id, 0)%s) WHERE ended_at IS NULL';

    public function up(): void
    {
        Schema::table('workforce_policies', static function (Blueprint $table): void {
            // For work about this brand alone.
            $table->foreignId('brand_id')->nullable()->constrained('strategy_brands')->restrictOnDelete();
            // For work about this activity alone, by its key in `ActivityRegistry`.
            $table->string('activity', 80)->nullable();
            $table->index('brand_id');
        });
        DB::statement('DROP INDEX workforce_policies_one_of_a_kind');
        DB::statement(sprintf(self::ONE, ', coalesce(brand_id, 0), coalesce(activity, \'\')'));

        Schema::table('workforce_grants', static function (Blueprint $table): void {
            // The kinds of data that may be read with it, of `Governance\FieldsLent`. None named means all.
            $table->jsonb('fields')->default('[]');
        });
        DB::statement("ALTER TABLE workforce_grants ADD CONSTRAINT workforce_grants_fields_are_a_list CHECK (jsonb_typeof(fields) = 'array')");
    }

    public function down(): void
    {
        Schema::table('workforce_grants', static fn (Blueprint $table) => $table->dropColumn('fields'));
        // A rule for one brand is none for all of them, and the release before knows no other: it stays on record as over.
        DB::statement('DROP INDEX workforce_policies_one_of_a_kind');
        DB::statement("UPDATE workforce_policies SET ended_at = now(), ended_by = set_by, ended_because = 'Another release' WHERE ended_at IS NULL AND num_nonnulls(brand_id, activity) > 0");
        Schema::table('workforce_policies', static fn (Blueprint $table) => $table->dropColumn(['brand_id', 'activity']));
        DB::statement(sprintf(self::ONE, ''));
    }
};
