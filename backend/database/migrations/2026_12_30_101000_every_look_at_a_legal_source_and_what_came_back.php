<?php

declare(strict_types=1);

use App\Domain\Legal\Fetch\FetchOutcome;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per look at a legal source: what came back, or the reason nothing did.
 *
 * §8 asks for "change monitoring" and for source "outages/staleness" to be monitored. `legal_sources`
 * already carries the *current* reading — `monitoring_state`, `last_checked_at`, `last_succeeded_at`,
 * `consecutive_failures`, `last_failure_reason` — and a current reading is five mutable columns that
 * answer "how is it now" and nothing else. This table is the history those columns are a summary of.
 *
 * Why a table rather than two more columns on the source:
 *
 * ## A change is detected by comparing two digests, and the comparison has to be reviewable
 *
 * §8 asks that meaningful change be detected "by normalized hashes". The hash of what was fetched
 * this morning is only meaningful next to the hash it was compared against, and which version that
 * was. Overwriting a `last_seen_digest` column would leave a reviewer with "it differs" and no way
 * to see from what — and the next check would erase the evidence that it ever differed.
 *
 * ## "Never checked", "unchanged" and "changed" are three answers, not two
 *
 * `changed` is a NULLABLE boolean and that is the whole point. NULL means this check could not answer
 * the question: nothing was fetched, or there is no accepted version to compare against yet. §1
 * forbids converting an unknown into a "no", and a NOT NULL boolean would force exactly that — a
 * source that has never been reachable would read `changed = false`, which is a claim that the law is
 * as it was, made by a check that never saw the law.
 *
 * ## A fetch is evidence, and evidence is kept
 *
 * §8: "preserve original evidence and version history". A check records the digest of what was served
 * and its size, not the bytes: storing every fetched copy of every monitored gazette would be a
 * mirror of the web, and the digest is what a later citation is actually checked against. Where a
 * difference is worth acting on, a person records a version through `SourceRegistry::recordVersion()`
 * and the text is kept there, as a draft, by somebody who chose to keep it.
 *
 * ## Nothing here accepts anything
 *
 * A row in this table is an observation. It is not an amendment, not a version, and not a finding
 * that the law changed — deciding a difference is an amendment is a reading, and §7 and §29 put
 * readings in front of a person. `changed = true` raises a candidate for review and does no more.
 *
 * Not company-scoped, for the reason `legal_sources` is not: what a public gazette served, and when,
 * is public knowledge about a country. There is deliberately no actor column — a scheduled check has
 * no actor, and a nullable `user_id` here would be a private subject in a public table, which
 * `LegalBoundaryTest::the_public_knowledge_tables_hold_nothing_private` refuses.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_source_checks', function (Blueprint $table): void {
            $table->id();

            // Cascade: a check is about a source and says nothing without it. The source registry
            // already allows a source registered by mistake to be removed whole, and its checks are
            // part of that row rather than a record of anybody's decision.
            $table->foreignId('legal_source_id')->constrained('legal_sources')->cascadeOnDelete();

            // The system clock. There is no legal clock here on purpose: a check is an event in this
            // platform, not a date the law speaks from. §8 requires the two be kept apart and this
            // table is wholly on one side of that line.
            $table->timestampTz('checked_at');

            // `fetched`, or one of FetchOutcome::REASONS. Constrained below, so a reason invented in
            // a later session is refused at the write rather than becoming a category nobody counts.
            $table->string('outcome', 32);

            // The part of a refusal that varies per occurrence — a timeout's message, a TLS error.
            // Redacted before it arrives: an exception message can carry the URL.
            $table->text('detail')->nullable();

            $table->unsignedSmallInteger('http_status')->nullable();
            $table->unsignedInteger('bytes')->nullable();
            $table->unsignedSmallInteger('redirect_hops')->default(0);

            // Where the fetch actually ended up. A redirect chain that stayed inside the allowlist is
            // still a chain, and a reviewer reading "the text changed" should be able to see whether
            // the site also moved the page.
            $table->string('final_url', 2048)->nullable();

            // The two hashes SourceDigest produces, and they answer different questions: `content`
            // is exactly what was served and changes if a space changes; `normalised` is what the
            // text says with typography flattened, and is the one compared.
            $table->char('content_digest', 64)->nullable();
            $table->char('normalised_digest', 64)->nullable();

            // Which version this was compared against. Nullable because the first check of a source
            // that has no accepted version compares against nothing — and `nullOnDelete` rather than
            // cascade because a check that outlives the version it was compared to is still a true
            // record that a fetch happened; it just can no longer name the comparison.
            $table->foreignId('compared_to_version_id')
                ->nullable()
                ->constrained('legal_source_versions')
                ->nullOnDelete();

            // THREE-VALUED. See the class docblock: NULL is "this check could not answer", never
            // "no change".
            $table->boolean('changed')->nullable();

            // Whether a person has looked at a detected difference. Only ever set where `changed` is
            // true; a reviewer's acknowledgement of an unchanged source would be noise.
            $table->timestampTz('reviewed_at')->nullable();

            $table->timestamps();

            // The history view: one source's checks newest first.
            $table->index(['legal_source_id', 'checked_at']);

        });

        // The review queue: differences nobody has looked at yet. Partial, because the rows that
        // matter are a thin slice of a table that grows by one row per source per day, and a full
        // index on `changed` would be mostly NULLs and falses nobody queries for. Written as SQL
        // rather than through the Blueprint for the reason every other partial index in this
        // directory is: Laravel has no partial-index builder, and the alternative is closing the
        // column list early inside a `rawIndex` string.
        DB::statement(<<<'SQL'
            CREATE INDEX legal_source_checks_unreviewed_changes
            ON legal_source_checks (legal_source_id, checked_at DESC)
            WHERE changed IS TRUE AND reviewed_at IS NULL
        SQL);

        // The reason vocabulary, held in the database rather than only in PHP. `outcome` is grouped
        // and counted by reviewers, and eleven refusals only read as eleven of the same thing if the
        // eleven rows say the same word.
        $this->check('legal_source_checks', 'legal_source_checks_outcome_known', sprintf(
            "outcome IN ('fetched', %s)",
            implode(', ', array_map(
                static fn (string $reason): string => "'".$reason."'",
                FetchOutcome::REASONS,
            )),
        ));

        // A successful fetch has digests and a status; a refusal before anything left the building
        // has neither. Stated as a constraint because a row claiming `fetched` with no digest would
        // be a check that proves nothing, and `changed` computed from a missing digest would be a
        // comparison against nothing reported as a comparison.
        $this->check('legal_source_checks', 'legal_source_checks_fetched_has_digests', <<<'SQL'
            (outcome <> 'fetched')
            OR (content_digest IS NOT NULL AND normalised_digest IS NOT NULL AND http_status IS NOT NULL)
        SQL);

        // `changed` may only be answered where there was something to compare and something to
        // compare it to. This is the three-valued rule, enforced rather than trusted: without it a
        // later caller could write `changed = false` on a refused check, which would report a source
        // nobody could reach as a source that had not changed.
        $this->check('legal_source_checks', 'legal_source_checks_change_is_answerable', <<<'SQL'
            (changed IS NULL)
            OR (outcome = 'fetched' AND normalised_digest IS NOT NULL AND compared_to_version_id IS NOT NULL)
        SQL);

        // Only a detected difference can be acknowledged.
        $this->check('legal_source_checks', 'legal_source_checks_review_follows_a_change', <<<'SQL'
            reviewed_at IS NULL OR changed IS TRUE
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_source_checks');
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
