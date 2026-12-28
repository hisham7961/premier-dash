<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** One improvement for one cause, whoever saw it, with what it hangs on, which of them speak of the same money, and what it was worth at every stage. */
return new class extends Migration
{
    private const STAGES = "('discovered', 'investigated', 'measured', 'simulated', 'recommended', 'approved', 'assigned', 'carried_out', 'verified', 'learned', 'dropped')";

    public function up(): void
    {
        Schema::create('enterprise_improvements', static function (Blueprint $table): void {
            $table->id();
            self::ofACompany($table);
            $table->string('kind', 8);
            // Why it is thought to be there and what it is about. With the company they are what makes one of what several saw.
            $table->string('cause', 60);
            $table->string('about', 200);
            $table->string('cause_key', 262);
            $table->date('from_day');
            $table->date('until_day');
            $table->jsonb('areas');
            // What the center called it, or what a person did.
            $table->jsonb('titled')->nullable();
            $table->string('title', 200)->nullable();
            $table->string('stage', 12)->default('discovered');
            $table->string('found', 2000)->nullable();
            // `[{name, says}]`, and which of them is recommended.
            $table->jsonb('options')->default('[]');
            $table->unsignedSmallInteger('recommended')->nullable();
            // One currency for all its amounts, taken from the first of them.
            $table->char('currency', 3)->nullable();
            // The figure it is judged by, over which days, what it was and how it was read.
            $table->jsonb('measure')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('approved_at', 6)->nullable();
            $table->date('done_on')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('done_note', 1000)->nullable();
            // From this day on its result can be read.
            $table->date('look_on')->nullable();
            $table->string('outcome', 8)->nullable();
            $table->string('lesson', 1000)->nullable();
            $table->string('lesson_language', 2)->nullable();
            $table->string('lesson_state', 8)->nullable();
            $table->foreignId('lesson_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('lesson_read_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('lesson_read_at', 6)->nullable();
            $table->unsignedBigInteger('joined_to_id')->nullable();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('ended_why', 500)->nullable();
            $table->jsonb('needs')->default('[]');
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('opened_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz(6);

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'stage']);

            foreach (['owner_id', 'assigned_to', 'asked_by', 'approval_id', 'approved_by', 'done_by', 'lesson_by', 'lesson_read_by', 'ended_by', 'opened_by'] as $one) {
                $table->index($one);
            }
        });
        Schema::table('enterprise_improvements', static function (Blueprint $table): void {
            $table->foreign(['joined_to_id', 'legal_entity_id'], 'enterprise_improvements_joined_at_home')->references(['id', 'legal_entity_id'])->on('enterprise_improvements')->restrictOnDelete();
            $table->index(['joined_to_id', 'legal_entity_id']);
        });
        DB::statement("ALTER TABLE enterprise_improvements
            ADD CONSTRAINT enterprise_improvements_kind_known CHECK (kind IN ('saving', 'revenue', 'leak')),
            ADD CONSTRAINT enterprise_improvements_stage_known CHECK (stage IN ".self::STAGES."),
            ADD CONSTRAINT enterprise_improvements_key_fits CHECK (cause_key = cause || '|' || about AND until_day >= from_day),
            ADD CONSTRAINT enterprise_improvements_named CHECK ((titled IS NULL) <> (title IS NULL) AND (currency IS NULL OR currency ~ '^[A-Z]{3}$')),
            ADD CONSTRAINT enterprise_improvements_shaped CHECK (jsonb_typeof(areas) = 'array' AND jsonb_typeof(options) = 'array' AND jsonb_typeof(needs) = 'array' AND (measure IS NULL OR jsonb_typeof(measure) = 'object')),
            ADD CONSTRAINT enterprise_improvements_approved_by_another CHECK ((approved_at IS NULL) = (approved_by IS NULL) AND (approved_by IS NULL OR asked_by IS NULL OR approved_by <> asked_by)),
            ADD CONSTRAINT enterprise_improvements_done_whole CHECK ((done_on IS NULL) = (done_by IS NULL) AND (done_on IS NULL OR approved_at IS NOT NULL)),
            ADD CONSTRAINT enterprise_improvements_outcome_known CHECK (outcome IS NULL OR (outcome IN ('won', 'nothing', 'lost') AND done_on IS NOT NULL)),
            ADD CONSTRAINT enterprise_improvements_lesson_whole CHECK ((lesson IS NULL) = (lesson_by IS NULL) AND (lesson IS NULL) = (lesson_state IS NULL) AND (lesson IS NULL) = (lesson_language IS NULL) AND (lesson_state IS NULL OR lesson_state IN ('proposed', 'approved', 'refused')) AND (lesson_read_by IS NULL OR lesson_read_by <> lesson_by) AND (lesson_state IS DISTINCT FROM 'approved' OR lesson_read_by IS NOT NULL)),
            ADD CONSTRAINT enterprise_improvements_ended_whole CHECK ((stage IN ('learned', 'dropped')) = (ended_at IS NOT NULL) AND (stage <> 'dropped' OR ended_why IS NOT NULL) AND (joined_to_id IS NULL OR stage = 'dropped'))");
        // Two that see the same at one moment come to one.
        DB::statement('CREATE UNIQUE INDEX enterprise_improvements_one_for_one_cause ON enterprise_improvements (legal_entity_id, cause_key) WHERE ended_at IS NULL');

        Schema::create('enterprise_improvement_links', static function (Blueprint $table): void {
            $table->id();
            self::ofAnImprovement($table, 'enterprise_improvement_links');
            $table->string('kind', 12);
            $table->unsignedBigInteger('record_id');
            $table->string('area', 12)->nullable();
            // Money that is told of here is told of nowhere else. Let go again where the improvement is dropped.
            $table->boolean('holds')->default(true);
            $table->foreignId('added_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('added_at', 6)->useCurrent();

            $table->unique(['enterprise_improvement_id', 'kind', 'record_id']);
            $table->index(['legal_entity_id', 'kind', 'record_id']);
            $table->index('added_by');
        });
        DB::statement("ALTER TABLE enterprise_improvement_links ADD CONSTRAINT enterprise_improvement_links_kind_known CHECK (kind IN ('incident', 'case', 'leak', 'opportunity', 'decision', 'task', 'project', 'hypothesis', 'scenario'))");
        DB::statement("CREATE UNIQUE INDEX enterprise_improvement_links_money_once ON enterprise_improvement_links (legal_entity_id, kind, record_id) WHERE holds AND kind IN ('case', 'leak')");

        Schema::create('enterprise_improvement_steps', static function (Blueprint $table): void {
            $table->id();
            self::ofAnImprovement($table, 'enterprise_improvement_steps');
            $table->string('what', 32);
            $table->string('stage', 12);
            $table->foreignId('made_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('why', 1000)->nullable();
            $table->jsonb('with')->default('{}');
            $table->timestampTz('made_at', 6)->useCurrent();

            $table->index('made_by');
        });
        DB::statement('ALTER TABLE enterprise_improvement_steps ADD CONSTRAINT enterprise_improvement_steps_stage_known CHECK (stage IN '.self::STAGES.')');

        Schema::create('enterprise_improvement_overlaps', static function (Blueprint $table): void {
            $table->id();
            self::ofACompany($table);

            foreach (['first', 'second'] as $side) {
                $table->unsignedBigInteger($side.'_id');
                $table->foreign([$side.'_id', 'legal_entity_id'], 'enterprise_improvement_overlaps_the_'.$side)->references(['id', 'legal_entity_id'])->on('enterprise_improvements')->restrictOnDelete();
                $table->index([$side.'_id', 'legal_entity_id']);
            }

            $table->string('state', 8)->default('asked');
            // How much of the second one is in the first already, out of 100.
            $table->decimal('share', 7, 4)->nullable();
            $table->string('seen_by', 12);
            $table->string('why', 500)->nullable();
            $table->foreignId('said_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('said_at', 6)->nullable();
            $table->timestampTz('found_at', 6)->useCurrent();

            $table->unique(['first_id', 'second_id']);
            $table->index('said_by');
        });
        DB::statement("ALTER TABLE enterprise_improvement_overlaps
            ADD CONSTRAINT enterprise_improvement_overlaps_state_known CHECK (state IN ('asked', 'shared', 'apart') AND seen_by IN ('same_thing', 'same_record', 'person')),
            ADD CONSTRAINT enterprise_improvement_overlaps_in_order CHECK (first_id < second_id),
            ADD CONSTRAINT enterprise_improvement_overlaps_said_whole CHECK ((state = 'asked') = (said_by IS NULL) AND (said_by IS NULL) = (said_at IS NULL) AND (state = 'shared') = (share IS NOT NULL) AND (share IS NULL OR share BETWEEN 0 AND 100))");

        Schema::create('enterprise_values', static function (Blueprint $table): void {
            $table->id();
            self::ofAnImprovement($table, 'enterprise_values');
            $table->string('kind', 12);
            $table->unsignedInteger('version');
            // Before what it cost to do it. Less than nothing is a loss and stands like any other.
            $table->decimal('amount_from', 20, 6);
            $table->decimal('amount_to', 20, 6);
            $table->char('currency', 3);
            // Empty where nobody has said what it costs, which is not that it costs nothing.
            $table->decimal('cost', 20, 6)->nullable();
            // The days the amount is over.
            $table->date('from_day');
            $table->date('until_day');
            // Which figure, over which days, what it said and in which version; or that a person says it.
            $table->jsonb('ground');
            // What else happened in these days. Empty where nobody has said, and then nobody can verify it.
            $table->string('beside', 1000)->nullable();
            $table->string('note', 1000)->nullable();
            $table->foreignId('written_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('written_at', 6)->useCurrent();
            // The figure it rests on says something else since.
            $table->timestampTz('moved_at', 6)->nullable();
            $table->jsonb('moved_to')->nullable();
            $table->timestampTz('ended_at', 6)->nullable();

            $table->unique(['enterprise_improvement_id', 'kind', 'version']);
            $table->index('written_by');
        });
        DB::statement("ALTER TABLE enterprise_values
            ADD CONSTRAINT enterprise_values_kind_known CHECK (kind IN ('estimated', 'approved', 'carried_out', 'measured', 'verified')),
            ADD CONSTRAINT enterprise_values_amount_fits CHECK (amount_to >= amount_from AND currency ~ '^[A-Z]{3}$' AND (cost IS NULL OR cost >= 0) AND until_day >= from_day),
            ADD CONSTRAINT enterprise_values_shaped CHECK (jsonb_typeof(ground) = 'object' AND (moved_at IS NULL) = (moved_to IS NULL)),
            ADD CONSTRAINT enterprise_values_a_result_says_what_else CHECK (kind <> 'verified' OR beside IS NOT NULL),
            ADD CONSTRAINT enterprise_values_verified_by_somebody CHECK (kind <> 'verified' OR written_by IS NOT NULL)");
        DB::statement('CREATE UNIQUE INDEX enterprise_values_one_stands ON enterprise_values (enterprise_improvement_id, kind) WHERE ended_at IS NULL');
    }

    public function down(): void
    {
        foreach (['enterprise_values', 'enterprise_improvement_overlaps', 'enterprise_improvement_steps', 'enterprise_improvement_links', 'enterprise_improvements'] as $one) {
            Schema::dropIfExists($one);
        }
    }

    private static function ofACompany(Blueprint $table): void
    {
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
        $table->index('legal_entity_id');
    }

    private static function ofAnImprovement(Blueprint $table, string $name): void
    {
        self::ofACompany($table);
        $table->unsignedBigInteger('enterprise_improvement_id');
        $table->foreign(['enterprise_improvement_id', 'legal_entity_id'], $name.'_of_its_improvement')->references(['id', 'legal_entity_id'])->on('enterprise_improvements')->restrictOnDelete();
        $table->index(['enterprise_improvement_id', 'legal_entity_id']);
    }
};
