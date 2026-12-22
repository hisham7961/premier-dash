<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a guardrail says, and every version of it that has ever been said.
 *
 * Two tables because a policy has two halves that change at different speeds. **Which operations it
 * is about** never changes: a policy for exports of one company is not edited into a policy for
 * approvals of another, it is ended and a new one written. **What it does about them** changes, and
 * each change is a new row.
 *
 * ## Which rows a policy speaks to
 *
 * Seven selectors, each empty where the policy does not mind: whose operation it is, the country or
 * place, the operation, the kind of breach, the activity, how severe, and the rule version it rests
 * on. The first is never empty. `scope_kind` says whether the policy belongs to the whole group, one
 * company or one legal person, and the two agreement checks make the column it names present, so a
 * row can never belong to nobody and be read by everybody.
 *
 * One policy per combination, held by a unique index. Two policies answering the same question
 * differently is not a tie to break, it is a contradiction nobody meant to write.
 *
 * ## Why a version is frozen the moment it is written
 *
 * An approval is given to exact words. A version that could be edited after somebody approved it
 * would carry their name on something they never read, and a past decision that names version 2 has to
 * find version 2 still saying what it said. The trigger below refuses any change to what a version
 * says; only where it stands may move.
 *
 * ## What the database itself refuses
 *
 * A version in force whose approved digest is not the digest of its own words. That is the one rule
 * worth stating twice, because every other protection in this engine assumes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_guardrail_policies', function (Blueprint $table): void {
            $table->id();

            $table->string('scope_kind', 16);
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->cascadeOnDelete();

            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();
            $table->string('operation', 64)->nullable();
            $table->string('violation_type', 32)->nullable();
            $table->string('activity_code', 64)->nullable();

            // Read as "this severe or worse", so one policy covers the bands above it.
            $table->string('severity', 16)->nullable();

            // Restricted: a rule version a policy rests on is part of why something was refused.
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampsTz();

            $table->index(['scope_kind', 'company_id']);
            $table->index(['scope_kind', 'legal_entity_id']);
        });

        $this->check('legal_guardrail_policies', 'legal_guardrail_policies_scope_kind_known',
            "scope_kind IN ('global', 'company', 'legal_entity')");
        $this->check('legal_guardrail_policies', 'legal_guardrail_policies_company_scope_agrees',
            "(scope_kind = 'company') = (company_id IS NOT NULL)");
        $this->check('legal_guardrail_policies', 'legal_guardrail_policies_entity_scope_agrees',
            "(scope_kind = 'legal_entity') = (legal_entity_id IS NOT NULL)");
        $this->check('legal_guardrail_policies', 'legal_guardrail_policies_violation_type_known',
            "violation_type IS NULL OR violation_type IN ('late_or_missing_filing', 'missing_registration', 'incomplete_records', 'wrong_tax_treatment', 'penalised_conduct')");
        $this->check('legal_guardrail_policies', 'legal_guardrail_policies_severity_known',
            "severity IS NULL OR severity IN ('critical', 'high', 'medium', 'low')");

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legal_guardrail_policies_one_per_combination
                ON legal_guardrail_policies (
                    scope_kind,
                    COALESCE(company_id, 0),
                    COALESCE(legal_entity_id, 0),
                    COALESCE(jurisdiction_id, 0),
                    COALESCE(operation, ''),
                    COALESCE(violation_type, ''),
                    COALESCE(activity_code, ''),
                    COALESCE(severity, ''),
                    COALESCE(legal_rule_version_id, 0)
                )
        SQL);

        Schema::create('legal_guardrail_policy_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_guardrail_policy_id')->constrained('legal_guardrail_policies')->cascadeOnDelete();
            $table->unsignedInteger('version_number');

            $table->string('state', 16)->default('proposed');

            // The gentlest of the three, so that a policy written without a word about it advises.
            $table->string('mode', 16)->default('advisory');
            $table->string('advice', 16)->default('observe');
            $table->string('trigger', 16)->default('on_finding');

            $table->string('title', 160);
            $table->string('title_ar', 160);
            $table->text('rationale');

            // No defaults on these four, on purpose: what happens when the policy cannot be applied
            // as written is a decision somebody makes, and a default would make it for them.
            $table->string('on_outage', 16);
            $table->string('on_stale_rule', 16);
            $table->string('on_integration_unavailable', 16);
            $table->string('on_missing_evidence', 16);

            $table->unsignedSmallInteger('escalate_after_hours')->nullable();

            // A version whose whole content is "this policy no longer applies". It goes through the
            // same approval as any other, because ending a protection is a change to it.
            $table->boolean('ends_policy')->default(false);

            $table->unsignedSmallInteger('definition_version');
            $table->char('definition_digest', 64);
            $table->char('approved_digest', 64)->nullable();

            $table->foreignId('restores_version_id')->nullable()
                ->constrained('legal_guardrail_policy_versions')->nullOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('proposed_at');
            $table->foreignId('put_in_force_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('in_force_from')->nullable();
            $table->timestampTz('in_force_until')->nullable();

            $table->unique(['legal_guardrail_policy_id', 'version_number'], 'legal_guardrail_versions_number_unique');
            $table->index('approval_id');
        });

        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_state_known',
            "state IN ('proposed', 'live', 'superseded')");
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_mode_known',
            "mode IN ('advisory', 'approval', 'enforcement')");
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_advice_known',
            "advice IN ('observe', 'warn')");
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_trigger_known',
            "\"trigger\" IN ('every_time', 'on_finding')");
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_behaviours_known',
            "on_outage IN ('proceed', 'hold', 'block')
             AND on_stale_rule IN ('proceed', 'hold', 'block')
             AND on_integration_unavailable IN ('proceed', 'hold', 'block')
             AND on_missing_evidence IN ('proceed', 'hold')");

        // Refusing needs something to refuse over. A policy that blocked every time would be a
        // switch that turns an operation off, resting on no rule at all.
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_enforcement_needs_a_finding',
            "mode <> 'enforcement' OR \"trigger\" = 'on_finding'");

        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_behaviour_within_mode',
            "(mode = 'enforcement')
             OR (mode = 'approval' AND on_outage <> 'block' AND on_stale_rule <> 'block' AND on_integration_unavailable <> 'block')
             OR (mode = 'advisory' AND on_outage = 'proceed' AND on_stale_rule = 'proceed' AND on_integration_unavailable = 'proceed' AND on_missing_evidence = 'proceed')");

        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_in_force_is_approved',
            "state = 'proposed' OR (approved_digest IS NOT NULL AND approved_digest = definition_digest AND in_force_from IS NOT NULL)");
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_superseded_has_an_end',
            "(state = 'superseded') = (in_force_until IS NOT NULL)");
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_digests_are_hex',
            "definition_digest ~ '^[0-9a-f]{64}$' AND (approved_digest IS NULL OR approved_digest ~ '^[0-9a-f]{64}$')");
        $this->check('legal_guardrail_policy_versions', 'legal_guardrail_versions_words_are_not_blank',
            "btrim(title) <> '' AND btrim(title_ar) <> '' AND btrim(rationale) <> ''");

        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX legal_guardrail_versions_one_live
                ON legal_guardrail_policy_versions (legal_guardrail_policy_id)
             WHERE state = 'live'
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_guardrail_version_is_frozen() RETURNS trigger AS $$
            BEGIN
                IF (OLD.legal_guardrail_policy_id, OLD.version_number, OLD.mode, OLD.advice, OLD."trigger",
                    OLD.title, OLD.title_ar, OLD.rationale, OLD.on_outage, OLD.on_stale_rule,
                    OLD.on_integration_unavailable, OLD.on_missing_evidence, OLD.escalate_after_hours,
                    OLD.ends_policy, OLD.definition_version, OLD.definition_digest)
                   IS DISTINCT FROM
                   (NEW.legal_guardrail_policy_id, NEW.version_number, NEW.mode, NEW.advice, NEW."trigger",
                    NEW.title, NEW.title_ar, NEW.rationale, NEW.on_outage, NEW.on_stale_rule,
                    NEW.on_integration_unavailable, NEW.on_missing_evidence, NEW.escalate_after_hours,
                    NEW.ends_policy, NEW.definition_version, NEW.definition_digest) THEN
                    RAISE EXCEPTION 'a guardrail version is never edited: write a new one'
                        USING ERRCODE = 'check_violation';
                END IF;

                IF OLD.state = 'superseded' AND NEW.state <> 'superseded' THEN
                    RAISE EXCEPTION 'a superseded guardrail version does not come back: write a new one that restores it'
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_guardrail_versions_are_frozen
                BEFORE UPDATE ON legal_guardrail_policy_versions
                FOR EACH ROW EXECUTE FUNCTION premier_guardrail_version_is_frozen();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS legal_guardrail_versions_are_frozen ON legal_guardrail_policy_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_guardrail_version_is_frozen()');

        Schema::dropIfExists('legal_guardrail_policy_versions');
        Schema::dropIfExists('legal_guardrail_policies');
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }
};
