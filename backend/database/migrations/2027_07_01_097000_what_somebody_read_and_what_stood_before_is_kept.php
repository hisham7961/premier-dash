<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A department and a colleague are counted at each change, so that a form that was opened before is known. A
 * suspended employee keeps what it was suspended from, which is what whoever may only stop puts back. And a version
 * that was approved on the tests of an earlier one keeps which one that was.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['workforce_departments', 'workforce_people'] as $counted) {
            Schema::table($counted, static fn (Blueprint $table) => $table->unsignedInteger('lock_version')->default(1));
        }

        Schema::table('workforce_deployments', static function (Blueprint $table): void {
            $table->string('suspended_from', 12)->nullable();
            // Why it stood there, in the words of whoever put it there.
            $table->string('suspended_from_reason', 1000)->nullable();
        });
        DB::statement("ALTER TABLE workforce_deployments ADD CONSTRAINT workforce_deployments_suspended_from_work CHECK (suspended_from IS NULL OR (state = 'suspended' AND suspended_from IN ('active', 'limited')))");

        Schema::table('workforce_deployment_versions', static function (Blueprint $table): void {
            $table->unsignedBigInteger('tested_as')->nullable();
            $table->index('tested_as');
            $table->foreign(['tested_as', 'deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE workforce_deployment_versions ADD CONSTRAINT workforce_deployment_versions_tested_as_an_earlier_one CHECK (tested_as < id)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE workforce_deployment_versions DROP CONSTRAINT IF EXISTS workforce_deployment_versions_tested_as_an_earlier_one');
        Schema::table('workforce_deployment_versions', static function (Blueprint $table): void {
            $table->dropForeign(['tested_as', 'deployment_id']);
            $table->dropColumn('tested_as');
        });
        DB::statement('ALTER TABLE workforce_deployments DROP CONSTRAINT IF EXISTS workforce_deployments_suspended_from_work');
        Schema::table('workforce_deployments', static fn (Blueprint $table) => $table->dropColumn(['suspended_from', 'suspended_from_reason']));

        foreach (['workforce_departments', 'workforce_people'] as $counted) {
            Schema::table($counted, static fn (Blueprint $table) => $table->dropColumn('lock_version'));
        }
    }
};
