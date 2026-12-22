<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a change to a company's record has to carry before it is written.
 *
 * Three things were missing. Places and registrations had readers and no writer, so nobody could say
 * where one came from or what it said before. A fact could be replaced by a later one and by nothing
 * else: a wrong entry with the same start date broke the period CHECK, and a holding that ended with
 * no successor could not end at all. And a change to a name or a form left no trace of the old one.
 *
 * ## A fact that ended, and a fact that was never true
 *
 * `effective_to` says a fact stopped being true. `withdrawn_at` says it was recorded in error and
 * answers no date at all. They are different statements about a past year, so they are two columns,
 * and a withdrawal always says why.
 *
 * ## `legal_entity_changes`
 *
 * One row per change to an entity's identity, a place, a registration or a fact: since when, on whose
 * word, on what paper, by which act, and whether what the entity owes was worked out again because
 * of it. For identity, places and registrations it also holds the values before and after, which is
 * what lets last March be read as it stood. For facts it holds none: a fact keeps its own rows, and
 * a second copy of a shareholding would be one more place to mask.
 *
 * Append only, in the database. What may still move is the answer to "was it worked out again".
 */
return new class extends Migration
{
    private const PROVENANCES = "('observed', 'asserted', 'verified')";

    public function up(): void
    {
        Schema::table('legal_entity_facts', function (Blueprint $table): void {
            $table->timestampTz('withdrawn_at')->nullable();
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('closing_note')->nullable();
            $table->unsignedBigInteger('evidence_document_id')->nullable()->index();
        });

        $this->check('legal_entity_facts', 'withdrawal_says_why', "withdrawn_at is null or btrim(coalesce(closing_note, '')) <> ''");
        $this->documentOf('legal_entity_facts');

        foreach (['legal_entity_establishments', 'legal_entity_registrations'] as $name) {
            Schema::table($name, function (Blueprint $table): void {
                $table->string('provenance', 16)->default('asserted');
                $table->foreignId('verified_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestampTz('verified_at')->nullable();
                $table->unsignedBigInteger('evidence_document_id')->nullable()->index();
            });

            $this->check($name, 'provenance_known', 'provenance in '.self::PROVENANCES);
            // The moment, and not the person: a CHECK on a key that empties when somebody leaves
            // makes that person impossible to remove.
            $this->check($name, 'verification_is_dated', "provenance <> 'verified' or verified_at is not null");
            $this->documentOf($name);
        }

        Schema::table('legal_entity_registrations', function (Blueprint $table): void {
            // A tax group files under one number that several companies hold. Said out loud, because
            // otherwise the same number on two companies is a mistake and is refused.
            $table->boolean('group_registration')->default(false);
            // The fiscal position in Odoo whose foreign VAT number bears this registration out.
            $table->foreignId('fiscal_position_id')->nullable()->constrained('fiscal_positions')->nullOnDelete();
        });

        Schema::create('legal_entity_changes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            $table->string('subject', 16);
            // The row it is about. Not a foreign key: four tables, and the row outlives none of them.
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->string('subject_key', 48)->nullable();
            $table->string('action', 16);

            $table->jsonb('before')->nullable();
            $table->jsonb('after')->nullable();
            $table->date('effective_on')->nullable();

            $table->string('provenance', 16)->default('asserted');
            $table->text('source_note')->nullable();
            $table->unsignedBigInteger('evidence_document_id')->nullable()->index();
            $table->unsignedBigInteger('caused_by_act_id')->nullable()->index();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at')->useCurrent();

            // Whether this one asks for the entity's duties to be worked out again, and what came of it.
            $table->boolean('material')->default(false);
            $table->timestampTz('evaluated_at')->nullable();
            $table->jsonb('evaluation')->nullable();

            $table->index(['legal_entity_id', 'recorded_at']);
            $table->index(['subject', 'subject_id']);
        });

        $this->check('legal_entity_changes', 'subject_known', "subject in ('identity', 'fact', 'establishment', 'registration', 'ownership', 'capital', 'link')");
        $this->check('legal_entity_changes', 'action_known', "action in ('recorded', 'replaced', 'corrected', 'ended', 'withdrawn', 'verified', 'changed')");
        $this->check('legal_entity_changes', 'provenance_known', 'provenance in '.self::PROVENANCES);
        // A fact's words stay in the fact, where they are masked.
        $this->check('legal_entity_changes', 'facts_are_not_copied', "subject in ('identity', 'establishment', 'registration') or (before is null and after is null)");
        $this->check('legal_entity_changes', 'evaluation_is_dated', '(evaluated_at is null) = (evaluation is null)');
        $this->documentOf('legal_entity_changes');

        DB::statement(
            'alter table legal_entity_changes add constraint legal_entity_changes_cause_foreign'
            .' foreign key (caused_by_act_id, legal_entity_id)'
            .' references legal_governance_acts (id, legal_entity_id) on delete set null (caused_by_act_id)'
        );

        DB::unprepared(<<<'SQL'
            create or replace function premier_legal_entity_change_is_kept() returns trigger as $$
            begin
                if tg_op = 'DELETE' then
                    raise exception 'a recorded change to a legal entity is kept (change %)', old.id
                        using errcode = 'check_violation';
                end if;

                if (to_jsonb(new) - 'evaluated_at' - 'evaluation') is distinct from (to_jsonb(old) - 'evaluated_at' - 'evaluation')
                   or (old.evaluated_at is not null and new.evaluated_at is distinct from old.evaluated_at) then
                    raise exception 'a recorded change to a legal entity cannot be rewritten (change %)', old.id
                        using errcode = 'check_violation';
                end if;

                return new;
            end;
            $$ language plpgsql;

            create trigger legal_entity_changes_are_kept
            before update or delete on legal_entity_changes
            for each row when (pg_trigger_depth() = 0)
            execute function premier_legal_entity_change_is_kept();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_entity_changes');
        DB::statement('drop function if exists premier_legal_entity_change_is_kept() cascade');

        Schema::table('legal_entity_registrations', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('fiscal_position_id');
            $table->dropColumn('group_registration');
        });

        foreach (['legal_entity_establishments', 'legal_entity_registrations'] as $name) {
            DB::statement("alter table {$name} drop constraint if exists {$name}_evidence_foreign");
            DB::statement("alter table {$name} drop constraint if exists {$name}_provenance_known");
            DB::statement("alter table {$name} drop constraint if exists {$name}_verification_is_dated");

            Schema::table($name, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('verified_by');
                $table->dropColumn(['provenance', 'verified_at', 'evidence_document_id']);
            });
        }

        DB::statement('alter table legal_entity_facts drop constraint if exists legal_entity_facts_evidence_foreign');
        DB::statement('alter table legal_entity_facts drop constraint if exists legal_entity_facts_withdrawal_says_why');

        Schema::table('legal_entity_facts', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('closed_by');
            $table->dropColumn(['withdrawn_at', 'closing_note', 'evidence_document_id']);
        });
    }

    /** The paper behind a row, which is always one of the same entity's papers. */
    private function documentOf(string $table): void
    {
        DB::statement(
            "alter table {$table} add constraint {$table}_evidence_foreign"
            .' foreign key (evidence_document_id, legal_entity_id)'
            .' references legal_documents (id, legal_entity_id) on delete set null (evidence_document_id)'
        );
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement("alter table {$table} add constraint {$table}_{$name} check ({$expression})");
    }
};
