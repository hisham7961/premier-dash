<?php

declare(strict_types=1);

use App\Domain\Legal\Modules\Sanctions\SanctionsVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sanctions screening: the list, the run, and every potential match — V4 §24 (R24.10, R24.11).
 *
 * ## The sentence this schema exists to obey
 *
 * R24.10: *"screening against a list whose update date is unknown must be refused or reported
 * stale, never reported clear."*
 *
 * A screening that found nothing and a screening that never happened produce the same screen if
 * the only thing stored is a match count. So a run does not store "clear". It stores which list
 * version it searched, and `sanctions_list_versions.published_at` is nullable precisely so that a
 * list of unknown age is representable — and a run against one can be recorded as the stale thing
 * it is rather than quietly counted as a pass. The CHECKs below make a `completed` run name its
 * list version; the publication date itself is a different table's column, so
 * `SanctionsScreeningTest` holds the second half from outside.
 *
 * ## The platform reaches no conclusion of its own, and the way that is guaranteed is an absence
 *
 * R24.11: *"the system must publish no definitive identity conclusion of its own."* There is no
 * `system_conclusion` column, no `is_match` boolean and no auto-cleared state. A potential match
 * is `pending` until a named person decides it, and the CHECK that a decided match carries a
 * decider, a date and a reason is what stops `confirmed` from being something a background job
 * could write.
 *
 * ## No protected characteristic may be a match criterion, enforced in Postgres
 *
 * R24.11 again: *"must not screen or score on any protected characteristic."* That could have been
 * a code review note. It is a CHECK instead, because the criteria arrive as JSON from whoever
 * configures a run, and a key added to that JSON two releases from now would pass every review
 * that was not specifically looking for it. `jsonb ?| array[...]` refuses the key at the insert.
 *
 * ## The list is public knowledge; the run and its matches are not
 *
 * `sanctions_list_versions` names no entity, no company and no person — it records which published
 * list this installation holds and when it was retrieved, exactly as `legal_source_versions`
 * records a gazette's text. It is therefore unscoped, and named in `LegalBoundaryTest`'s roster of
 * public tables so that exemption is covered rather than assumed. The run and the match name a
 * legal person and are scoped NOT NULL like every other private legal record.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * ── The list, and how old it is ──
         *
         * Empty in every installation today: {@see \App\Domain\Legal\Modules\Adapters\ExternalSourceRegistry}
         * binds the unconfigured driver to every source, and §24 forbids producing a screening
         * result without the real list it claims to have searched. The table exists so the
         * provenance the requirement asks for has somewhere to live and the stale path is
         * testable with synthetic fixtures rather than with a feed nobody has.
         */
        Schema::create('sanctions_list_versions', function (Blueprint $table): void {
            $table->id();

            // Which adapter produced it, as the module registry names the source.
            $table->string('source_key', 48);

            // The list's own identity and the body that publishes it. Bilingual, because a
            // publisher's name appears beside the run on an Arabic screen.
            $table->string('list_key', 64);
            $table->string('publisher', 160);
            $table->string('publisher_ar', 160);

            /*
             * When the publisher says this version was published. NULLABLE, and that is the
             * load-bearing part of this table: a list whose age nobody knows is a real state, and
             * a column that refused to represent it would force a fetch to invent a date.
             */
            $table->date('published_at')->nullable();

            // When this installation read it. Always known — it is this platform's own clock.
            $table->timestampTz('retrieved_at');

            // How many entries came back, and a digest of the content so a later reader can tell
            // whether the list in front of them is the one a run searched.
            $table->unsignedInteger('entry_count')->nullable();
            $table->string('content_digest', 64)->nullable();

            $table->text('notes')->nullable();
            $table->timestamps();

            $table->unique(['source_key', 'list_key', 'content_digest'], 'sanctions_list_versions_identity');
            $table->index(['list_key', 'published_at']);
        });

        $this->check('sanctions_list_versions', 'sanctions_list_versions_keys_are_not_blank', <<<'SQL'
            btrim(source_key) <> '' AND btrim(list_key) <> '' AND btrim(publisher) <> ''
        SQL);

        /*
         * ── One screening run ──
         */
        Schema::create('sanctions_screening_runs', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            /*
             * The list version searched. Restricted rather than cascading: a run that cited a list
             * must keep citing it, and deleting the list out from under an adjudicated match would
             * leave a confirmed hit with no provenance at all.
             */
            $table->foreignId('sanctions_list_version_id')->nullable()
                ->constrained('sanctions_list_versions')->restrictOnDelete();

            // Who or what was screened. `subject_fact_id` points at the dated fact where the
            // subject is one of the entity's own parties; `subject_label` is the name as searched.
            $table->string('subject_kind', 32);
            $table->foreignId('subject_fact_id')->nullable()
                ->constrained('legal_entity_facts')->nullOnDelete();

            /*
             * The name the run searched for. Sensitive: it is a natural person's name, and §32's
             * privacy-by-default rule keeps it out of ordinary API responses — the presenter masks
             * it without `legal.view_sensitive_parties`, exactly as a shareholding is masked.
             */
            $table->string('subject_label', 255);

            /*
             * The criteria applied. The CHECK below refuses every protected characteristic as a
             * key, which is R24.11's prohibition made structural rather than advisory.
             */
            $table->jsonb('criteria')->default(DB::raw("'{}'::jsonb"));

            // What the run amounted to. There is no `clear`: see this migration's docblock.
            $table->string('outcome', 16);

            // Why there is no result, where there is none. Required for anything but `completed`.
            $table->text('blocked_reason')->nullable();
            $table->text('blocked_reason_ar')->nullable();

            /*
             * How many potential matches came back. NULL for a run that never searched — not zero,
             * which is the exact figure a reader would read as a clean result.
             */
            $table->unsignedInteger('potential_matches')->nullable();

            $table->timestampTz('ran_at');
            $table->foreignId('ran_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'ran_at']);
            $table->index(['legal_entity_id', 'outcome']);

            // The composite the match table's foreign key needs, so a match's denormalised scope
            // can never disagree with its run's.
            $table->unique(['id', 'legal_entity_id'], 'sanctions_screening_runs_id_entity_unique');
        });

        $this->check('sanctions_screening_runs', 'sanctions_screening_runs_outcome_known', sprintf(
            'outcome IN (%s)',
            self::quoted(SanctionsVocabulary::RUN_OUTCOMES),
        ));

        $this->check('sanctions_screening_runs', 'sanctions_screening_runs_subject_kind_known', sprintf(
            'subject_kind IN (%s)',
            self::quoted(SanctionsVocabulary::SUBJECT_KINDS),
        ));

        // A completed run searched a list. Without this the `completed` outcome would be a word
        // anybody could write on a run that reached nothing.
        $this->check('sanctions_screening_runs', 'sanctions_screening_runs_a_completed_run_names_its_list', <<<'SQL'
            outcome <> 'completed' OR sanctions_list_version_id IS NOT NULL
        SQL);

        // And a run that did not complete says why, in both languages.
        $this->check('sanctions_screening_runs', 'sanctions_screening_runs_a_refusal_says_why', <<<'SQL'
            outcome = 'completed'
            OR (blocked_reason IS NOT NULL AND btrim(blocked_reason) <> ''
                AND blocked_reason_ar IS NOT NULL AND btrim(blocked_reason_ar) <> '')
        SQL);

        /*
         * §35, at the schema: a count on a run that never searched is the shape of a clean bill
         * issued by nobody. NULL is the only honest value there, and zero is refused outright.
         */
        $this->check('sanctions_screening_runs', 'sanctions_screening_runs_only_a_completed_run_counts', <<<'SQL'
            (outcome = 'completed') = (potential_matches IS NOT NULL)
        SQL);

        $this->check('sanctions_screening_runs', 'sanctions_screening_runs_subject_is_named', <<<'SQL'
            btrim(subject_label) <> ''
        SQL);

        /*
         * R24.11: no screening or scoring on a protected characteristic. `jsonb_exists_any` asks
         * whether the object has ANY of these keys at the top level; the constraint refuses the
         * insert if it does. Nested keys are not reached, which is a real limit — the criteria this
         * module builds are flat, and `SanctionsScreeningTest` asserts the flat case.
         *
         * The function form rather than the `?|` operator deliberately: PDO reads a bare `?` in
         * any statement as a parameter placeholder, so the operator spelling fails at prepare time
         * with a syntax error that names neither the operator nor the cause.
         */
        $this->check('sanctions_screening_runs', 'sanctions_screening_runs_no_protected_characteristic', sprintf(
            'NOT jsonb_exists_any(criteria, array[%s])',
            self::quoted(SanctionsVocabulary::PROTECTED_CHARACTERISTICS),
        ));

        /*
         * ── Every potential match, and the person who adjudicated it ──
         */
        Schema::create('sanctions_potential_matches', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('sanctions_screening_run_id');

            // Denormalised for the scope, made safe by the composite foreign key below — the same
            // pattern as the risk register's evidence rows.
            $table->unsignedBigInteger('legal_entity_id');

            /*
             * The list's own identifier for the entry that matched, and the entry's name as the
             * list publishes it. A reference rather than a copy of the record: this platform does
             * not hold the list, and a row that pretended to would be unverifiable.
             */
            $table->string('list_entry_reference', 160);
            $table->string('list_entry_label', 255);

            /*
             * Which criteria matched, and how closely. A similarity rather than a probability, and
             * nothing multiplies it by anything: R24.11 forbids this platform reaching an identity
             * conclusion, and a score that fed an automatic threshold would be one.
             */
            $table->jsonb('matched_on')->default(DB::raw("'[]'::jsonb"));
            $table->decimal('similarity', 5, 4)->nullable();

            // The adjudication. `pending` until a named person decides.
            $table->string('adjudication', 16)->default(SanctionsVocabulary::PENDING);
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->text('decision_reason')->nullable();

            $table->timestamps();

            $table->index(['sanctions_screening_run_id', 'adjudication']);
            $table->index('legal_entity_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE sanctions_potential_matches
            ADD CONSTRAINT sanctions_potential_matches_run_foreign
            FOREIGN KEY (sanctions_screening_run_id, legal_entity_id)
            REFERENCES sanctions_screening_runs (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('sanctions_potential_matches', 'sanctions_potential_matches_adjudication_known', sprintf(
            'adjudication IN (%s)',
            self::quoted(SanctionsVocabulary::ADJUDICATIONS),
        ));

        /*
         * R24.11's core: *"Every potential sanctions match must be adjudicated by a named human to
         * a recorded outcome with a reason."* All three, or the row stays pending. A decision with
         * no reason is the one that cannot be reviewed a year later, which is when it matters.
         */
        $this->check('sanctions_potential_matches', 'sanctions_potential_matches_a_decision_is_attributed', <<<'SQL'
            adjudication = 'pending'
            OR (decided_by IS NOT NULL AND decided_at IS NOT NULL
                AND decision_reason IS NOT NULL AND btrim(decision_reason) <> '')
        SQL);

        // And the reverse: a decider on a pending row is a half-written decision.
        $this->check('sanctions_potential_matches', 'sanctions_potential_matches_pending_means_undecided', <<<'SQL'
            adjudication <> 'pending' OR (decided_by IS NULL AND decided_at IS NULL)
        SQL);

        $this->check('sanctions_potential_matches', 'sanctions_potential_matches_entry_is_identified', <<<'SQL'
            btrim(list_entry_reference) <> '' AND btrim(list_entry_label) <> ''
        SQL);

        $this->check('sanctions_potential_matches', 'sanctions_potential_matches_similarity_is_a_fraction', <<<'SQL'
            similarity IS NULL OR (similarity >= 0 AND similarity <= 1)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('sanctions_potential_matches');
        Schema::dropIfExists('sanctions_screening_runs');
        Schema::dropIfExists('sanctions_list_versions');
    }

    /** @param  list<string>  $values */
    private static function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $value): string => "'".$value."'", $values));
    }

    private function check(string $table, string $name, string $expression): void
    {
        DB::statement(sprintf(
            'ALTER TABLE %s ADD CONSTRAINT %s CHECK (%s)',
            $table,
            $name,
            trim(preg_replace('/\s+/', ' ', $expression) ?? $expression),
        ));
    }
};
