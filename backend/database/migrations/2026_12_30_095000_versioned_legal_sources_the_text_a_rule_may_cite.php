<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Where the law came from, and exactly which words were in force when.
 *
 * §1 forbids fabricating a legal obligation, a regulation or a deadline. The only way to keep that
 * promise mechanically rather than by good intentions is to make every rule name the version of the
 * text it was derived from, and to make that version impossible to edit afterwards. These two tables
 * are that: a registry of sources, and an append-only chain of their versions.
 *
 * §8 lists what a version must carry, and the list is the schema below almost field for field:
 * "source authority, URL, document identifier, article/section, permitted original text or immutable
 * evidence snapshot/reference, original language, translation/interpretation separately, publication
 * date, effective-from/to, jurisdiction, applicability/exceptions, verification and confidence,
 * retrieval time, checksum, reviewer, and historical versions. Keep legal-effective time separate
 * from system-recorded time."
 *
 * Four decisions in that sentence are worth stating plainly, because each is a thing the schema
 * makes impossible rather than merely discourages.
 *
 * ## "Permitted original text OR an immutable evidence reference"
 *
 * Not both-or-either as a convenience. Some authorities licence their text for reproduction and some
 * do not, and §8 also says "terms/licensing respect". So `text_is_permitted` is a declared fact
 * about the source, and a CHECK requires that a version either carries the text or says where the
 * evidence snapshot is. A row with neither cites nothing, and a rule derived from it would be an
 * assertion with no provenance — which is the fabrication §1 forbids, arrived at by omission.
 *
 * ## Translation and interpretation are separate columns, never the text
 *
 * §8: "original language, translation/interpretation separately". A translation is a rendering and
 * an interpretation is an opinion; neither is the law. Writing either into `original_text` would
 * make a downstream rule cite an opinion as though it were a statute, and nothing later could tell
 * them apart. `original_language` is NOT NULL for the same reason: text in an unnamed language
 * cannot be checked by anybody.
 *
 * ## Two clocks, kept apart
 *
 * `published_on`, `effective_from` and `effective_to` are the legal clock — when the law itself says
 * it speaks. `retrieved_at` and `recorded_at` are the system clock — when this platform fetched and
 * wrote it. §8 requires the separation, and §9 depends on it: an obligation already filed under an
 * earlier version must stay filed under that version, which is only answerable if "what did the law
 * say on that date" and "what did we know on that date" are two different questions.
 *
 * ## Accepted means frozen, and the database is what enforces it
 *
 * §8: "preserve original evidence and version history". §30: prevent "silent retroactive rewriting
 * of prior filings or decisions". A model-level guard would be a convention; a trigger is a rule.
 * `premier_legal_source_version_is_immutable()` below refuses any change to the content of an
 * accepted version, while still allowing the lifecycle columns to move — a frozen text may still be
 * superseded, and the chain that records which version replaced it has to be writable.
 *
 * Neither table is company-scoped, and that is deliberate for the same reason `jurisdictions` is
 * not: a published law is public knowledge about a country, not a fact about anybody's business.
 * §29 permits sharing legal knowledge "without company facts", and scoping it would force every
 * citation through a reader's company scope for no gain. Nothing private belongs in either table,
 * and `LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private` holds them to it.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
        |-----------------------------------------------------------------------------------------
        | legal_sources — the registry §8 asks for
        |-----------------------------------------------------------------------------------------
        |
        | One row per place law comes from: a tax authority's website, an official gazette, a
        | government API, a PDF somebody uploaded, a reviewed expert rule. §8 names those eight
        | kinds and `legal_sources_kind_known` holds the list, because a ninth kind arriving as a
        | free string would quietly escape whatever the fetch mechanism is allowed to do.
        |
        | `fetch_allowed` defaults to FALSE and is the allowlist §8 requires: "a separately
        | authorized, allowlisted read-only fetch mechanism". Registering a source is not
        | authorising a fetch from it. Nothing in M1 fetches anything; the column exists now so that
        | the mechanism built in M2 has one place to ask, rather than inferring permission from the
        | presence of a URL.
        */
        Schema::create('legal_sources', function (Blueprint $table): void {
            $table->id();

            // Where this source speaks for. `country_code` is NOT NULL for the reason
            // `legal_entities.country_code` is: a source with no country answers no question.
            // `jurisdiction_id` is nullable because a source can be registered before anybody has
            // built out that country's emirates or free zones.
            $table->string('country_code', 2);
            $table->foreignId('jurisdiction_id')->nullable()->constrained('jurisdictions')->nullOnDelete();

            // Nullable: an official gazette is a publication, not an authority, and a reviewed
            // expert rule has no authority behind it at all — which is exactly why its trust tier
            // is lower.
            $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->nullOnDelete();

            $table->string('kind', 32);
            $table->string('name', 255);
            $table->string('name_ar', 255)->nullable();

            // Nullable, and `fetch_host` with it: a PDF somebody uploaded and an expert rule have
            // no URL. `fetch_host` is stored rather than parsed on demand so the allowlist is a
            // column somebody can read, not a regex somebody has to trust.
            $table->string('url', 2048)->nullable();
            $table->string('fetch_host', 255)->nullable();
            $table->boolean('fetch_allowed')->default(false);

            // The law's own identifier — "Federal Decree-Law No. 47 of 2022", "Law 2 of 2008".
            $table->string('document_identifier', 255)->nullable();

            $table->string('original_language', 2);

            // §7's hybrid intelligence: what weight a citation from here carries. An official
            // authority's own publication is not the same kind of thing as a consultant's note, and
            // flattening them would let the second close an obligation as though it were the first.
            $table->string('trust_tier', 24);

            // §8's "terms/licensing respect", written down where the person who registered the
            // source read it, rather than assumed by whoever fetches next.
            $table->boolean('text_is_permitted')->default(false);
            $table->text('terms_note')->nullable();

            // §8's "Monitor source outages/staleness". Nothing monitors yet; these are what M2's
            // monitor writes to, and what a reader is shown so that silence is visible rather than
            // mistaken for "no change".
            $table->string('monitoring_state', 24)->default('not_monitored');
            $table->unsignedSmallInteger('staleness_days')->nullable();
            $table->timestampTz('last_checked_at')->nullable();
            $table->timestampTz('last_succeeded_at')->nullable();
            $table->unsignedSmallInteger('consecutive_failures')->default(0);
            $table->text('last_failure_reason')->nullable();

            // A source enters the registry proposed and is accepted by a person. §8: "obtain
            // approval, activate only when valid".
            $table->string('review_state', 24)->default('proposed');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index('country_code');
            $table->index('jurisdiction_id');
            $table->index('authority_id');
            $table->index(['monitoring_state', 'last_succeeded_at']);
            $table->index(['review_state', 'kind']);
            $table->index('fetch_host');
        });

        $this->check('legal_sources', 'legal_sources_kind_known', <<<'SQL'
            kind IN (
                'official_website', 'tax_authority', 'ministry', 'official_gazette',
                'government_api', 'legal_pdf', 'user_supplied', 'expert_rule'
            )
        SQL);

        $this->check('legal_sources', 'legal_sources_trust_tier_known', <<<'SQL'
            trust_tier IN ('official', 'semi_official', 'secondary', 'user_supplied', 'expert')
        SQL);

        $this->check('legal_sources', 'legal_sources_monitoring_state_known', <<<'SQL'
            monitoring_state IN ('not_monitored', 'healthy', 'stale', 'unreachable', 'withdrawn')
        SQL);

        $this->check('legal_sources', 'legal_sources_review_state_known', <<<'SQL'
            review_state IN ('proposed', 'accepted', 'rejected', 'retired')
        SQL);

        // A fetch is allowed from a host, never from nothing. Without this, `fetch_allowed` could be
        // true on a row with no URL, and the mechanism in M2 would have a permission with no subject
        // — which is the shape of an SSRF waiting for somebody to fill in the blank.
        $this->check('legal_sources', 'legal_sources_fetch_names_a_host', <<<'SQL'
            fetch_allowed = false OR (url IS NOT NULL AND fetch_host IS NOT NULL)
        SQL);

        // Accepting or rejecting a source is attributed and timed, or it has not happened. The same
        // decision as `legal_entity_companies_verified_is_attributed`, and the same consequence: a
        // hard delete of that user is refused rather than silently stripping the name. `User` is
        // soft-deleted everywhere in this codebase, so it does not arise today.
        $this->check('legal_sources', 'legal_sources_review_is_attributed', <<<'SQL'
            review_state = 'proposed' OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)
        SQL);

        $this->check('legal_sources', 'legal_sources_country_is_a_code', <<<'SQL'
            country_code ~ '^[A-Z]{2}$'
        SQL);

        $this->check('legal_sources', 'legal_sources_language_is_a_code', <<<'SQL'
            original_language ~ '^[a-z]{2}$'
        SQL);

        /*
        |-----------------------------------------------------------------------------------------
        | legal_source_versions — the words themselves, frozen once accepted
        |-----------------------------------------------------------------------------------------
        */
        Schema::create('legal_source_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_source_id')->constrained('legal_sources')->cascadeOnDelete();

            // What a person calls this version. Free text on purpose: "2022 reissue", "as amended
            // by Decree-Law 28 of 2023", "Article 11 only". A controlled vocabulary here would make
            // the honest label unavailable in exactly the cases that matter.
            $table->string('version_label', 255);

            // §8's "document identifier, article/section". Repeated here rather than only on the
            // source, because one source publishes many documents and one document has many
            // articles, and a rule cites an article, not a website.
            $table->string('document_identifier', 255)->nullable();
            $table->string('article_section', 255)->nullable();

            // The text, where the licence permits it, or the reference to where the snapshot lives.
            // `legal_source_versions_cites_something` below requires one of the two.
            $table->text('original_text')->nullable();
            $table->string('evidence_reference', 1024)->nullable();

            // §8's "checksum", twice over, because the two answer different questions.
            // `content_digest` is of exactly what is stored — the auditor's question, "is this still
            // the text we accepted". `normalised_digest` is of the text with whitespace, case and
            // punctuation flattened — §8's "detect meaningful changes by normalized hashes", so that
            // a reformatted page is not reported as an amendment.
            $table->char('content_digest', 64);
            $table->char('normalised_digest', 64);

            $table->string('original_language', 2);

            // Separate from the text, and never a substitute for it.
            $table->text('translation')->nullable();
            $table->string('translation_language', 2)->nullable();
            $table->text('interpretation')->nullable();

            // The legal clock.
            $table->date('published_on')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            // The system clock.
            $table->timestampTz('retrieved_at')->nullable();
            $table->timestampTz('recorded_at')->useCurrent();

            // §8's "applicability/exceptions". Prose, deliberately: a structured applicability rule
            // is §6's Country Builder, which derives from this and is not this. Putting a machine
            // rule here would mean the text and the rule could disagree with nothing to arbitrate.
            $table->text('applicability_note')->nullable();
            $table->text('exceptions_note')->nullable();

            // §8's "verification and confidence". Confidence exists only for a machine reading and
            // `legal_source_versions_confidence_is_a_reading` holds it to that: a human-verified
            // version with a 0.82 beside it would invite a reader to discount what a person checked.
            $table->string('verification_state', 24)->default('unverified');
            $table->decimal('confidence', 4, 3)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();

            // §8's "historical versions", as a chain rather than a flag. `supersedes_id` points
            // back, `superseded_by_id` points forward, and both are nullable because the first
            // version supersedes nothing and the current one is superseded by nothing.
            $table->foreignId('supersedes_id')->nullable()->constrained('legal_source_versions')->nullOnDelete();
            $table->foreignId('superseded_by_id')->nullable()->constrained('legal_source_versions')->nullOnDelete();
            $table->string('change_kind', 24)->default('initial');

            $table->string('status', 24)->default('draft');

            // The approval that accepted this version. §4's primitive, not a second decision path.
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('source_note')->nullable();
            $table->timestamps();

            $table->index(['legal_source_id', 'status']);
            $table->index(['legal_source_id', 'effective_from']);
            $table->index('normalised_digest');
            $table->index('content_digest');
            $table->index(['status', 'effective_from']);
            $table->index('supersedes_id');
            $table->index('superseded_by_id');
        });

        $this->check('legal_source_versions', 'legal_source_versions_status_known', <<<'SQL'
            status IN ('draft', 'pending_review', 'accepted', 'rejected', 'superseded', 'withdrawn')
        SQL);

        $this->check('legal_source_versions', 'legal_source_versions_change_kind_known', <<<'SQL'
            change_kind IN ('initial', 'amendment', 'repeal', 'correction', 'future_effective', 'reissue')
        SQL);

        $this->check('legal_source_versions', 'legal_source_versions_verification_known', <<<'SQL'
            verification_state IN ('unverified', 'machine_checked', 'human_verified', 'disputed')
        SQL);

        // The heart of it: a version cites the text or it cites where the text is. Neither means it
        // cites nothing, and a rule built on it would be an assertion dressed as a citation.
        $this->check('legal_source_versions', 'legal_source_versions_cites_something', <<<'SQL'
            original_text IS NOT NULL OR evidence_reference IS NOT NULL
        SQL);

        // A translation names its language, and a language with no translation beside it is a label
        // for nothing.
        $this->check('legal_source_versions', 'legal_source_versions_translation_names_its_language', <<<'SQL'
            (translation IS NULL) = (translation_language IS NULL)
        SQL);

        // Confidence is a machine's hedge. A person either checked it or did not.
        $this->check('legal_source_versions', 'legal_source_versions_confidence_is_a_reading', <<<'SQL'
            confidence IS NULL OR (
                verification_state = 'machine_checked' AND confidence >= 0 AND confidence <= 1
            )
        SQL);

        $this->check('legal_source_versions', 'legal_source_versions_period_ordered', <<<'SQL'
            effective_to IS NULL OR effective_from IS NULL OR effective_to >= effective_from
        SQL);

        // A law is published before, or on, the day it starts to speak. The reverse happens — a
        // decree effective from a date before its publication — so this permits it only as an
        // explicit correction, where somebody has said so.
        $this->check('legal_source_versions', 'legal_source_versions_retroactive_is_declared', <<<'SQL'
            published_on IS NULL OR effective_from IS NULL
            OR effective_from >= published_on
            OR change_kind = 'correction'
        SQL);

        $this->check('legal_source_versions', 'legal_source_versions_digests_are_lowercase_hex', <<<'SQL'
            content_digest ~ '^[0-9a-f]{64}$' AND normalised_digest ~ '^[0-9a-f]{64}$'
        SQL);

        $this->check('legal_source_versions', 'legal_source_versions_language_is_a_code', <<<'SQL'
            original_language ~ '^[a-z]{2}$'
            AND (translation_language IS NULL OR translation_language ~ '^[a-z]{2}$')
        SQL);

        $this->check('legal_source_versions', 'legal_source_versions_not_own_predecessor', <<<'SQL'
            (supersedes_id IS NULL OR supersedes_id <> id)
            AND (superseded_by_id IS NULL OR superseded_by_id <> id)
        SQL);

        // An accepted version was accepted by somebody, at a moment. The same attribution argument
        // as everywhere else in V4, and the same deliberate consequence on a hard delete.
        $this->check('legal_source_versions', 'legal_source_versions_acceptance_is_attributed', <<<'SQL'
            status <> 'accepted' OR (reviewed_by IS NOT NULL AND reviewed_at IS NOT NULL)
        SQL);

        // One accepted version per source per effective-from date. Two texts claiming to be the law
        // on the same day, from the same source, is not a version history — it is a question nobody
        // downstream can answer, and §9 would have to pick one at random to date an obligation.
        DB::statement(
            'CREATE UNIQUE INDEX legal_source_versions_one_accepted_per_date '
            ."ON legal_source_versions (legal_source_id, effective_from) WHERE status = 'accepted'"
        );

        /*
        |-----------------------------------------------------------------------------------------
        | The immutability trigger
        |-----------------------------------------------------------------------------------------
        |
        | §30 asks that prior filings and decisions never be silently rewritten, and a rule that
        | cites an accepted version has to be able to trust that the words have not moved under it.
        | A model guard would cover Eloquent; this covers the console, a tinker session, a future
        | job and whatever somebody writes in three years.
        |
        | What stays writable on an accepted row: `status`, `superseded_by_id`, `updated_at`. A
        | frozen text may still be superseded or withdrawn, and the chain that records which version
        | replaced it is written after the fact by definition. Everything else — the text, both
        | digests, the dates, the translation, the interpretation, the reviewer — raises.
        |
        | `WHEN (OLD.status = 'accepted')` on the trigger rather than inside the function, so an
        | ordinary edit to a draft pays nothing for this at all.
        */
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_legal_source_version_is_immutable()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $fn$
            BEGIN
                IF  NEW.legal_source_id     IS DISTINCT FROM OLD.legal_source_id
                 OR NEW.version_label       IS DISTINCT FROM OLD.version_label
                 OR NEW.document_identifier IS DISTINCT FROM OLD.document_identifier
                 OR NEW.article_section     IS DISTINCT FROM OLD.article_section
                 OR NEW.original_text       IS DISTINCT FROM OLD.original_text
                 OR NEW.evidence_reference  IS DISTINCT FROM OLD.evidence_reference
                 OR NEW.content_digest      IS DISTINCT FROM OLD.content_digest
                 OR NEW.normalised_digest   IS DISTINCT FROM OLD.normalised_digest
                 OR NEW.original_language   IS DISTINCT FROM OLD.original_language
                 OR NEW.translation         IS DISTINCT FROM OLD.translation
                 OR NEW.translation_language IS DISTINCT FROM OLD.translation_language
                 OR NEW.interpretation      IS DISTINCT FROM OLD.interpretation
                 OR NEW.published_on        IS DISTINCT FROM OLD.published_on
                 OR NEW.effective_from      IS DISTINCT FROM OLD.effective_from
                 OR NEW.effective_to        IS DISTINCT FROM OLD.effective_to
                 OR NEW.retrieved_at        IS DISTINCT FROM OLD.retrieved_at
                 OR NEW.applicability_note  IS DISTINCT FROM OLD.applicability_note
                 OR NEW.exceptions_note     IS DISTINCT FROM OLD.exceptions_note
                 OR NEW.verification_state  IS DISTINCT FROM OLD.verification_state
                 OR NEW.confidence          IS DISTINCT FROM OLD.confidence
                 OR NEW.reviewed_by         IS DISTINCT FROM OLD.reviewed_by
                 OR NEW.reviewed_at         IS DISTINCT FROM OLD.reviewed_at
                 OR NEW.supersedes_id       IS DISTINCT FROM OLD.supersedes_id
                 OR NEW.change_kind         IS DISTINCT FROM OLD.change_kind
                 OR NEW.approval_id         IS DISTINCT FROM OLD.approval_id
                 OR NEW.recorded_by         IS DISTINCT FROM OLD.recorded_by
                 OR NEW.recorded_at         IS DISTINCT FROM OLD.recorded_at
                THEN
                    RAISE EXCEPTION
                        'legal_source_versions row % is accepted and its content cannot be changed; '
                        'record a new version that supersedes it', OLD.id
                        USING ERRCODE = 'integrity_constraint_violation';
                END IF;

                RETURN NEW;
            END;
            $fn$
        SQL);

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER legal_source_versions_accepted_is_frozen
            BEFORE UPDATE ON legal_source_versions
            FOR EACH ROW
            WHEN (OLD.status = 'accepted')
            EXECUTE FUNCTION premier_legal_source_version_is_immutable()
        SQL);

        // Deleting an accepted version is the same rewriting by another route. §8 asks that the
        // version history be preserved; a withdrawal is a status, not a DELETE.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION premier_legal_source_version_is_undeletable()
            RETURNS trigger
            LANGUAGE plpgsql
            AS $fn$
            BEGIN
                RAISE EXCEPTION
                    'legal_source_versions row % is accepted and cannot be deleted; '
                    'withdraw it instead, which keeps the history', OLD.id
                    USING ERRCODE = 'integrity_constraint_violation';
            END;
            $fn$
        SQL);

        // Without `WHEN`, removing the source would be blocked by its own accepted versions. The
        // cascade from `legal_sources` is deliberate — a source registered by mistake can be taken
        // out whole — and the thing being prevented here is editing history in place, not retiring
        // a source. `pg_trigger_depth() = 0` is true only for a DELETE issued directly against this
        // table, and false for one arriving through the parent's cascade.
        DB::unprepared(<<<'SQL'
            CREATE TRIGGER legal_source_versions_accepted_is_undeletable
            BEFORE DELETE ON legal_source_versions
            FOR EACH ROW
            WHEN (OLD.status = 'accepted' AND pg_trigger_depth() = 0)
            EXECUTE FUNCTION premier_legal_source_version_is_undeletable()
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS legal_source_versions_accepted_is_undeletable ON legal_source_versions');
        DB::unprepared('DROP TRIGGER IF EXISTS legal_source_versions_accepted_is_frozen ON legal_source_versions');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_legal_source_version_is_undeletable()');
        DB::unprepared('DROP FUNCTION IF EXISTS premier_legal_source_version_is_immutable()');

        Schema::dropIfExists('legal_source_versions');
        Schema::dropIfExists('legal_sources');
    }

    /**
     * A named CHECK, written out rather than built by a helper, so the constraint's name is
     * greppable and the SQL in the file is the SQL in the database.
     */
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
