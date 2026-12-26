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
        Schema::table('workforce_projects', static function (Blueprint $table): void {
            // The one hour or the one change it came of. The same told again, also after it is over, is this project.
            $table->string('once_as', 80)->nullable();
            $table->unique(['office_id', 'once_as']);
        });
        // Where a release went back and comes again, these projects kept what they came of and not the hour or the change.
        DB::statement("UPDATE workforce_projects SET once_as = came_from || ':' || came_from_id || ':of:' || id WHERE came_from IN ('schedule', 'heard') AND came_from_id IS NOT NULL");
        DB::statement("ALTER TABLE workforce_projects ADD CONSTRAINT workforce_projects_origin_is_whole
            CHECK ((came_from IS NULL AND came_from_id IS NULL AND once_as IS NULL) OR (came_from IN ('schedule', 'heard') AND came_from_id IS NOT NULL AND once_as IS NOT NULL))");
        DB::statement('CREATE INDEX workforce_projects_came_from ON workforce_projects (came_from, came_from_id) WHERE came_from_id IS NOT NULL');

        Schema::table('workforce_schedules', static function (Blueprint $table): void {
            $table->unsignedBigInteger('last_project_id')->nullable()->index();
            $table->foreign(['last_project_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_projects')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE workforce_schedules
            DROP CONSTRAINT workforce_schedules_does_known, DROP CONSTRAINT workforce_schedules_work_has_somebody,
            ADD CONSTRAINT workforce_schedules_does_known CHECK (does IN ('work', 'project', 'day_end')),
            ADD CONSTRAINT workforce_schedules_work_has_somebody CHECK ((does <> 'day_end') = (deployment_id IS NOT NULL)),
            ADD CONSTRAINT workforce_schedules_a_project_is_asked_for CHECK (does <> 'project' OR (skill_key IS NULL AND method_key IS NULL AND version_id IS NULL AND coalesce(input->>'question', '') <> ''))");

        Schema::table('workforce_heard', static function (Blueprint $table): void {
            // The projects that came of it, beside the single pieces of work.
            $table->jsonb('projects')->default('[]');
        });
    }

    public function down(): void
    {
        Schema::table('workforce_heard', static fn (Blueprint $table) => $table->dropColumn('projects'));

        // The release before knows no such schedule. It would give the work of nobody.
        DB::statement("UPDATE workforce_schedules SET does = 'work', state = 'ended', state_why = 'ended_by_a_person', next_at = NULL WHERE does = 'project'");
        DB::statement("ALTER TABLE workforce_schedules
            DROP CONSTRAINT workforce_schedules_a_project_is_asked_for, DROP CONSTRAINT workforce_schedules_does_known, DROP CONSTRAINT workforce_schedules_work_has_somebody,
            ADD CONSTRAINT workforce_schedules_does_known CHECK (does IN ('work', 'day_end')),
            ADD CONSTRAINT workforce_schedules_work_has_somebody CHECK ((does = 'work') = (deployment_id IS NOT NULL))");
        Schema::table('workforce_schedules', static function (Blueprint $table): void {
            $table->dropForeign(['last_project_id', 'office_id']);
            $table->dropColumn('last_project_id');
        });
        DB::statement('ALTER TABLE workforce_projects DROP CONSTRAINT workforce_projects_origin_is_whole');
        DB::statement('DROP INDEX workforce_projects_came_from');
        Schema::table('workforce_projects', static function (Blueprint $table): void {
            $table->dropUnique(['office_id', 'once_as']);
            $table->dropColumn('once_as');
        });
    }
};
