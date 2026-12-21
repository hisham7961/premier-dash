<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One approvals table, shared, for every act that needs a person to say yes.
 *
 * V4 §2's reuse table is explicit about this one: "Workflow/approval capability (if absent or
 * incomplete, implement shared reusable primitives) ... never build a legal-only competing
 * workflow engine". The repository's nearest existing primitive is `PlanningAssumptionLog`, which
 * is approval-shaped but belongs to cash-flow planning: its row is a planned figure, its statuses
 * are that figure's lifecycle, and its scope is a single `company_id`. Nothing in it generalises
 * to "a person authorised this exact payload, to this exact recipient, under this rule version,
 * until this moment".
 *
 * So this table is general and lives in `Domain\Approvals`, not under `Domain\Legal`. The legal
 * centre is its first caller, not its owner.
 *
 * ## What §4 of the specification actually demands
 *
 * "Approval is necessary but not sufficient: it must be specific to recipient, payload, company,
 * jurisdiction, version, expiry and operation. Bind approvals to exact immutable payload hashes;
 * changes invalidate approval."
 *
 * Seven bindings, and each one is a column here:
 *
 * | Binding      | Column                                     |
 * |--------------|--------------------------------------------|
 * | operation    | `operation`                                |
 * | payload      | `payload` + `payload_digest`               |
 * | company      | `scope_kind` + `company_id`                |
 * | jurisdiction | `jurisdiction_id`                          |
 * | version      | `subject_version`                          |
 * | recipient    | `recipient`                                |
 * | expiry       | `expires_at`                               |
 *
 * An approval that does not carry all seven is an approval of something vaguer than what was done
 * with it, which is the whole failure the paragraph is written against.
 *
 * ## Replay
 *
 * §29 names "approval replay" and "repeated external action attempts" among the security
 * scenarios that must be tested. A column cannot be tested into existence afterwards, so the
 * claim is in the schema: `consumed_at`, `consumed_by` and `consumption_reference`, with a partial
 * unique index that lets a single-use approval be claimed exactly once. `ApprovalGate::consume()`
 * claims it with a conditional UPDATE, so two concurrent submissions cannot both win.
 *
 * ## Scope
 *
 * `company_id` and `legal_entity_id` are both nullable, which would normally be exactly the trap
 * `LegalSchemaScopeTest` exists to catch — a nullable scope column is a row that belongs to
 * nobody and is therefore shown to everybody. The escape is `scope_kind`: a CHECK constraint makes
 * the kind and the id agree, so the id is guaranteed present whenever the kind names it, and
 * `ApprovalScope` branches on the kind rather than coalescing a null. A `global` approval — a
 * country pack, a published rule version, public legal knowledge under §29 — carries no company
 * and is gated by permission at the route, which is what §29 permits for knowledge that holds no
 * company fact.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('approvals', function (Blueprint $table) {
            $table->id();

            // What is being approved.
            $table->string('operation', 96);
            $table->string('subject_type', 96)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_version', 96)->nullable();

            // Who it affects, and under whose law.
            $table->string('scope_kind', 16);
            // Cascades rather than nulls, and the CHECK below is the reason. `nullOnDelete` would
            // set this to NULL while `scope_kind` still said 'company', which the
            // `approvals_company_scope_agrees` CHECK forbids — so the DELETE would fail, and a
            // single stale company-scoped approval would be enough to block removing the company
            // or purging the Odoo connection it hangs off. An approval for a company that no
            // longer exists cannot be acted on anyway: the act it authorises has nothing to act
            // on. The `approval_events` rows go with it, which loses that decision's own history;
            // what §29 asks for survives in `audit_logs`, whose `company_id` nulls on delete
            // instead of cascading, so the row itself — actor, action, subject, moment — stays.
            $table->foreignId('company_id')->nullable()->constrained('companies')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->nullable()->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();

            // Where it goes, if it goes anywhere outside Premier.
            $table->string('recipient', 255)->nullable();

            // Exactly what was approved. The digest is of the canonical encoding of `payload`;
            // `ApprovalDigest` is the one place that computes it.
            $table->jsonb('payload');
            $table->char('payload_digest', 64);

            $table->string('status', 16)->default('pending');

            // Nulls rather than cascades, and the direction of failure is the whole argument.
            //
            // None of the three actor keys fires in ordinary operation: `User` is soft-deleted
            // everywhere in this codebase and nothing in `app/` calls `forceDelete()`. What they
            // decide is what happens the day something does hard-delete a user — an erasure
            // request, a console script, a future purge. `cascadeOnDelete` here would SILENTLY
            // DELETE the record of the official act this approval authorised: approved, consumed,
            // externally filed, gone because an employee left. §4 calls this row the one record
            // an official act hangs on, so it cannot be keyed to a current employee.
            //
            // `nullOnDelete` fails loudly instead — the row survives, and the attribution CHECKs
            // below refuse the delete outright where a name is what makes a row meaningful.
            // `audit_logs.user_id` nulls for the same reason. Nullable only for that case:
            // `ApprovalGate` always writes a requester, and `requested_at` beside it is NOT NULL,
            // so the act keeps its moment either way. Every comparison of `requested_by` against
            // a live user — who may withdraw, who counts as a second person — fails closed on
            // NULL, because `(int) null` is 0 and no user has id 0.
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at')->useCurrent();
            $table->text('request_note')->nullable();

            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_note')->nullable();

            // What the decider says their standing is. §4 asks that "new legal rules and sensitive
            // interpretations require qualified human review before activation"; until M7's advisor
            // qualification records exist, this is the decider's own stated standing, recorded as
            // a claim and labelled as one. It is never read as proof of a licence.
            $table->string('decider_qualification', 255)->nullable();

            // The moment after which this approval authorises nothing. §29's "stale approvals".
            $table->timestampTz('expires_at')->nullable();

            // Claimed once, by whatever acted on it. §29's "approval replay".
            $table->timestampTz('consumed_at')->nullable();
            $table->foreignId('consumed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('consumption_reference', 255)->nullable();

            // §30's idempotency keys: a retried request must not raise a second approval.
            $table->string('idempotency_key', 128)->nullable();

            $table->timestampsTz();

            $table->index(['status', 'operation']);
            $table->index(['company_id', 'status']);
            $table->index(['legal_entity_id', 'status']);
            $table->index(['subject_type', 'subject_id']);
            $table->index('expires_at');
        });

        // One pending approval per idempotency key. A retry of the same request finds the row that
        // already exists rather than raising a second one; two different requests may reuse a key
        // only after the first has been decided, which is what makes the key a request identifier
        // and not a lock.
        DB::statement(<<<'SQL'
            CREATE UNIQUE INDEX approvals_idempotency_key_unique
                ON approvals (idempotency_key)
                WHERE idempotency_key IS NOT NULL AND status = 'pending'
        SQL);

        $this->check('approvals', 'approvals_status_known', <<<'SQL'
            status IN ('pending', 'approved', 'rejected', 'withdrawn', 'superseded')
        SQL);

        $this->check('approvals', 'approvals_scope_kind_known', <<<'SQL'
            scope_kind IN ('global', 'company', 'legal_entity')
        SQL);

        // The kind and the id agree, in both directions. This is what makes the two nullable scope
        // columns safe to branch on: `scope_kind = 'company'` guarantees `company_id`.
        $this->check('approvals', 'approvals_company_scope_agrees', <<<'SQL'
            (scope_kind = 'company') = (company_id IS NOT NULL)
        SQL);

        $this->check('approvals', 'approvals_entity_scope_agrees', <<<'SQL'
            (scope_kind = 'legal_entity') = (legal_entity_id IS NOT NULL)
        SQL);

        // A decision is attributed and timed, or it has not happened.
        $this->check('approvals', 'approvals_decision_is_attributed', <<<'SQL'
            (status = 'pending') = (decided_by IS NULL AND decided_at IS NULL)
        SQL);

        // Nothing is consumed before it is approved, and a consumption is attributed.
        //
        // `consumed_by` is ON DELETE SET NULL, so a HARD delete of that user would strip the name
        // and this CHECK would then refuse the delete. That is deliberate and it is the loud
        // failure: a row saying an authority was spent, by nobody, is worse than a refusal. It
        // does not arise in ordinary operation — `User` is soft-deleted everywhere in this
        // codebase and nothing in `app/` calls `forceDelete()` — and a future erasure path has to
        // decide what becomes of these rows rather than discover it. See the note on the actor
        // columns above.
        $this->check('approvals', 'approvals_consumption_follows_approval', <<<'SQL'
            consumed_at IS NULL OR (status = 'approved' AND consumed_by IS NOT NULL)
        SQL);

        $this->check('approvals', 'approvals_digest_is_lowercase_hex', <<<'SQL'
            payload_digest ~ '^[0-9a-f]{64}$'
        SQL);

        Schema::create('approval_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('approval_id')->constrained('approvals')->cascadeOnDelete();
            $table->string('action', 32);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16)->nullable();
            $table->char('payload_digest', 64)->nullable();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();
            $table->timestampTz('occurred_at')->useCurrent();

            $table->index(['approval_id', 'occurred_at']);
        });

        $this->check('approval_events', 'approval_events_action_known', <<<'SQL'
            action IN ('requested', 'approved', 'rejected', 'withdrawn', 'superseded', 'consumed', 'refused')
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('approval_events');
        Schema::dropIfExists('approvals');
    }

    /**
     * Add a CHECK constraint.
     *
     * DDL takes no bound parameters, so the expression is interpolated. Every caller above passes
     * a literal written in this file, and the guard below refuses anything that is not a name, so
     * a future edit cannot turn this into a hole: the names are checked, and the expressions are
     * the ones on the page.
     */
    private function check(string $table, string $name, string $expression): void
    {
        if (preg_match('/^[a-z_]+$/', $table) !== 1 || preg_match('/^[a-z_]+$/', $name) !== 1) {
            throw new InvalidArgumentException('A table or constraint name must be lowercase letters and underscores.');
        }

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }
};
