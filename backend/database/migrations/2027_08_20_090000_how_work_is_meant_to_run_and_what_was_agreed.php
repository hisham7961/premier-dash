<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** What people of a company agree on how its work runs: a process in versions, targets with their exceptions, and what is thought to be behind something. */
return new class extends Migration
{
    private const SECOND = "('proposed', 'approved', 'refused', 'ended')";

    public function up(): void
    {
        Schema::create('enterprise_processes', static function (Blueprint $table): void {
            $table->id();
            self::ofACompany($table);
            // `order_to_cash`, or what a source calls it.
            $table->string('process', 130);
            $table->unsignedInteger('version');
            $table->string('state', 10)->default('proposed');
            $table->string('name', 200)->nullable();
            // The steps in their order, beginnings, ends, agreed times, how many people a team has, what it costs anyway.
            $table->jsonb('definition');
            self::saidByTwo($table);

            $table->unique(['legal_entity_id', 'process', 'version']);
        });
        self::heldByTwo('enterprise_processes', 'process', "CHECK (jsonb_typeof(definition) = 'object')");

        Schema::create('enterprise_targets', static function (Blueprint $table): void {
            $table->id();
            self::ofACompany($table);
            $table->string('process', 130);
            $table->string('measure', 24);
            $table->unsignedInteger('version');
            $table->string('state', 10)->default('proposed');
            $table->decimal('value', 20, 6);
            $table->char('currency', 3)->nullable();
            // What it was when this was proposed, over which days, and why this number and no other.
            $table->decimal('was', 20, 6)->nullable();
            $table->date('was_from')->nullable();
            $table->date('was_to')->nullable();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->date('from_day');
            $table->date('until_day')->nullable();
            self::saidByTwo($table);

            $table->index('owner_id');
            $table->unique(['legal_entity_id', 'process', 'measure', 'version']);
        });
        self::heldByTwo('enterprise_targets', 'process, measure', "CHECK (measure IN ('hours', 'in_time', 'done_again', 'as_meant', 'cost_each') AND value >= 0 AND (until_day IS NULL OR until_day >= from_day) AND ((measure = 'cost_each') = (currency IS NOT NULL)) AND (currency IS NULL OR currency ~ '^[A-Z]{3}$') AND (measure NOT IN ('in_time', 'done_again', 'as_meant') OR value <= 100) AND ((was IS NULL) = (was_from IS NULL)) AND ((was IS NULL) = (was_to IS NULL)))");

        Schema::create('enterprise_target_exceptions', static function (Blueprint $table): void {
            $table->id();
            self::ofACompany($table);
            $table->unsignedBigInteger('enterprise_target_id');
            $table->date('from_day');
            $table->date('until_day');
            $table->string('why', 500);
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('ended_at', 6)->nullable();
            $table->timestampsTz(6);

            $table->foreign(['enterprise_target_id', 'legal_entity_id'], 'enterprise_target_exceptions_of_its_target')->references(['id', 'legal_entity_id'])->on('enterprise_targets')->restrictOnDelete();
            $table->index(['enterprise_target_id', 'legal_entity_id']);
            $table->index('recorded_by');
            $table->index('ended_by');
        });
        DB::statement('ALTER TABLE enterprise_target_exceptions
            ADD CONSTRAINT enterprise_target_exceptions_days_in_order CHECK (until_day >= from_day),
            ADD CONSTRAINT enterprise_target_exceptions_ended_by_somebody CHECK ((ended_at IS NULL) = (ended_by IS NULL))');

        Schema::create('enterprise_hypotheses', static function (Blueprint $table): void {
            $table->id();
            self::ofACompany($table);
            $table->string('process', 130);
            $table->string('state', 10)->default('open');
            $table->string('thought', 500);
            // What was seen when it was written down, in numbers, if it came from what goes together.
            $table->jsonb('seen')->nullable();
            // What speaks for it and against it, each with who said it and when.
            $table->jsonb('evidence')->default('[]');
            $table->string('test', 500);
            $table->string('result', 1000)->nullable();
            $table->date('tested_on')->nullable();
            $table->unsignedInteger('lock_version')->default(1);
            $table->foreignId('said_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz(6);

            $table->index('said_by');
            $table->index('decided_by');
        });
        // Nothing is held for the reason of anything before somebody tried it and wrote down what came of it.
        DB::statement("ALTER TABLE enterprise_hypotheses
            ADD CONSTRAINT enterprise_hypotheses_state_known CHECK (state IN ('open', 'held_up', 'refuted', 'dropped')),
            ADD CONSTRAINT enterprise_hypotheses_shaped CHECK (jsonb_typeof(evidence) = 'array' AND (seen IS NULL OR jsonb_typeof(seen) = 'object')),
            ADD CONSTRAINT enterprise_hypotheses_only_after_a_test CHECK (state NOT IN ('held_up', 'refuted') OR (result IS NOT NULL AND tested_on IS NOT NULL)),
            ADD CONSTRAINT enterprise_hypotheses_decided_by_somebody CHECK ((state = 'open') = (decided_by IS NULL))");

        // A log too long for a page is read once in the background, and what it came to is kept here.
        Schema::create('enterprise_process_looks', static function (Blueprint $table): void {
            $table->id();
            self::ofACompany($table);
            $table->string('process', 130);
            $table->date('from_day');
            $table->date('to_day');
            $table->string('state', 8)->default('waiting');
            $table->char('mark', 64);
            $table->unsignedInteger('steps')->nullable();
            $table->jsonb('told')->nullable();
            $table->char('told_mark', 64)->nullable();
            $table->timestampTz('asked_at', 6);
            $table->timestampTz('told_at', 6)->nullable();

            $table->unique(['legal_entity_id', 'process', 'from_day', 'to_day']);
        });
        DB::statement("ALTER TABLE enterprise_process_looks
            ADD CONSTRAINT enterprise_process_looks_state_known CHECK (state IN ('waiting', 'ready', 'failed')),
            ADD CONSTRAINT enterprise_process_looks_told_whole CHECK ((told IS NULL) = (told_at IS NULL) AND (told IS NULL) = (told_mark IS NULL) AND (state <> 'ready' OR told IS NOT NULL))");

        // The steps of one process over some days, without going through those of every other.
        DB::statement('CREATE INDEX fabric_case_events_of_a_process ON fabric_case_events (legal_entity_id, process, on_day)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS fabric_case_events_of_a_process');
        foreach (['enterprise_process_looks', 'enterprise_hypotheses', 'enterprise_target_exceptions', 'enterprise_targets', 'enterprise_processes'] as $one) {
            Schema::dropIfExists($one);
        }
    }

    private static function ofACompany(Blueprint $table): void
    {
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
        $table->index('legal_entity_id');
    }

    private static function saidByTwo(Blueprint $table): void
    {
        $table->string('why', 500);
        $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
        $table->timestampTz('proposed_at', 6);
        $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
        $table->foreignId('approved_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('approved_at', 6)->nullable();
        $table->foreignId('ended_by')->nullable()->constrained('users')->restrictOnDelete();
        $table->timestampTz('ended_at', 6)->nullable();
        $table->timestampsTz(6);
        $table->unique(['id', 'legal_entity_id']);

        foreach (['proposed_by', 'approval_id', 'approved_by', 'ended_by'] as $one) {
            $table->index($one);
        }
    }

    /** One stands and one waits for a word, whoever writes at the same time. */
    private static function heldByTwo(string $table, string $of, string $fits): void
    {
        DB::statement("ALTER TABLE {$table}
            ADD CONSTRAINT {$table}_fits {$fits},
            ADD CONSTRAINT {$table}_state_known CHECK (state IN ".self::SECOND."),
            ADD CONSTRAINT {$table}_approved_by_another CHECK (approved_by IS NULL OR approved_by <> proposed_by),
            ADD CONSTRAINT {$table}_approved_by_somebody CHECK ((approved_at IS NULL) = (approved_by IS NULL) AND (state <> 'approved' OR approved_by IS NOT NULL)),
            ADD CONSTRAINT {$table}_ended_whole CHECK ((ended_at IS NULL) = (state <> 'ended'))");
        DB::statement("CREATE UNIQUE INDEX {$table}_one_stands ON {$table} (legal_entity_id, {$of}) WHERE state = 'approved'");
        DB::statement("CREATE UNIQUE INDEX {$table}_one_waits ON {$table} (legal_entity_id, {$of}) WHERE state = 'proposed'");
    }
};
