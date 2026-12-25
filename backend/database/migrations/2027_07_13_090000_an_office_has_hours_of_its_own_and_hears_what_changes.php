<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** When an employee looks at something by itself, what an office heard of and what came of both. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('workforce_schedules', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            // `work` is given to an employee; `day_end` is the look back of the office itself, made of its records.
            $table->string('does', 10)->default('work');
            $table->unsignedBigInteger('deployment_id')->nullable();
            // The version whose terms name it, and the name it has there. None: a person set it.
            $table->unsignedBigInteger('version_id')->nullable();
            $table->string('key', 40)->nullable();
            // What the version said. A person may move the hour; another word of the terms takes its place.
            $table->jsonb('said')->nullable();
            $table->jsonb('names');
            $table->text('purpose')->nullable();
            $table->string('every', 10);
            $table->char('at', 5);
            $table->unsignedSmallInteger('on_day')->nullable();
            $table->date('from_on')->nullable();
            $table->string('skill_key', 80)->nullable();
            $table->string('method_key', 80)->nullable();
            $table->jsonb('input')->default('{}');
            $table->string('priority', 10)->default('normal');
            $table->string('risk', 10)->default('routine');
            // For whom. None: for whoever answers for the employee at that moment.
            $table->foreignId('on_behalf_of')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('state', 10)->default('on');
            $table->string('state_why', 80)->nullable();
            $table->timestampTz('state_at');
            // The clock its next time was worked out by.
            $table->string('zone', 64);
            $table->timestampTz('next_at')->nullable();
            // Why it is due and does not begin yet.
            $table->string('waits_why', 80)->nullable();
            $table->string('last_slot', 10)->nullable();
            $table->string('last_came_to', 12)->nullable();
            $table->string('last_why', 80)->nullable();
            $table->timestampTz('last_at')->nullable();
            $table->unsignedBigInteger('last_order_id')->nullable();
            $table->unsignedInteger('missed_in_a_row')->default(0);
            $table->unsignedBigInteger('proposed_by')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz();

            $table->unique(['id', 'office_id']);
            $table->index(['office_id', 'state', 'next_at']);

            foreach (['deployment_id', 'version_id', 'on_behalf_of', 'last_order_id', 'proposed_by', 'created_by'] as $points) {
                $table->index($points);
            }

            $table->foreign(['deployment_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['proposed_by', 'office_id'])->references(['id', 'office_id'])->on('workforce_deployments')->restrictOnDelete();
            $table->foreign(['version_id', 'deployment_id'])->references(['id', 'deployment_id'])->on('workforce_deployment_versions')->restrictOnDelete();
            $table->foreign(['last_order_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_orders')->restrictOnDelete();
        });

        DB::statement("CREATE UNIQUE INDEX workforce_schedules_one_of_a_name ON workforce_schedules (deployment_id, key) WHERE key IS NOT NULL AND state <> 'ended'");
        DB::statement("CREATE UNIQUE INDEX workforce_schedules_one_end_of_a_day ON workforce_schedules (office_id, coalesce(on_behalf_of, 0)) WHERE does = 'day_end' AND state <> 'ended'");
        DB::statement("ALTER TABLE workforce_schedules
            ADD CONSTRAINT workforce_schedules_does_known CHECK (does IN ('work', 'day_end')),
            ADD CONSTRAINT workforce_schedules_work_has_somebody CHECK ((does = 'work') = (deployment_id IS NOT NULL)),
            ADD CONSTRAINT workforce_schedules_for_somebody CHECK (version_id IS NOT NULL OR on_behalf_of IS NOT NULL),
            ADD CONSTRAINT workforce_schedules_every_known CHECK (every IN ('day', 'workday', 'week', 'month', 'quarter')),
            ADD CONSTRAINT workforce_schedules_at_an_hour CHECK (at ~ '^([01][0-9]|2[0-3]):[0-5][0-9]$'),
            ADD CONSTRAINT workforce_schedules_on_a_day_there_is CHECK (CASE WHEN every IN ('day', 'workday') THEN on_day IS NULL WHEN every = 'week' THEN on_day BETWEEN 1 AND 7 ELSE on_day BETWEEN 1 AND 28 END),
            ADD CONSTRAINT workforce_schedules_state_known CHECK (state IN ('proposed', 'on', 'stopped', 'ended')),
            ADD CONSTRAINT workforce_schedules_stops_with_a_reason CHECK (state NOT IN ('stopped', 'ended') OR state_why IS NOT NULL),
            ADD CONSTRAINT workforce_schedules_on_has_a_next_time CHECK ((state = 'on') = (next_at IS NOT NULL)),
            ADD CONSTRAINT workforce_schedules_came_to_known CHECK (last_came_to IN ('given', 'made_up', 'still_open', 'missed', 'refused', 'told')),
            ADD CONSTRAINT workforce_schedules_says_why_not CHECK (last_came_to NOT IN ('missed', 'refused') OR last_why IS NOT NULL),
            ADD CONSTRAINT workforce_schedules_priority_known CHECK (priority IN ('low', 'normal', 'high', 'urgent')),
            ADD CONSTRAINT workforce_schedules_risk_known CHECK (risk IN ('routine', 'moderate', 'sensitive'))");

        Schema::create('workforce_heard', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('office_id')->constrained('workforce_offices')->restrictOnDelete();
            $table->string('trigger', 40);
            $table->unsignedSmallInteger('version');
            // The same for the same change, so that it is kept once however often it is told.
            $table->char('key', 64);
            $table->string('subject_type', 60)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->jsonb('facts')->default('{}');
            $table->boolean('is_critical')->default(false);
            $table->timestampTz('happened_at');
            $table->timestampTz('heard_at');
            $table->string('state', 10)->default('waiting');
            $table->string('why', 80)->nullable();
            $table->timestampTz('settled_at')->nullable();
            // The work that came of it, one for each kind of work, and who else may read what comes out.
            $table->jsonb('orders')->default('[]');
            $table->jsonb('serves')->default('[]');
            $table->timestampsTz();

            $table->unique(['office_id', 'trigger', 'key']);
            $table->index(['office_id', 'state', 'heard_at']);
        });

        DB::statement("ALTER TABLE workforce_heard
            ADD CONSTRAINT workforce_heard_state_known CHECK (state IN ('waiting', 'given', 'joined', 'nothing')),
            ADD CONSTRAINT workforce_heard_settled_has_a_moment CHECK ((state = 'waiting') = (settled_at IS NULL)),
            ADD CONSTRAINT workforce_heard_nothing_says_why CHECK (state <> 'nothing' OR why IS NOT NULL)");

        // Between these hours nothing begins by itself, but what is urgent.
        Schema::table('workforce_offices', static function (Blueprint $table): void {
            $table->char('quiet_from', 5)->nullable();
            $table->char('quiet_until', 5)->nullable();
        });

        DB::statement('ALTER TABLE workforce_offices ADD CONSTRAINT workforce_offices_quiet_from_until CHECK (num_nonnulls(quiet_from, quiet_until) IN (0, 2) AND quiet_from IS DISTINCT FROM quiet_until OR num_nonnulls(quiet_from, quiet_until) = 0)');

        // Nobody could keep a schedule before, so a pause of one is of none.
        DB::table('workforce_holds')->where('scope', 'schedule')->delete();
        Schema::table('workforce_holds', static function (Blueprint $table): void {
            $table->index('schedule_id');
            $table->foreign(['schedule_id', 'office_id'])->references(['id', 'office_id'])->on('workforce_schedules')->restrictOnDelete();
        });

        // What came of a schedule or of something heard is looked up by it.
        DB::statement('CREATE INDEX workforce_orders_came_from ON workforce_orders (came_from, came_from_id) WHERE came_from_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS workforce_orders_came_from');
        Schema::table('workforce_holds', static function (Blueprint $table): void {
            $table->dropForeign(['schedule_id', 'office_id']);
            $table->dropIndex(['schedule_id']);
        });
        Schema::table('workforce_offices', static fn (Blueprint $table) => $table->dropColumn(['quiet_from', 'quiet_until']));
        Schema::dropIfExists('workforce_heard');
        Schema::dropIfExists('workforce_schedules');
    }
};
