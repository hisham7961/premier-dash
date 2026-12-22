<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the guardrails decided about one attempt, and the releases people gave afterwards.
 *
 * ## A decision is history, so it is written once
 *
 * The trigger refuses any later change to what a decision says. When a decision turns out to have
 * been wrong, the correction is its own row beside it: the person who was held is owed the record
 * that they were, and the person who corrected it is owed the record of what they corrected.
 *
 * The policy and rule version are kept twice, as links and inside the trace. The link is for
 * reading; the copy is so that the trace still says what governed after the policy has moved on.
 *
 * ## What the trace may hold
 *
 * Which records were read, of what kind and how severe; which policy answered and which of its
 * conditions matched; what was missing. Never the text of a record, a party's name or a figure:
 * those stay behind the permission that guards them, and the trace says where to look.
 *
 * ## A release names its end
 *
 * Every one has a reason and an expiry. An override and an emergency release also name the person
 * they are for, and an emergency release says which part of the check was not working. A release is
 * bound to the findings and the policy version it was given against, so that a new finding, or a
 * changed policy, is a new question.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_guardrail_decisions', function (Blueprint $table): void {
            $table->id();

            // One attempt can touch several companies, and each gets its own answer.
            $table->uuid('attempt_key');

            $table->string('scope_kind', 16);
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->cascadeOnDelete();

            $table->string('operation', 64);
            $table->string('subject_key', 160);
            $table->string('made_by', 16);
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();

            $table->string('finding', 24);
            $table->string('posture', 16);
            $table->string('effect', 16);

            // Links for reading. The trace carries its own copy, so losing one loses no history.
            $table->foreignId('legal_guardrail_policy_version_id')->nullable()
                ->constrained('legal_guardrail_policy_versions', 'id', 'legal_guardrail_decisions_version_foreign')
                ->nullOnDelete();
            $table->foreignId('legal_rule_version_id')->nullable()->constrained('legal_rule_versions')->restrictOnDelete();

            $table->text('reason_en');
            $table->text('reason_ar');
            $table->jsonb('request_summary');
            $table->jsonb('trace');

            $table->char('request_digest', 64);
            $table->char('findings_digest', 64);
            $table->timestampTz('decided_at');

            $table->index('attempt_key');
            $table->index(['legal_entity_id', 'decided_at']);
            $table->index(['company_id', 'decided_at']);
            $table->index(['effect', 'decided_at']);
            $table->index(['operation', 'request_digest']);
        });

        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_scope_kind_known',
            "scope_kind IN ('company', 'legal_entity')");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_company_scope_agrees',
            "(scope_kind = 'company') = (company_id IS NOT NULL)");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_entity_scope_agrees',
            "(scope_kind = 'legal_entity') = (legal_entity_id IS NOT NULL)");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_effect_known',
            "effect IN ('proceeded', 'warned', 'held', 'blocked', 'released')");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_posture_known',
            "posture IN ('observe', 'warn', 'hold', 'block')");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_made_by_known',
            "made_by IN ('person', 'schedule', 'assistant')");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_finding_known',
            "finding IN ('violation', 'suspected', 'evidence_missing', 'unknown', 'none', 'rule_stale', 'engine_unavailable', 'integration_unavailable')");

        // The two sentences that would be a lie: refusing over an absence, and refusing or holding
        // over a question nobody could answer.
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_absence_never_blocks',
            "effect <> 'blocked' OR finding NOT IN ('evidence_missing', 'unknown', 'none', 'suspected')");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_unknown_never_holds',
            "finding <> 'unknown' OR effect IN ('proceeded', 'warned')");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_a_refusal_names_its_policy',
            "effect NOT IN ('held', 'blocked') OR (trace -> 'policy') IS NOT NULL");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_reason_in_both_languages',
            "btrim(reason_en) <> '' AND btrim(reason_ar) <> ''");
        $this->check('legal_guardrail_decisions', 'legal_guardrail_decisions_digests_are_hex',
            "request_digest ~ '^[0-9a-f]{64}$' AND findings_digest ~ '^[0-9a-f]{64}$'");

        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_guardrail_decision_is_history() RETURNS trigger AS $$
            BEGIN
                IF (OLD.attempt_key, OLD.scope_kind, OLD.company_id, OLD.legal_entity_id, OLD.operation,
                    OLD.subject_key, OLD.made_by, OLD.finding, OLD.posture, OLD.effect,
                    OLD.legal_rule_version_id, OLD.reason_en, OLD.reason_ar, OLD.request_summary,
                    OLD.trace, OLD.request_digest, OLD.findings_digest, OLD.decided_at)
                   IS DISTINCT FROM
                   (NEW.attempt_key, NEW.scope_kind, NEW.company_id, NEW.legal_entity_id, NEW.operation,
                    NEW.subject_key, NEW.made_by, NEW.finding, NEW.posture, NEW.effect,
                    NEW.legal_rule_version_id, NEW.reason_en, NEW.reason_ar, NEW.request_summary,
                    NEW.trace, NEW.request_digest, NEW.findings_digest, NEW.decided_at) THEN
                    RAISE EXCEPTION 'a guardrail decision is never edited: record a correction beside it'
                        USING ERRCODE = 'check_violation';
                END IF;

                -- A person or a policy version may be removed; nothing may be put in their place.
                IF (NEW.actor_id IS NOT NULL AND NEW.actor_id IS DISTINCT FROM OLD.actor_id)
                   OR (NEW.legal_guardrail_policy_version_id IS NOT NULL
                       AND NEW.legal_guardrail_policy_version_id IS DISTINCT FROM OLD.legal_guardrail_policy_version_id) THEN
                    RAISE EXCEPTION 'a guardrail decision is never reattributed'
                        USING ERRCODE = 'check_violation';
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER legal_guardrail_decisions_are_history
                BEFORE UPDATE ON legal_guardrail_decisions
                FOR EACH ROW EXECUTE FUNCTION premier_guardrail_decision_is_history();
        SQL);

        Schema::create('legal_guardrail_releases', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_guardrail_decision_id')->constrained('legal_guardrail_decisions')->cascadeOnDelete();

            $table->string('scope_kind', 16);
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->cascadeOnDelete();

            $table->string('kind', 16);
            $table->string('operation', 64);
            $table->string('subject_key', 160);

            // What it was given against. A new finding or a changed policy asks again.
            $table->char('findings_digest', 64);
            $table->foreignId('legal_guardrail_policy_version_id')->nullable()
                ->constrained('legal_guardrail_policy_versions', 'id', 'legal_guardrail_releases_version_foreign')
                ->nullOnDelete();

            $table->text('reason');
            $table->string('basis', 32)->nullable();

            $table->foreignId('granted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('granted_to')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('granted_at');
            $table->timestampTz('expires_at');

            $table->foreignId('revoked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('revoked_at')->nullable();
            $table->text('revoked_reason')->nullable();

            $table->index(['operation', 'subject_key', 'expires_at']);
            $table->index('legal_guardrail_decision_id');
        });

        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_scope_kind_known',
            "scope_kind IN ('company', 'legal_entity')");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_company_scope_agrees',
            "(scope_kind = 'company') = (company_id IS NOT NULL)");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_entity_scope_agrees',
            "(scope_kind = 'legal_entity') = (legal_entity_id IS NOT NULL)");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_kind_known',
            "kind IN ('override', 'correction', 'emergency')");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_states_its_reason',
            "btrim(reason) <> ''");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_ends_after_it_starts',
            'expires_at > granted_at');
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_names_its_person',
            "kind = 'correction' OR granted_to IS NOT NULL");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_emergency_states_its_basis',
            "(kind = 'emergency') = (basis IS NOT NULL)");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_basis_known',
            "basis IS NULL OR basis IN ('engine_unavailable', 'rule_source_unavailable', 'integration_unavailable')");
        $this->check('legal_guardrail_releases', 'legal_guardrail_releases_revocation_is_whole',
            '(revoked_at IS NULL) = (revoked_reason IS NULL)');
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_guardrail_releases');

        DB::unprepared('DROP TRIGGER IF EXISTS legal_guardrail_decisions_are_history ON legal_guardrail_decisions');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_guardrail_decision_is_history()');

        Schema::dropIfExists('legal_guardrail_decisions');
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }
};
