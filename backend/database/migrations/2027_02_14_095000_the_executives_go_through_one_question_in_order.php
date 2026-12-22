<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One question several executives answer together, and what each of them put into it.
 *
 * A review is the record of a chain: whose authority it ran on, over which days, and what it came to.
 * A step is what one of them found, from which engine, on which version, and whether it was read off a
 * record or worked out. Who may read a step is asked again each time it is read, so each one keeps the
 * companies, the accounts and the permissions it rests on.
 *
 * There is no word here for an entity that complies. A review knows what it found open and what it
 * could not find out, and the constraint holds it to that.
 */
return new class extends Migration
{
    private const RUN_STATES = ['queued', 'running', 'finished', 'incomplete', 'failed', 'refused'];

    private const STEP_STATES = ['running', 'done', 'refused', 'failed'];

    private const CONCLUSIONS = ['unknown', 'action_needed', 'nothing_found'];

    private const BASES = ['measured', 'estimated', 'mixed', 'unknown'];

    public function up(): void
    {
        Schema::create('legal_executive_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            // The month it answers for where a schedule asked, or its own name where a person did.
            $table->string('slot', 64);
            $table->string('cause', 12);
            // Whose authority it works on. Asked for again at every step.
            $table->foreignId('on_behalf_of')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('legal_officer_run_id')->nullable()->constrained('legal_officer_runs')->nullOnDelete();

            $table->date('period_from');
            $table->date('period_to');
            $table->smallInteger('days_ahead');
            // Whether each specialist is asked to put its step into words, and in which language.
            $table->boolean('with_words')->default(false);
            $table->string('locale', 2)->default('en');
            // The words are a conversation like any other, and belong to whoever asked for them.
            $table->foreignId('ai_conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();

            $table->string('state', 16)->default('queued');
            $table->string('why', 96)->nullable();
            $table->string('conclusion', 20)->nullable();
            // Codes and counts, and the names of the checks that failed. Never what a record says.
            $table->jsonb('because')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('open')->default(DB::raw("'[]'::jsonb"));

            $table->timestampTz('seen_at')->nullable();
            $table->timestampTz('started_at')->nullable();
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'slot'], 'legal_executive_runs_one_per_slot');
            $table->index(['legal_entity_id', 'created_at'], 'legal_executive_runs_by_entity');
            $table->index('on_behalf_of');
            $table->index('ai_conversation_id');
            $table->index('legal_officer_run_id');
        });
        $this->oneOf('legal_executive_runs', 'cause', ['schedule', 'asked']);
        $this->oneOf('legal_executive_runs', 'state', self::RUN_STATES);
        $this->oneOf('legal_executive_runs', 'conclusion', self::CONCLUSIONS);
        $this->check('legal_executive_runs', 'legal_executive_runs_says_why_not', "state not in ('failed', 'refused') or why is not null");
        $this->check('legal_executive_runs', 'legal_executive_runs_ends', "(state in ('queued', 'running')) = (finished_at is null)");
        $this->check('legal_executive_runs', 'legal_executive_runs_concludes_when_it_is_through', "(state in ('finished', 'incomplete')) = (conclusion is not null)");
        // What could not be found out is never left unsaid.
        $this->check('legal_executive_runs', 'legal_executive_runs_unknown_names_what', "conclusion is distinct from 'unknown' or jsonb_array_length(because) > 0");
        $this->check('legal_executive_runs', 'legal_executive_runs_incomplete_is_unknown', "state <> 'incomplete' or conclusion = 'unknown'");
        $this->check('legal_executive_runs', 'legal_executive_runs_days', 'period_to >= period_from and days_ahead between 7 and 365');

        Schema::create('legal_executive_steps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_executive_run_id')->constrained('legal_executive_runs')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->smallInteger('position');
            $table->string('step', 24);
            // Which of the six executives, and the declared specialist that answers for them.
            $table->string('role', 32);
            $table->string('agent_key', 48);
            $table->string('state', 16);
            $table->string('why', 96)->nullable();

            $table->string('engine', 32)->nullable();
            $table->string('engine_version', 64)->nullable();
            $table->string('basis', 12)->nullable();
            $table->jsonb('rule_version_ids')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('figures')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('findings')->default(DB::raw("'[]'::jsonb"));
            // What this step leaves in doubt, how much it found open, and how much of it is not listed.
            $table->jsonb('doubts')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('open')->default(DB::raw("'[]'::jsonb"));
            $table->integer('not_listed')->default(0);
            // The tasks and the requests for approval it opened, by their numbers.
            $table->jsonb('made')->default(DB::raw("'[]'::jsonb"));

            // What a reader has to hold for this step to be shown to them.
            $table->jsonb('company_ids')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('connection_ids')->default(DB::raw("'[]'::jsonb"));
            $table->jsonb('permissions')->default(DB::raw("'[]'::jsonb"));

            $table->foreignId('ai_message_id')->nullable()->constrained('ai_messages')->nullOnDelete();
            $table->string('words', 24)->default('not_asked');

            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_executive_run_id', 'step'], 'legal_executive_steps_one_per_run');
            $table->unique(['legal_executive_run_id', 'position'], 'legal_executive_steps_in_order');
            $table->index('legal_entity_id');
            $table->index('ai_message_id');
        });
        $this->oneOf('legal_executive_steps', 'state', self::STEP_STATES);
        $this->oneOf('legal_executive_steps', 'basis', self::BASES);
        $this->check('legal_executive_steps', 'legal_executive_steps_says_why_not', "state not in ('failed', 'refused') or why is not null");
        $this->check('legal_executive_steps', 'legal_executive_steps_ends', "(state = 'running') = (finished_at is null)");
        // A figure nobody can trace to its engine is not one of ours.
        $this->check('legal_executive_steps', 'legal_executive_steps_names_its_engine', "state <> 'done' or (engine is not null and engine_version is not null and basis is not null)");
        $this->check('legal_executive_steps', 'legal_executive_steps_rests_on_something', "state <> 'done' or jsonb_array_length(permissions) > 0");
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_executive_steps');
        Schema::dropIfExists('legal_executive_runs');
    }

    /** @param  list<string>  $values */
    private function oneOf(string $table, string $column, array $values): void
    {
        $list = implode(', ', array_map(static fn (string $one): string => "'{$one}'", $values));

        $this->check($table, "{$table}_{$column}_is_known", "{$column} is null or {$column} in ({$list})");
    }

    private function check(string $table, string $name, string $condition): void
    {
        DB::statement("alter table {$table} add constraint {$name} check ({$condition})");
    }
};
