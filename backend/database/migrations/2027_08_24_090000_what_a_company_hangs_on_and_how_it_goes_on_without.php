<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What work and money hang on, what else could do it, the plans for the day it is gone, and what was found when a plan was tried. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('enterprise_essentials', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('kind', 12);
            // What it is known by inside the company: `source:12`, `service:12:api`, `work:selling`, or a name of its own where a person wrote it down.
            $table->string('key', 220);
            $table->string('name', 200);
            $table->unsignedBigInteger('connect_source_id')->nullable();
            $table->foreign(['connect_source_id', 'legal_entity_id'], 'enterprise_essentials_of_its_source')->references(['id', 'legal_entity_id'])->on('connect_sources')->restrictOnDelete();
            $table->string('state', 10)->default('proposed');
            $table->string('told_by', 8)->default('person');
            $table->string('weight', 10)->nullable();
            // How much hangs on it, out of a hundred of what is named, worked out from figures or said by a person.
            $table->string('share_of', 10)->nullable();
            $table->decimal('share', 6, 3)->nullable();
            $table->string('share_basis', 8)->nullable();
            $table->boolean('is_share_estimated')->default(false);
            $table->date('share_from')->nullable();
            $table->date('share_to')->nullable();
            $table->foreignId('share_said_by')->nullable()->constrained('users')->restrictOnDelete();
            // How long the work bears its absence, as somebody said it. It is no aim: an aim stands in an approved plan.
            $table->unsignedInteger('bears_minutes')->nullable();
            $table->foreignId('bears_said_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('note', 500)->nullable();
            // The risk somebody opened over it, in the one register of risks.
            $table->foreignId('legal_risk_id')->nullable()->constrained('legal_risks')->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz(6);

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['legal_entity_id', 'kind', 'key']);
            $table->index(['connect_source_id', 'legal_entity_id']);
            $table->index('legal_risk_id');
            $table->index('share_said_by');
            $table->index('bears_said_by');
            $table->index('recorded_by');
            $table->index('decided_by');
        });
        DB::statement("ALTER TABLE enterprise_essentials
            ADD CONSTRAINT enterprise_essentials_kind_known CHECK (kind IN ('process', 'service', 'supplier', 'payer', 'carrier', 'store', 'cloud', 'app', 'connection', 'role')),
            ADD CONSTRAINT enterprise_essentials_state_known CHECK (state IN ('proposed', 'stands', 'dropped')),
            ADD CONSTRAINT enterprise_essentials_told_by_known CHECK (told_by IN ('center', 'person')),
            ADD CONSTRAINT enterprise_essentials_weight_known CHECK (weight IS NULL OR weight IN ('critical', 'important', 'helpful')),
            ADD CONSTRAINT enterprise_essentials_share_whole CHECK ((share IS NULL) = (share_of IS NULL) AND (share IS NULL) = (share_basis IS NULL) AND (share IS NULL) = (share_to IS NULL)),
            ADD CONSTRAINT enterprise_essentials_share_known CHECK (share IS NULL OR (share BETWEEN 0 AND 100 AND share_of IN ('sales', 'payments', 'parcels', 'purchases', 'work'))),
            ADD CONSTRAINT enterprise_essentials_share_by_somebody CHECK (share_basis IS NULL OR (share_basis = 'figure' AND share_said_by IS NULL AND share_from IS NOT NULL) OR (share_basis = 'said' AND share_said_by IS NOT NULL)),
            ADD CONSTRAINT enterprise_essentials_bears_by_somebody CHECK ((bears_minutes IS NULL) = (bears_said_by IS NULL) AND (bears_minutes IS NULL OR bears_minutes > 0)),
            ADD CONSTRAINT enterprise_essentials_decided_by_somebody CHECK ((state = 'proposed') = (decided_by IS NULL) AND (decided_by IS NULL) = (decided_at IS NULL))");

        Schema::create('enterprise_dependencies', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // `needs`: the first needs the second. `instead`: the second could do the work of the first.
            $table->unsignedBigInteger('essential_id');
            $table->unsignedBigInteger('on_essential_id');
            $table->string('how', 8);
            $table->string('state', 10)->default('proposed');
            $table->string('told_by', 8)->default('person');
            $table->string('readiness', 8)->nullable();
            $table->string('because', 300)->nullable();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->timestampsTz(6);

            foreach (['essential_id' => 'first', 'on_essential_id' => 'second'] as $column => $name) {
                $table->foreign([$column, 'legal_entity_id'], 'enterprise_dependencies_'.$name)->references(['id', 'legal_entity_id'])->on('enterprise_essentials')->restrictOnDelete();
            }

            $table->unique(['essential_id', 'on_essential_id', 'how']);
            $table->index(['on_essential_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('recorded_by');
            $table->index('decided_by');
        });
        DB::statement("ALTER TABLE enterprise_dependencies
            ADD CONSTRAINT enterprise_dependencies_of_two CHECK (essential_id <> on_essential_id),
            ADD CONSTRAINT enterprise_dependencies_how_known CHECK (how IN ('needs', 'instead')),
            ADD CONSTRAINT enterprise_dependencies_state_known CHECK (state IN ('proposed', 'stands', 'dropped')),
            ADD CONSTRAINT enterprise_dependencies_told_by_known CHECK (told_by IN ('center', 'person')),
            ADD CONSTRAINT enterprise_dependencies_readiness_known CHECK (readiness IS NULL OR (how = 'instead' AND readiness IN ('named', 'set_up', 'tried'))),
            ADD CONSTRAINT enterprise_dependencies_decided_by_somebody CHECK ((state = 'proposed') = (decided_by IS NULL) AND (decided_by IS NULL) = (decided_at IS NULL))");

        Schema::create('enterprise_recovery_plans', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('essential_id');
            $table->foreign(['essential_id', 'legal_entity_id'], 'enterprise_recovery_plans_of_its_thing')->references(['id', 'legal_entity_id'])->on('enterprise_essentials')->restrictOnDelete();
            $table->string('name', 200);
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->string('ended_why', 300)->nullable();
            $table->timestampsTz(6);

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['essential_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('owner_id');
            $table->index('recorded_by');
            $table->index('ended_by');
        });
        DB::statement('ALTER TABLE enterprise_recovery_plans ADD CONSTRAINT enterprise_recovery_plans_ended_by_somebody CHECK ((ended_at IS NULL) = (ended_by IS NULL) AND (ended_at IS NULL) = (ended_why IS NULL))');

        Schema::create('enterprise_recovery_plan_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('enterprise_recovery_plan_id');
            $table->foreign(['enterprise_recovery_plan_id', 'legal_entity_id'], 'enterprise_recovery_plan_versions_of_its_plan')->references(['id', 'legal_entity_id'])->on('enterprise_recovery_plans')->restrictOnDelete();
            self::written($table);
            $table->string('says', 4000)->nullable();
            $table->jsonb('steps');
            // Papers of the archive, by number.
            $table->jsonb('papers');
            // The aims, agreed with the approval of this version and by nothing else. Empty is "not agreed".
            $table->unsignedInteger('back_within_minutes')->nullable();
            $table->unsignedInteger('loses_at_most_minutes')->nullable();

            $table->unique(['id', 'legal_entity_id']);
            $table->unique(['enterprise_recovery_plan_id', 'version']);
            $table->index(['enterprise_recovery_plan_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
        });
        self::versionsOf('enterprise_recovery_plan_versions', 'enterprise_recovery_plan_id');
        DB::statement('ALTER TABLE enterprise_recovery_plan_versions ADD CONSTRAINT enterprise_recovery_plan_versions_aims CHECK ((back_within_minutes IS NULL OR back_within_minutes > 0) AND (loses_at_most_minutes IS NULL OR loses_at_most_minutes >= 0))');

        Schema::create('enterprise_exercises', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('version_id');
            $table->foreign(['version_id', 'legal_entity_id'], 'enterprise_exercises_of_its_version')->references(['id', 'legal_entity_id'])->on('enterprise_recovery_plan_versions')->restrictOnDelete();
            $table->string('kind', 10);
            $table->date('on_day');
            $table->string('played', 2000);
            $table->string('found', 2000);
            $table->string('follows', 2000)->nullable();
            $table->string('outcome', 10);
            $table->unsignedInteger('took_minutes')->nullable();
            $table->jsonb('papers');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            // What the owner of the plan decided on it.
            $table->string('decision', 500)->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->index(['version_id', 'legal_entity_id']);
            $table->index('legal_entity_id');
            $table->index('recorded_by');
            $table->index('decided_by');
        });
        DB::statement("ALTER TABLE enterprise_exercises
            ADD CONSTRAINT enterprise_exercises_kind_known CHECK (kind IN ('tabletop', 'partly', 'whole', 'for_real')),
            ADD CONSTRAINT enterprise_exercises_outcome_known CHECK (outcome IN ('held', 'partly', 'not_held')),
            ADD CONSTRAINT enterprise_exercises_took CHECK (took_minutes IS NULL OR (took_minutes > 0 AND kind <> 'tabletop')),
            ADD CONSTRAINT enterprise_exercises_decided_whole CHECK ((decision IS NULL) = (decided_by IS NULL) AND (decision IS NULL) = (decided_at IS NULL))");
    }

    public function down(): void
    {
        foreach (['enterprise_exercises', 'enterprise_recovery_plan_versions', 'enterprise_recovery_plans', 'enterprise_dependencies', 'enterprise_essentials'] as $table) {
            Schema::dropIfExists($table);
        }
    }

    /** What every version of something written and agreed carries. */
    private static function written(Blueprint $table): void
    {
        $table->unsignedInteger('version');
        $table->string('state', 10)->default('draft');
        $table->string('because', 500);
        $table->date('from_day')->nullable();
        $table->date('to_day')->nullable();
        $table->date('review_on')->nullable();
        $table->foreignId('written_by')->constrained('users')->restrictOnDelete();
        // Everybody who had a hand in it: none of them says yes to it.
        $table->jsonb('writers');
        $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
        $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('decided_at', 6)->nullable();
        $table->unsignedInteger('lock_version')->default(1);
        $table->timestampsTz(6);
        $table->index('written_by');
        $table->index('approval_id');
        $table->index('decided_by');
    }

    /** One of them is in force on a day, and only one that somebody else said yes to. */
    private static function versionsOf(string $table, string $of): void
    {
        DB::statement("ALTER TABLE {$table}
            ADD CONSTRAINT {$table}_state_known CHECK (state IN ('draft', 'waiting', 'approved', 'refused', 'withdrawn')),
            ADD CONSTRAINT {$table}_days_in_order CHECK (to_day IS NULL OR (from_day IS NOT NULL AND to_day >= from_day)),
            ADD CONSTRAINT {$table}_approved_whole CHECK (state <> 'approved' OR (from_day IS NOT NULL AND review_on IS NOT NULL AND approval_id IS NOT NULL AND decided_by IS NOT NULL AND decided_by <> written_by)),
            ADD CONSTRAINT {$table}_one_a_day EXCLUDE USING gist (int8range({$of}, {$of}, '[]') WITH &&, daterange(from_day, to_day, '[]') WITH &&) WHERE (state = 'approved')");
    }
};
