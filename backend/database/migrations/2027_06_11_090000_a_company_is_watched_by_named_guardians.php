<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The guardians of a company: how each watches, what it looked at, what it found, the incident that makes
 * of it, what could be done, what was forecast and what came of it.
 *
 * What was found and every step of an incident is only added to. An incident and a remedy have a state that
 * moves, and their history says how.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('strategy_guardians', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('guardian', 32);
            $table->boolean('is_on')->default(true);
            $table->string('cadence', 16);
            $table->unsignedSmallInteger('hour');
            $table->unsignedSmallInteger('weekday')->nullable();
            $table->unsignedSmallInteger('month_day')->nullable();
            $table->unsignedSmallInteger('look_back_days');
            $table->unsignedSmallInteger('horizon_days');
            $table->string('sensitivity', 8)->default('normal');
            $table->jsonb('limits')->default('{}');
            $table->jsonb('left_out')->default('[]');
            $table->boolean('hears_changes')->default(true);
            $table->unsignedSmallInteger('rest_hours');
            $table->boolean('opens_tasks')->default(false);
            $table->string('tells_from', 16)->default('high');
            $table->jsonb('told_to')->default('[]');
            $table->unsignedSmallInteger('quiet_days');
            $table->unsignedSmallInteger('priority')->default(2);
            $table->unsignedInteger('version')->default(1);
            $table->timestampTz('on_since')->nullable();
            $table->timestampTz('looked_at')->nullable();
            $table->string('last_slot', 32)->nullable();
            $table->jsonb('heard')->default('{}');
            $table->timestampTz('heard_since')->nullable();
            $table->timestampTz('heard_last')->nullable();
            $table->timestampTz('asked_at')->nullable();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->jsonb('struggles')->default('{}');
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'guardian']);
            $table->unique(['id', 'legal_entity_id']);
            $table->index('asked_by');
        });

        DB::statement("ALTER TABLE strategy_guardians ADD CONSTRAINT strategy_guardians_cadence CHECK (cadence IN ('daily', 'weekly', 'monthly', 'quarterly'))");
        DB::statement("ALTER TABLE strategy_guardians ADD CONSTRAINT strategy_guardians_sensitivity CHECK (sensitivity IN ('calm', 'normal', 'keen'))");
        DB::statement('ALTER TABLE strategy_guardians ADD CONSTRAINT strategy_guardians_clock CHECK (hour BETWEEN 0 AND 23 AND weekday BETWEEN 0 AND 6 AND month_day BETWEEN 1 AND 28)');
        DB::statement('ALTER TABLE strategy_guardians ADD CONSTRAINT strategy_guardians_days CHECK (look_back_days BETWEEN 7 AND 365 AND horizon_days BETWEEN 7 AND 365 AND quiet_days BETWEEN 0 AND 90 AND rest_hours BETWEEN 1 AND 168 AND priority BETWEEN 1 AND 3)');

        Schema::create('strategy_guardian_versions', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('guardian_id');
            $table->unsignedInteger('version');
            $table->jsonb('settings');
            $table->jsonb('changes');
            $table->text('because');
            $table->foreignId('changed_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->timestampsTz();

            $table->unique(['guardian_id', 'version']);
            $table->index('legal_entity_id');
            $table->index('changed_by');
            $table->index('approval_id');
            $table->foreign(['guardian_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_guardians')->restrictOnDelete();
        });
        DB::statement('ALTER TABLE strategy_guardian_versions ADD CONSTRAINT strategy_guardian_versions_after_the_first CHECK (version > 1)');
        self::keep('strategy_guardian_versions');

        Schema::create('strategy_guardian_proposals', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('guardian_id');
            $table->unsignedInteger('instead_of');
            $table->string('title');
            $table->jsonb('settings');
            $table->jsonb('changes');
            $table->jsonb('learned')->nullable();
            $table->text('because')->nullable();
            $table->string('state', 16)->default('suggested');
            $table->foreignId('proposed_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->timestampsTz();

            $table->index(['legal_entity_id', 'state']);
            $table->index('proposed_by');
            $table->index('approval_id');
            $table->foreign(['guardian_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_guardians')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_guardian_proposals ADD CONSTRAINT strategy_guardian_proposals_state CHECK (state IN ('suggested', 'proposed', 'adopted', 'refused', 'withdrawn'))");
        DB::statement("ALTER TABLE strategy_guardian_proposals ADD CONSTRAINT strategy_guardian_proposals_somebody_asks CHECK (state = 'suggested' OR state = 'withdrawn' OR proposed_by IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX strategy_guardian_proposals_one_waits ON strategy_guardian_proposals (guardian_id) WHERE state IN ('suggested', 'proposed')");

        Schema::create('strategy_guard_runs', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('guardian_id');
            $table->string('guardian', 32);
            $table->unsignedInteger('guardian_version');
            $table->string('slot', 64);
            $table->string('because', 16);
            $table->jsonb('heard')->default('[]');
            $table->string('state', 16);
            $table->date('days_from');
            $table->date('days_to');
            $table->date('ahead_to');
            $table->timestampTz('data_as_of')->nullable();
            $table->jsonb('coverage')->default('[]');
            $table->jsonb('checks')->default('[]');
            $table->jsonb('counts')->default('{}');
            $table->timestampTz('started_at');
            $table->timestampTz('finished_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['guardian_id', 'slot']);
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'started_at']);
            $table->foreign(['guardian_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_guardians')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_guard_runs ADD CONSTRAINT strategy_guard_runs_state CHECK (state IN ('running', 'done', 'partly', 'held'))");
        DB::statement("ALTER TABLE strategy_guard_runs ADD CONSTRAINT strategy_guard_runs_because CHECK (because IN ('schedule', 'change', 'asked'))");

        Schema::create('strategy_incidents', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('guardian_id');
            $table->string('guardian', 32);
            $table->string('cause', 64);
            $table->string('subject', 191)->nullable();
            // Named only where the books of the company cannot be added, so that one of them is meant.
            $table->unsignedBigInteger('book_id')->nullable();
            $table->char('key', 64);
            $table->string('state', 16)->default('open');
            $table->string('severity', 16);
            $table->string('first_severity', 16);
            $table->string('urgency', 16);
            $table->string('direction', 8);
            $table->jsonb('titled');
            $table->jsonb('told');
            $table->jsonb('confidence');
            $table->jsonb('diagnosis')->default('[]');
            $table->jsonb('impact')->default('[]');
            $table->jsonb('missing')->default('[]');
            $table->jsonb('objective')->nullable();
            $table->jsonb('detectors');
            $table->char('digest', 64);
            $table->date('on_day');
            $table->timestampTz('data_as_of')->nullable();
            $table->unsignedInteger('seen_times')->default(1);
            $table->unsignedInteger('reopened_times')->default(0);
            $table->timestampTz('opened_at');
            $table->timestampTz('last_seen_at');
            $table->timestampTz('last_changed_at');
            $table->timestampTz('escalated_at')->nullable();
            $table->timestampTz('told_at')->nullable();
            $table->string('told_severity', 16)->nullable();
            $table->date('quiet_until')->nullable();
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->string('closed_why', 32)->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('verdict', 16)->nullable();
            $table->foreignId('verdict_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('verdict_at')->nullable();
            $table->unsignedBigInteger('profile_version_id')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'key']);
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state', 'severity']);
            $table->index('guardian_id');
            $table->foreign('book_id')->references('id')->on('companies')->restrictOnDelete();
            $table->index('book_id');
            $table->index('holder_id');
            $table->index('closed_by');
            $table->index('verdict_by');
            $table->index('profile_version_id');
            $table->foreign(['guardian_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_guardians')->restrictOnDelete();
            $table->foreign(['profile_version_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_profile_versions')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_state CHECK (state IN ('open', 'taken', 'snoozed', 'muted', 'settled', 'closed'))");
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_severity CHECK (severity IN ('critical', 'high', 'medium', 'low') AND first_severity IN ('critical', 'high', 'medium', 'low'))");
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_urgency CHECK (urgency IN ('now', 'soon', 'later'))");
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_verdict CHECK (verdict IS NULL OR verdict IN ('right', 'false_alarm', 'known'))");
        DB::statement("ALTER TABLE strategy_incidents ADD CONSTRAINT strategy_incidents_quiet CHECK (state <> 'snoozed' OR quiet_until IS NOT NULL)");

        Schema::create('strategy_findings', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('incident_id');
            $table->unsignedBigInteger('run_id');
            $table->string('detector', 64);
            $table->string('engine', 64);
            $table->string('severity', 16);
            $table->string('direction', 8);
            $table->jsonb('titled');
            $table->jsonb('told');
            $table->jsonb('method');
            $table->jsonb('look_at')->nullable();
            $table->jsonb('figures');
            $table->jsonb('limits');
            $table->jsonb('limitations');
            $table->jsonb('confidence');
            $table->date('days_from');
            $table->date('days_to');
            $table->timestampTz('data_as_of')->nullable();
            $table->char('digest', 64);
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['id', 'legal_entity_id']);
            $table->index(['incident_id', 'id']);
            $table->index('legal_entity_id');
            $table->index('run_id');
            $table->foreign(['incident_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_incidents')->restrictOnDelete();
            $table->foreign(['run_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_guard_runs')->restrictOnDelete();
        });
        self::keep('strategy_findings');

        Schema::create('strategy_incident_steps', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('incident_id');
            $table->string('step', 32);
            $table->jsonb('said');
            $table->text('note')->nullable();
            $table->foreignId('by')->nullable()->constrained('users')->restrictOnDelete();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->index(['incident_id', 'id']);
            $table->index('legal_entity_id');
            $table->index('by');
            $table->foreign(['incident_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_incidents')->restrictOnDelete();
        });
        self::keep('strategy_incident_steps');

        Schema::create('strategy_remedies', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('incident_id');
            $table->string('way', 48);
            $table->unsignedSmallInteger('rank');
            $table->string('state', 16)->default('offered');
            $table->string('weight', 16);
            $table->string('risk', 8);
            $table->string('effort', 8);
            $table->string('role', 32);
            $table->jsonb('titled');
            $table->jsonb('told');
            $table->jsonb('expected');
            $table->jsonb('assumptions')->default('[]');
            $table->jsonb('simulated')->default('[]');
            $table->jsonb('cost')->nullable();
            $table->jsonb('benefit')->nullable();
            $table->string('measure', 64)->nullable();
            $table->jsonb('measure_of')->default('{}');
            $table->string('better', 8)->nullable();
            $table->unsignedSmallInteger('measure_days');
            $table->decimal('expected_change', 12, 4)->nullable();
            $table->unsignedInteger('version')->default(1);
            $table->char('digest', 64);
            // As it read when it was chosen, in the language of whoever chose it: an approval holds for these words.
            $table->string('title')->nullable();
            $table->jsonb('asked')->nullable();
            $table->text('because')->nullable();
            $table->foreignId('holder_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->unsignedBigInteger('task_id')->nullable();
            $table->date('due_on')->nullable();
            $table->date('started_on')->nullable();
            $table->date('done_on')->nullable();
            $table->text('done_note')->nullable();
            $table->date('measure_on')->nullable();
            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->jsonb('change')->nullable();
            $table->jsonb('beside')->default('[]');
            $table->string('outcome', 16)->nullable();
            $table->timestampTz('measured_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['incident_id', 'way']);
            $table->unique(['id', 'legal_entity_id']);
            $table->index(['legal_entity_id', 'state', 'measure_on']);
            $table->index('holder_id');
            $table->index('asked_by');
            $table->index('approval_id');
            $table->foreign(['incident_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_incidents')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_remedies ADD CONSTRAINT strategy_remedies_state CHECK (state IN ('offered', 'waiting', 'approved', 'refused', 'underway', 'done', 'measured', 'dropped'))");
        DB::statement("ALTER TABLE strategy_remedies ADD CONSTRAINT strategy_remedies_weight CHECK (weight IN ('nothing', 'light', 'material') AND risk IN ('low', 'medium', 'high') AND effort IN ('none', 'low', 'medium', 'high'))");
        DB::statement("ALTER TABLE strategy_remedies ADD CONSTRAINT strategy_remedies_outcome CHECK (outcome IS NULL OR outcome IN ('reached', 'partly', 'missed', 'worse', 'unknown'))");
        // Nothing that is material goes ahead without the approval it stands on.
        DB::statement("ALTER TABLE strategy_remedies ADD CONSTRAINT strategy_remedies_approved CHECK (weight <> 'material' OR state IN ('offered', 'dropped') OR approval_id IS NOT NULL)");

        Schema::create('strategy_forecasts', static function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->unsignedBigInteger('guardian_id');
            $table->string('metric', 64);
            $table->date('made_on');
            $table->date('days_from');
            $table->date('days_to');
            $table->jsonb('expected');
            $table->jsonb('low')->nullable();
            $table->jsonb('high')->nullable();
            $table->jsonb('past')->nullable();
            $table->string('method', 48);
            $table->unsignedSmallInteger('observations');
            $table->unsignedSmallInteger('folds');
            $table->decimal('error_percent', 12, 4)->nullable();
            $table->jsonb('limitations')->default('[]');
            $table->string('state', 16)->default('waiting');
            $table->jsonb('actual')->nullable();
            $table->decimal('off_percent', 12, 4)->nullable();
            $table->boolean('was_within')->nullable();
            $table->timestampTz('checked_at')->nullable();
            $table->jsonb('needs')->default('[]');
            $table->timestampsTz();

            $table->unique(['legal_entity_id', 'metric', 'days_from', 'days_to'], 'strategy_forecasts_once');
            $table->index(['legal_entity_id', 'state', 'days_to']);
            $table->index('guardian_id');
            $table->foreign(['guardian_id', 'legal_entity_id'])->references(['id', 'legal_entity_id'])->on('strategy_guardians')->restrictOnDelete();
        });
        DB::statement("ALTER TABLE strategy_forecasts ADD CONSTRAINT strategy_forecasts_state CHECK (state IN ('waiting', 'checked', 'unknown'))");
    }

    private static function keep(string $table): void
    {
        DB::unprepared("CREATE TRIGGER {$table}_are_kept BEFORE UPDATE ON {$table} FOR EACH ROW EXECUTE FUNCTION premier_strategy_row_is_kept()");
    }

    public function down(): void
    {
        foreach (['forecasts', 'remedies', 'incident_steps', 'findings', 'incidents', 'guard_runs', 'guardian_proposals', 'guardian_versions', 'guardians'] as $table) {
            Schema::dropIfExists('strategy_'.$table);
        }
    }
};
