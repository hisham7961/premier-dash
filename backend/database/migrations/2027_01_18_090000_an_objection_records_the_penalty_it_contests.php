<?php

declare(strict_types=1);

use App\Domain\Legal\Cases\CaseVocabulary;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The legal case file — V4 §21 R21.18.
 *
 * *"Build a legal case file covering disputes, claims, objections, appeals, proceedings and
 * violations, with case type, authority or forum, counterparty, stage, hearing and deadline dates,
 * and links to the risks and penalties it concerns, so an objection records the penalty it
 * contests."*
 *
 * ## The chain is the point
 *
 * R21.18's acceptance asks that *"the case detail renders the chain violation to penalty to
 * objection to appeal without losing the link at any step"*. Three joins carry that chain, and each
 * one exists because the step it carries is a different kind of fact:
 *
 * - **violation → penalty** is `legal_case_risks` with the link `concerns`. The penalty lives on
 *   the risk, where §35's basis says whether an authority imposed it; a case does not carry its own
 *   copy of the amount, because two copies of one figure eventually disagree.
 * - **penalty → objection** is `legal_case_risks` with the link `contests_penalty`. The owner's own
 *   sentence: *"an objection records the penalty it contests."*
 * - **objection → appeal** is `contests_case_id`, a self-reference. An appeal contests a DECISION,
 *   and the decision is the case that reached it.
 *
 * A case of a contesting type that names nothing it contests is refused outright. Without that, an
 * objection is a record that the business disagreed with no record of what with — which is the one
 * thing a case file exists to hold.
 *
 * ## The counterparty is text, and it is gated
 *
 * `counterparty` is a name, not a foreign key, because the other side of a legal matter is usually
 * not in this database: an authority, a former employee, a supplier's parent company. It is read
 * only by holders of `legal.view_sensitive_parties`, for the same reason the governance register
 * masks its titles.
 *
 * ## Two clocks, as everywhere in this module
 *
 * `filed_on`, `hearing_on`, `decision_on` and `action_deadline` are legal dates — what happened and
 * when the law wants the next step. `recorded_at` is the system clock. §8's separation, kept here
 * because a case recorded late is not a case that happened late.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_cases', function (Blueprint $table): void {
            $table->id();

            // The scope. NOT NULL and cascading, like everything belonging to one legal person.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // Where it bites. Restricted: a case detached from its jurisdiction is a case under
            // nobody's law.
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->restrictOnDelete();

            /*
             * The authority or forum, where it is one this platform holds. Nullable and restricted:
             * a court this database has never heard of is the ordinary case, and `forum_name` below
             * is what carries it.
             */
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();

            $table->string('type', 24);
            $table->string('forum', 24);

            // The forum's own name, for the one this platform does not hold a record of.
            $table->string('forum_name', 255)->nullable();

            // Which side the business is on. Not derivable from the type — a claim may be brought
            // either way — and it decides how every figure on the case reads.
            $table->string('posture', 24);

            // §21's bilingual description, both required: a case file half of whose rows are
            // readable is a file the owner cannot use in their own language.
            $table->string('title', 255);
            $table->string('title_ar', 255);
            $table->text('description');
            $table->text('description_ar');

            /*
             * The other side. Text, because the other side of a legal matter is usually not in this
             * database, and masked behind `legal.view_sensitive_parties` because it names a person
             * or a company that has not agreed to be in it.
             */
            $table->string('counterparty', 255)->nullable();

            // The authority's or court's own number for it, which is how a human finds the file.
            $table->string('reference', 128)->nullable();

            $table->string('stage', 24)->default(CaseVocabulary::DRAFT);

            // ── The dates (R21.18) ──
            $table->date('filed_on')->nullable();
            $table->date('hearing_on')->nullable();
            $table->date('decision_on')->nullable();

            /*
             * When the next step must be taken by — a statutory window to object, to appeal, to
             * file a defence. Its own column rather than reusing the hearing date, because missing
             * it ends the matter and missing a hearing does not.
             */
            $table->date('action_deadline')->nullable();

            /*
             * What the decision said, where one has been made. Text and a document reference, never
             * an adjective: the platform records what was decided and does not score it.
             */
            $table->text('decision_summary')->nullable();
            $table->text('decision_summary_ar')->nullable();
            $table->string('decision_document', 255)->nullable();

            /*
             * ── The chain's third step (R21.18) ──
             *
             * An appeal contests a decision, and the decision is the case that reached it. Self-
             * referencing, restricted: a case cited by an appeal cannot be deleted out from under
             * the citation, which is what "without losing the link at any step" means.
             */
            $table->unsignedBigInteger('contests_case_id')->nullable();

            /*
             * Who is running it inside the business. No adviser column: §22's advisor workspace
             * does not exist yet, and a nullable foreign key to a table nobody can write is a
             * column that reads as "no adviser" for every case in the register.
             */
            $table->foreignId('responsible_user_id')->nullable()->constrained('users')->nullOnDelete();

            // Where a model proposed the case, as on a risk. §33's line applies here too.
            $table->string('provenance', 16)->default('asserted');

            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_entity_id', 'type', 'stage'], 'legal_cases_file_index');
            $table->index(['legal_entity_id', 'action_deadline'], 'legal_cases_deadline_index');
            $table->index('jurisdiction_id');

            // The composite the link table's foreign key needs, so a link's denormalised scope can
            // never disagree with the case's.
            $table->unique(['id', 'legal_entity_id'], 'legal_cases_id_entity_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_cases
            ADD CONSTRAINT legal_cases_contests_case_foreign
            FOREIGN KEY (contests_case_id) REFERENCES legal_cases (id)
            ON DELETE RESTRICT
        SQL);

        $this->check('legal_cases', 'legal_cases_type_known', sprintf(
            'type IN (%s)',
            self::quoted(CaseVocabulary::TYPES),
        ));

        $this->check('legal_cases', 'legal_cases_forum_known', sprintf(
            'forum IN (%s)',
            self::quoted(CaseVocabulary::FORUMS),
        ));

        $this->check('legal_cases', 'legal_cases_posture_known', sprintf(
            'posture IN (%s)',
            self::quoted(CaseVocabulary::POSTURES),
        ));

        $this->check('legal_cases', 'legal_cases_stage_known', sprintf(
            'stage IN (%s)',
            self::quoted(CaseVocabulary::STAGES),
        ));

        $this->check('legal_cases', 'legal_cases_provenance_known', <<<'SQL'
            provenance IN ('observed', 'asserted', 'ai_proposed', 'verified')
        SQL);

        $this->check('legal_cases', 'legal_cases_titles_are_not_blank', <<<'SQL'
            btrim(title) <> '' AND btrim(title_ar) <> ''
        SQL);

        /*
         * A forum that is not this platform's own record names itself. Without this a case before
         * "a court" is a case nobody can find the file of.
         */
        $this->check('legal_cases', 'legal_cases_a_forum_is_named', sprintf(
            'forum = %s OR authority_id IS NOT NULL OR (forum_name IS NOT NULL AND btrim(forum_name) <> %s)',
            "'".CaseVocabulary::BETWEEN_THE_PARTIES."'",
            "''",
        ));

        /*
         * A case cannot contest itself, at any remove this constraint can see. One hop is all a
         * row-level CHECK can check; {@see \App\Domain\Legal\Cases\CaseFile} walks the chain for the
         * rest, because a cycle of three is not visible from inside any one of them.
         */
        $this->check('legal_cases', 'legal_cases_a_case_does_not_contest_itself', <<<'SQL'
            contests_case_id IS NULL OR contests_case_id <> id
        SQL);

        /*
         * A decision names the day it was made. The other way round is the one that matters: a
         * stage of `decided` with no date is a case whose outcome nobody can place in time, and
         * every deadline that runs from a decision would run from nothing.
         */
        $this->check('legal_cases', 'legal_cases_a_decision_is_dated', <<<'SQL'
            stage <> 'decided' OR decision_on IS NOT NULL
        SQL);

        // Dates in order. A hearing before the filing, or a decision before the hearing, is a file
        // somebody has typed out of sequence and every interval computed from it is wrong.
        $this->check('legal_cases', 'legal_cases_dates_are_ordered', <<<'SQL'
            (hearing_on IS NULL OR filed_on IS NULL OR hearing_on >= filed_on)
            AND (decision_on IS NULL OR filed_on IS NULL OR decision_on >= filed_on)
        SQL);

        /*
         * ── What a case concerns (R21.18) ──
         *
         * The link that carries the first two steps of the chain. Its own table rather than a
         * column, because one case commonly concerns several risks — a proceeding about a quarter's
         * filings concerns each late return — and one risk is commonly concerned by several cases.
         */
        Schema::create('legal_case_risks', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('legal_case_id');
            $table->unsignedBigInteger('legal_risk_id');

            // Denormalised for the scope, made safe by the two composite foreign keys below.
            $table->unsignedBigInteger('legal_entity_id');

            /*
             * What kind of link this is. `contests_penalty` is R21.18's own: it says this case is
             * the objection to that risk's penalty, which is the step a flat "related" link would
             * lose.
             */
            $table->string('link', 24);

            $table->text('note')->nullable();

            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // One link of each kind between a case and a risk. A case that concerns a risk twice is
            // a duplicate; one that both concerns it and contests its penalty is two real facts.
            $table->unique(['legal_case_id', 'legal_risk_id', 'link'], 'legal_case_risks_once_per_link');
            $table->index('legal_risk_id');
            $table->index('legal_entity_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_case_risks
            ADD CONSTRAINT legal_case_risks_case_foreign
            FOREIGN KEY (legal_case_id, legal_entity_id)
            REFERENCES legal_cases (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        /*
         * The second composite key, and the one that makes the scope hold: a link may only join a
         * case and a risk belonging to the SAME legal person. Without it a case of one entity could
         * cite a risk of another, and a reader of the first would read the second's penalty through
         * the chain.
         */
        DB::statement(<<<'SQL'
            ALTER TABLE legal_case_risks
            ADD CONSTRAINT legal_case_risks_risk_foreign
            FOREIGN KEY (legal_risk_id, legal_entity_id)
            REFERENCES legal_risks (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('legal_case_risks', 'legal_case_risks_link_known', sprintf(
            'link IN (%s)',
            self::quoted(CaseVocabulary::RISK_LINKS),
        ));
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_case_risks');
        Schema::dropIfExists('legal_cases');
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
