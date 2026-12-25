<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A draft can be written on by several people, and none of them approves it: they are kept beside the one who began
 * it. And a colleague who never said how they stand has said nothing, which is not the same as being available.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workforce_deployment_versions', static function (Blueprint $table): void {
            $table->jsonb('written_by')->default('[]');
            // Why it was refused, in the words of whoever did.
            $table->string('state_reason', 1000)->nullable();
        });
        DB::statement('UPDATE workforce_deployment_versions SET written_by = jsonb_build_array(made_by) WHERE approved_by IS DISTINCT FROM made_by');
        DB::statement('ALTER TABLE workforce_deployment_versions ADD CONSTRAINT workforce_deployment_versions_not_approved_by_a_writer CHECK (NOT (written_by @> to_jsonb(approved_by)))');

        Schema::table('workforce_people', static fn (Blueprint $table) => $table->timestampTz('standing_at')->nullable());
    }

    public function down(): void
    {
        Schema::table('workforce_people', static fn (Blueprint $table) => $table->dropColumn('standing_at'));
        DB::statement('ALTER TABLE workforce_deployment_versions DROP CONSTRAINT IF EXISTS workforce_deployment_versions_not_approved_by_a_writer');
        Schema::table('workforce_deployment_versions', static fn (Blueprint $table) => $table->dropColumn(['written_by', 'state_reason']));
    }
};
