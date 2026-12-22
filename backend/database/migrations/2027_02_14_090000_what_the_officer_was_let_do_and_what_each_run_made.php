<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The legal officer working by itself: who let it, what each run did, and what it made.
 *
 * A run reads, drafts, proposes and opens work. The constraints here say the rest in the database
 * too: a step is never one that needs a person's yes, nothing it made is anything but a draft, a
 * proposal or a piece of open work, and a step that left something undone cannot be marked as done.
 */
return new class extends Migration
{
    private const CADENCES = ['daily', 'weekly'];

    private const RUN_STATES = ['running', 'finished', 'incomplete', 'failed', 'refused'];

    private const STEP_STATES = ['running', 'done', 'nothing', 'partly', 'refused', 'failed'];

    /** What a thing may be when a run is through with it. */
    private const MADE_AS = ['draft', 'proposed', 'open'];

    /** Where a duty may stand only because a person said so. */
    private const NOT_BY_A_RUN = ['submitted', 'accepted', 'rejected', 'remedied', 'closed', 'sent', 'paid', 'signed', 'approved'];

    public function up(): void
    {
        Schema::create('legal_officer_mandates', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            // Whose authority a run works on. Asked for again at every step, and without them nothing runs.
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('granted_at');
            $table->jsonb('operations');
            $table->string('cadence', 12)->default('daily');
            $table->smallInteger('hour')->default(6);
            $table->smallInteger('weekday')->nullable();
            $table->boolean('enabled')->default(true);
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('ended_at')->nullable();
            $table->string('last_slot', 32)->nullable();
            $table->timestampTz('last_run_at')->nullable();
            $table->timestamps();

            $table->unique('legal_entity_id', 'legal_officer_mandates_one_per_entity');
            $table->index(['enabled', 'cadence']);
            $table->index('granted_by');
        });
        $this->oneOf('legal_officer_mandates', 'cadence', self::CADENCES);
        $this->check('legal_officer_mandates', 'legal_officer_mandates_an_hour_of_the_day', 'hour between 0 and 23');
        $this->check('legal_officer_mandates', 'legal_officer_mandates_names_its_day', "(cadence = 'weekly') = (weekday is not null) and (weekday is null or weekday between 0 and 6)");
        $this->check('legal_officer_mandates', 'legal_officer_mandates_ends_or_runs', 'enabled = (ended_at is null)');
        $this->check('legal_officer_mandates', 'legal_officer_mandates_lets_something', "jsonb_typeof(operations) = 'array' and jsonb_array_length(operations) > 0");

        Schema::create('legal_officer_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('legal_officer_mandate_id')->nullable()->constrained('legal_officer_mandates')->nullOnDelete();
            // The day or the week it answers for, or the moment somebody asked for it.
            $table->string('slot', 64);
            $table->string('cause', 12);
            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();

            // The profile it ran as, and which models it asked. An empty list is a run that asked none.
            $table->string('profile', 32);
            $table->jsonb('models')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('operations');
            // Whose books were read, and the companies left out with the reason for each.
            $table->jsonb('company_ids')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('left_out')->default(DB::raw("'[]'::jsonb"));

            $table->string('state', 16);
            $table->string('why', 96)->nullable();
            // How often it was taken up again after being cut off, and when it was last seen alive.
            $table->smallInteger('taken_up')->default(1);
            $table->timestampTz('started_at');
            $table->timestampTz('seen_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'slot'], 'legal_officer_runs_one_per_slot');
            $table->index(['legal_entity_id', 'started_at'], 'legal_officer_runs_by_entity');
            $table->index('legal_officer_mandate_id');
            $table->index('granted_by');
            $table->index('asked_by');
        });
        $this->oneOf('legal_officer_runs', 'cause', ['schedule', 'asked']);
        $this->oneOf('legal_officer_runs', 'state', self::RUN_STATES);
        $this->check('legal_officer_runs', 'legal_officer_runs_says_why_not', "state not in ('failed', 'refused') or why is not null");
        $this->check('legal_officer_runs', 'legal_officer_runs_ends', "(state = 'running') = (finished_at is null)");
        $this->check('legal_officer_runs', 'legal_officer_runs_asked_by_somebody', "cause <> 'schedule' or asked_by is null");

        Schema::create('legal_officer_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_officer_run_id')->constrained('legal_officer_runs')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->string('step', 32);
            $table->smallInteger('position');
            // The entry of the catalogue it ran under, and the side of it that entry is on.
            $table->string('operation', 32);
            $table->string('autonomy', 20);
            $table->string('state', 16);
            $table->string('why', 96)->nullable();
            // Counts by kind, and never what a record says.
            $table->jsonb('seen')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('left_undone')->default(DB::raw("'[]'::jsonb"));
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_officer_run_id', 'step'], 'legal_officer_steps_one_per_run');
            $table->index('legal_entity_id');
        });
        $this->oneOf('legal_officer_steps', 'state', self::STEP_STATES);
        $this->check('legal_officer_steps', 'legal_officer_steps_only_what_it_may_do_alone', "autonomy = 'autonomous'");
        $this->check('legal_officer_steps', 'legal_officer_steps_says_why_not', "state not in ('failed', 'refused') or why is not null");
        $this->check('legal_officer_steps', 'legal_officer_steps_ends', "(state = 'running') = (finished_at is null)");
        // Done is everything. Anything it could not do makes it partly done, and is listed.
        $this->check('legal_officer_steps', 'legal_officer_steps_done_is_all_of_it', "state not in ('done', 'nothing') or left_undone = '[]'::jsonb");
        $this->check('legal_officer_steps', 'legal_officer_steps_partly_says_what', "state <> 'partly' or left_undone <> '[]'::jsonb");

        Schema::create('legal_officer_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_officer_run_id')->constrained('legal_officer_runs')->cascadeOnDelete();
            $table->foreignId('legal_officer_step_id')->constrained('legal_officer_steps')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            // read, made, or moved to its next stage.
            $table->string('part', 8);
            $table->string('kind', 32);
            $table->unsignedBigInteger('record_id');
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->string('stands_as', 20)->nullable();
            // What a stage rests on: the draft that was made for the duty, the task that is being worked on.
            $table->string('rests_on_kind', 32)->nullable();
            $table->unsignedBigInteger('rests_on_id')->nullable();
            $table->timestampTz('created_at');

            $table->unique(['legal_officer_run_id', 'part', 'kind', 'record_id'], 'legal_officer_items_once_per_run');
            $table->index(['kind', 'record_id'], 'legal_officer_items_by_record');
            $table->index('legal_officer_step_id');
            $table->index('legal_entity_id');
            $table->index('company_id');
        });
        $this->oneOf('legal_officer_items', 'part', ['read', 'made', 'moved']);
        $this->check('legal_officer_items', 'legal_officer_items_made_is_a_draft', "part <> 'made' or coalesce(stands_as in (".$this->quoted(self::MADE_AS).'), false)');
        $this->check('legal_officer_items', 'legal_officer_items_a_stage_rests_on_something', "part <> 'moved' or (stands_as is not null and rests_on_kind is not null and rests_on_id is not null)");
        $this->check('legal_officer_items', 'legal_officer_items_no_stage_a_person_reports', 'stands_as is null or stands_as not in ('.$this->quoted(self::NOT_BY_A_RUN).')');

        Schema::create('legal_officer_proposals', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('legal_officer_run_id')->nullable()->constrained('legal_officer_runs')->nullOnDelete();
            $table->foreignId('last_seen_run_id')->nullable()->constrained('legal_officer_runs')->nullOnDelete();
            // Something to do about a gap, or a risk to put on the register. Neither is either until a person says so.
            $table->string('kind', 12);
            $table->string('gap', 64);
            // What makes two sightings the same gap.
            $table->string('gap_key', 160);
            $table->foreignId('legal_obligation_id')->nullable()->constrained('legal_obligations')->cascadeOnDelete();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->noActionOnDelete();
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->string('topic', 64)->nullable();
            // Which registration it was, where the gap is about one.
            $table->string('detail', 64)->nullable();
            $table->string('needs_permission', 64);

            $table->string('state', 12)->default('proposed');
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();
            $table->foreignId('task_id')->nullable()->constrained('tasks')->nullOnDelete();
            $table->foreignId('legal_risk_id')->nullable()->constrained('legal_risks')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'state'], 'legal_officer_proposals_queue');
            $table->index('legal_officer_run_id');
            $table->index('last_seen_run_id');
            $table->index('legal_obligation_id');
            $table->index('legal_rule_version_id');
            $table->index('jurisdiction_id');
            $table->index('decided_by');
            $table->index('task_id');
            $table->index('legal_risk_id');
        });
        $this->oneOf('legal_officer_proposals', 'kind', ['remedy', 'risk']);
        $this->oneOf('legal_officer_proposals', 'state', ['proposed', 'accepted', 'declined', 'lapsed']);
        $this->check('legal_officer_proposals', 'legal_officer_proposals_decided_is_dated', "(state in ('accepted', 'declined')) = (decided_at is not null)");
        DB::statement("CREATE UNIQUE INDEX legal_officer_proposals_one_open ON legal_officer_proposals (legal_entity_id, kind, gap_key) WHERE state = 'proposed'");

        // Who put a piece of work on the list: somebody, a schedule, or a run of the officer.
        Schema::table('tasks', function (Blueprint $table): void {
            $table->string('origin', 12)->default('person');
            $table->foreignId('legal_officer_run_id')->nullable()->constrained('legal_officer_runs')->nullOnDelete();
            $table->index('legal_officer_run_id');
        });
        // A task nobody is named on as its author was opened by a schedule.
        DB::table('tasks')->whereNull('created_by')->update(['origin' => 'schedule']);
        $this->oneOf('tasks', 'origin', ['person', 'schedule', 'officer']);
    }

    public function down(): void
    {
        Schema::table('tasks', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('legal_officer_run_id');
            $table->dropColumn('origin');
        });
        Schema::dropIfExists('legal_officer_proposals');
        Schema::dropIfExists('legal_officer_items');
        Schema::dropIfExists('legal_officer_steps');
        Schema::dropIfExists('legal_officer_runs');
        Schema::dropIfExists('legal_officer_mandates');
    }

    /** @param  list<string>  $words */
    private function oneOf(string $table, string $column, array $words): void
    {
        $this->check($table, $table.'_'.$column.'_known', $column.' in ('.$this->quoted($words).')');
    }

    private function check(string $table, string $name, string $condition): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$condition})");
    }

    /** @param  list<string>  $words */
    private function quoted(array $words): string
    {
        return implode(', ', array_map(static fn (string $word): string => "'".$word."'", $words));
    }
};
