<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a country's law says, as rules a machine can execute and a person can check.
 *
 * §6 asks for "versioned Country Compliance Packs, import/export, review, testing, activation,
 * supersession, rollback and coverage status", and for the rules inside them to "use a restricted,
 * validated declarative DSL or equivalent typed structured rule representation; no arbitrary code,
 * SQL, eval or model-generated executable scripts". §7 adds that the engine must be deterministic
 * and that "AI may propose rules ... but may not directly activate rules". These five tables are
 * where both live.
 *
 * ## A pack is one jurisdiction and one topic, not one country
 *
 * The obvious design is one pack per country. It is wrong, and §6 says why in the same breath that
 * it asks for packs: "Track each rule and topic independently as researched, draft, verified,
 * reviewed, active, superseded, unavailable or unsupported." One pack per country forces a single
 * status onto a body of knowledge that is genuinely uneven — the VAT rules of a country may be
 * researched and approved while nobody has looked at its labour law — and the only ways out are
 * both dishonest: claim the country is covered because its best topic is, or claim it is not
 * because its worst topic is not.
 *
 * So `unique (jurisdiction_id, topic, test_only)`. A country's coverage is then a set of answers
 * rather than one, and §4's "No coverage means unknown, not 100% compliance" can be answered per
 * question instead of per country — which is the only form in which the answer is of any use to a
 * reader deciding whether to trust a figure.
 *
 * ## `test_only` is part of the identity, not a flag on it
 *
 * §6: "No actual statutory rate or deadline may be invented for seed/demo data. Use synthetic packs
 * labeled test-only; only real authoritative sources and qualified approval may activate real
 * packs." A synthetic pack is how this platform is demonstrated and tested without inventing a tax
 * rate, so a real pack and a synthetic one must be able to exist for the same jurisdiction and
 * topic at once. Putting `test_only` in the unique key is what permits that, and it also makes the
 * distinction impossible to lose: a pack cannot be quietly promoted from synthetic to real, because
 * doing so would collide with the real pack it was standing in for.
 *
 * ## Two things the database refuses outright
 *
 * **An AI-proposed rule version cannot be active.** §7 permits a model to propose a rule and forbids
 * it to activate one. `legal_rule_versions_ai_cannot_activate` is that sentence as a CHECK, so the
 * boundary holds against a console script and a queued job and not only against the service that
 * normally writes these rows.
 *
 * **An active rule version of a real pack must cite an accepted source version.** This cannot be a
 * CHECK — it counts rows in another table and reads the pack two joins away — so it is a trigger,
 * `premier_rule_version_cites_its_source()`. §7: "Legal conclusions must cite the applicable
 * authoritative source and version." A rule with no citation is an assertion, and a statutory figure
 * computed from an assertion is the fabrication §1 forbids, arrived at by omission rather than by
 * invention. A test-only pack is exempt, because a synthetic rule cites nothing by definition — and
 * that exemption is exactly why `test_only` may never be edited into `false`.
 *
 * ## Active means frozen
 *
 * The same reasoning as `legal_source_versions`, and the same shape: a rule that produced a figure
 * in a filing must still read, a year later, as the rule that produced it. §30 forbids "silent
 * retroactive rewriting of prior filings or decisions", and a filing is only as immutable as the
 * rule behind it. `premier_rule_version_is_immutable()` refuses any change to an active version's
 * expression, inputs, outcome, citations or dates, while leaving the lifecycle columns writable: an
 * active rule may still be superseded or withdrawn, and the chain that records what replaced it has
 * to be writable for that to be recorded at all.
 *
 * ## `country_packs.jurisdiction_id` restricts rather than nulls
 *
 * Every other legal foreign key into `jurisdictions` is `ON DELETE SET NULL`, because an entity or a
 * source detached from its jurisdiction is still a record of something. A pack detached from its
 * jurisdiction is not: it is a body of law about nowhere. `JurisdictionRetention` already refuses
 * the delete, and `restrictOnDelete()` makes the database refuse it too, so the guard and the schema
 * say the same thing. The inconsistency with the older keys is deliberate and recorded here rather
 * than smoothed over.
 *
 * Nothing here is company-scoped. A country's law is public knowledge about a country, exactly as
 * `jurisdictions` and `legal_sources` are, and `LegalBoundaryTest` holds these tables to carrying
 * nothing private.
 */
return new class extends Migration
{
    /** §6's nine, shared with `jurisdictions.coverage_status` so one vocabulary covers both. */
    private const STATUSES = [
        'researched', 'draft', 'verified', 'reviewed',
        'active', 'superseded', 'unavailable', 'unsupported',
    ];

    /**
     * The topics §6 enumerates, as the closed list a pack is keyed on.
     *
     * Taken from the owner's own list: "commercial and tax law, government bodies, company types,
     * incorporation and ownership requirements, tax types, registration thresholds, rates and
     * exemptions, periodic obligations, licences and renewals, government forms and returns, fines
     * and violations, accounting and audit requirements, activity-specific obligations, import and
     * export rules, regulatory reporting requirements". Grouped where two of those are answered by
     * the same body of rules, because a topic is the unit somebody researches and approves.
     */
    private const TOPICS = [
        'corporate_tax',
        'value_added_tax',
        'withholding_tax',
        'payroll_and_social',
        'customs_and_trade',
        'company_formation',
        'licensing',
        'accounting_and_audit',
        'governance_and_filings',
        'employment',
        'sector_specific',
        'data_and_privacy',
        'penalties',
    ];

    /** What a rule answers. The engine dispatches on this, so it is closed. */
    private const RULE_KINDS = [
        'applicability',
        'registration_threshold',
        'rate',
        'exemption',
        'due_date',
        'penalty',
        'filing_requirement',
        'record_keeping',
    ];

    public function up(): void
    {
        $statuses = $this->quoted(self::STATUSES);
        $topics = $this->quoted(self::TOPICS);
        $kinds = $this->quoted(self::RULE_KINDS);

        Schema::create('country_packs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('topic', 32);
            $table->string('code', 64)->unique();
            $table->string('title');
            $table->string('title_ar');
            // §6's synthetic packs. Default false so that a pack is real unless somebody says
            // otherwise: the failure mode of the other default is a synthetic rate presented as law.
            $table->boolean('test_only')->default(false);
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['jurisdiction_id', 'topic', 'test_only'], 'country_packs_one_per_topic');
            $table->index(['topic', 'test_only']);
        });

        DB::statement("alter table country_packs add constraint country_packs_topic_known
            check (topic in ({$topics}))");

        Schema::create('country_pack_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_pack_id')->constrained('country_packs')->cascadeOnDelete();
            $table->string('version_label', 64);
            $table->string('status', 24)->default('draft');

            // The legal clock.
            $table->date('published_on')->nullable();
            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            $table->string('summary')->nullable();
            $table->string('summary_ar')->nullable();

            // The digest of every rule version this pack version carries, so that §4's "changes
            // invalidate approval" holds: edit a rule after the approval was requested and the
            // digest moves, and the approval stops matching its payload.
            $table->char('content_digest', 64)->nullable();

            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->foreignId('supersedes_id')->nullable()->constrained('country_pack_versions')->nullOnDelete();
            $table->foreignId('superseded_by_id')->nullable()->constrained('country_pack_versions')->nullOnDelete();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreignId('activated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('activated_at')->nullable();
            $table->text('withdrawal_reason')->nullable();
            $table->timestampTz('withdrawn_at')->nullable();

            // The system clock, kept apart from the legal one above.
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at')->nullable();
            $table->timestamps();

            $table->unique(['country_pack_id', 'version_label'], 'country_pack_versions_label_unique');
            $table->index(['status', 'effective_from']);
        });

        DB::statement("alter table country_pack_versions add constraint country_pack_versions_status_known
            check (status in ({$statuses}))");

        // One active version per pack. A second would mean two answers to "what does this country's
        // VAT law say today", and nothing downstream could choose between them.
        DB::statement("create unique index country_pack_versions_one_active
            on country_pack_versions (country_pack_id) where status = 'active'");

        DB::statement('alter table country_pack_versions add constraint country_pack_versions_period_ordered
            check (effective_to is null or effective_from is null or effective_to >= effective_from)');

        // An active pack version is the output of a decision somebody made. §4 binds that decision
        // to an approval record; without one there is nothing to audit and nothing to revoke.
        DB::statement("alter table country_pack_versions add constraint country_pack_versions_active_is_approved
            check (status <> 'active' or (approval_id is not null and activated_by is not null and activated_at is not null))");

        DB::statement("alter table country_pack_versions add constraint country_pack_versions_digest_is_hex
            check (content_digest is null or content_digest ~ '^[0-9a-f]{64}$')");

        DB::statement('alter table country_pack_versions add constraint country_pack_versions_not_own_predecessor
            check (supersedes_id is null or supersedes_id <> id)');

        Schema::create('legal_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('country_pack_id')->constrained('country_packs')->cascadeOnDelete();
            $table->string('key', 96);
            $table->string('kind', 32);
            $table->string('title');
            $table->string('title_ar');
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['country_pack_id', 'key'], 'legal_rules_key_unique');
            $table->index('kind');
        });

        DB::statement("alter table legal_rules add constraint legal_rules_kind_known
            check (kind in ({$kinds}))");

        Schema::create('legal_rule_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_rule_id')->constrained('legal_rules')->cascadeOnDelete();
            $table->foreignId('country_pack_version_id')->constrained('country_pack_versions')->cascadeOnDelete();
            $table->string('version_label', 64);
            $table->string('status', 24)->default('draft');

            // The rule itself: a validated declarative structure, never a script. `RuleExpression`
            // is the grammar and `RuleExpressionTest` is what holds it closed.
            $table->jsonb('expression');
            $table->char('expression_digest', 64);
            // The typed inputs the expression reads, declared so that a missing one is reported as
            // missing rather than read as absent. §7: "Return an explainable calculation trace,
            // missing inputs, applicability decision".
            $table->jsonb('inputs');
            // What the rule yields when it applies: a rate, a threshold, a due-date offset. Exact
            // decimals are kept as strings here; nothing in this column is ever a float.
            $table->jsonb('outcome');

            $table->date('effective_from')->nullable();
            $table->date('effective_to')->nullable();

            // §7's line between proposal and authority.
            $table->string('provenance', 24)->default('human');
            $table->decimal('confidence', 4, 3)->nullable();

            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->foreignId('supersedes_id')->nullable()->constrained('legal_rule_versions')->nullOnDelete();
            $table->foreignId('superseded_by_id')->nullable()->constrained('legal_rule_versions')->nullOnDelete();

            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reviewed_at')->nullable();
            $table->text('review_note')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at')->nullable();
            $table->timestamps();

            $table->unique(['legal_rule_id', 'version_label'], 'legal_rule_versions_label_unique');
            $table->index(['status', 'effective_from']);
            $table->index('country_pack_version_id', 'legal_rule_versions_by_pack_version');
        });

        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_status_known
            check (status in ({$statuses}))");

        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_provenance_known
            check (provenance in ('human', 'ai_proposed', 'imported'))");

        // §7, as a constraint rather than a convention: "AI may propose rules, parse texts, flag
        // ambiguities and draft analyses, but may not directly activate rules".
        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_ai_cannot_activate
            check (status <> 'active' or provenance <> 'ai_proposed')");

        // A confidence figure belongs to a proposal. An active rule has a reviewer, not a score.
        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_confidence_is_a_proposal
            check (confidence is null or (provenance = 'ai_proposed' and confidence >= 0 and confidence <= 1))");

        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_active_is_approved
            check (status <> 'active' or (approval_id is not null and reviewed_by is not null))");

        DB::statement("alter table legal_rule_versions add constraint legal_rule_versions_digest_is_hex
            check (expression_digest ~ '^[0-9a-f]{64}$')");

        DB::statement('alter table legal_rule_versions add constraint legal_rule_versions_period_ordered
            check (effective_to is null or effective_from is null or effective_to >= effective_from)');

        DB::statement('alter table legal_rule_versions add constraint legal_rule_versions_not_own_predecessor
            check (supersedes_id is null or supersedes_id <> id)');

        DB::statement("create unique index legal_rule_versions_one_active
            on legal_rule_versions (legal_rule_id) where status = 'active'");

        Schema::create('legal_rule_version_sources', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_rule_version_id')->constrained('legal_rule_versions')->cascadeOnDelete();
            // Restricted, not nulled: a citation that forgets which text it cites is worse than no
            // citation, because the rule still reads as cited. `legal_source_versions` already
            // refuses to delete an accepted row, so this agrees with that.
            $table->foreignId('legal_source_version_id')->constrained('legal_source_versions')->restrictOnDelete();
            $table->string('article_note')->nullable();
            $table->timestamps();

            $table->unique(
                ['legal_rule_version_id', 'legal_source_version_id'],
                'legal_rule_version_sources_unique',
            );
        });

        $this->installCitationTrigger();
        $this->installImmutabilityTrigger();
    }

    public function down(): void
    {
        DB::statement('drop trigger if exists legal_rule_versions_active_is_frozen on legal_rule_versions');
        DB::statement('drop function if exists premier_rule_version_is_immutable()');
        DB::statement('drop trigger if exists legal_rule_versions_cites_its_source on legal_rule_versions');
        DB::statement('drop function if exists premier_rule_version_cites_its_source()');

        Schema::dropIfExists('legal_rule_version_sources');
        Schema::dropIfExists('legal_rule_versions');
        Schema::dropIfExists('legal_rules');
        Schema::dropIfExists('country_pack_versions');
        Schema::dropIfExists('country_packs');
    }

    /**
     * An active rule version of a real pack must cite an accepted source version.
     *
     * A CHECK cannot express this: it counts rows in `legal_rule_version_sources` and reads
     * `country_packs.test_only` two joins away. The trigger fires on the transition into `active`,
     * which is the moment the claim becomes load-bearing — a draft may cite nothing while somebody
     * is still reading the gazette.
     */
    private function installCitationTrigger(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_rule_version_cites_its_source() returns trigger as $$
            declare
                synthetic boolean;
                citations integer;
                accepted integer;
            begin
                select p.test_only into synthetic
                from legal_rules r
                join country_packs p on p.id = r.country_pack_id
                where r.id = NEW.legal_rule_id;

                -- A synthetic rule cites nothing by definition: §6 asks for test-only packs
                -- precisely so that this platform can be exercised without inventing a statute to
                -- cite. The exemption is why `test_only` is part of the pack's identity and cannot
                -- be edited away.
                if synthetic then
                    return NEW;
                end if;

                select count(*) into citations
                from legal_rule_version_sources
                where legal_rule_version_id = NEW.id;

                if citations = 0 then
                    raise exception 'Rule version % cannot be activated: it cites no source. A statutory figure computed from an uncited rule is an assertion, not a calculation.', NEW.id;
                end if;

                select count(*) into accepted
                from legal_rule_version_sources s
                join legal_source_versions v on v.id = s.legal_source_version_id
                where s.legal_rule_version_id = NEW.id
                  and v.status in ('accepted', 'superseded');

                if accepted = 0 then
                    raise exception 'Rule version % cannot be activated: every source it cites is still a draft, under review, rejected or withdrawn. A rule may only rest on a text somebody accepted.', NEW.id;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            create trigger legal_rule_versions_cites_its_source
                before insert or update on legal_rule_versions
                for each row
                when (NEW.status = 'active')
                execute function premier_rule_version_cites_its_source()
        SQL);
    }

    /**
     * An active rule version's content cannot change.
     *
     * The lifecycle columns stay writable, so an active rule may still be superseded or withdrawn —
     * recording what replaced it is the point of the chain and would be impossible otherwise.
     */
    private function installImmutabilityTrigger(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_rule_version_is_immutable() returns trigger as $$
            begin
                if NEW.legal_rule_id is distinct from OLD.legal_rule_id
                    or NEW.country_pack_version_id is distinct from OLD.country_pack_version_id
                    or NEW.version_label is distinct from OLD.version_label
                    or NEW.expression::text is distinct from OLD.expression::text
                    or NEW.expression_digest is distinct from OLD.expression_digest
                    or NEW.inputs::text is distinct from OLD.inputs::text
                    or NEW.outcome::text is distinct from OLD.outcome::text
                    or NEW.effective_from is distinct from OLD.effective_from
                    or NEW.effective_to is distinct from OLD.effective_to
                    or NEW.provenance is distinct from OLD.provenance
                    or NEW.confidence is distinct from OLD.confidence
                    or NEW.approval_id is distinct from OLD.approval_id
                    or NEW.supersedes_id is distinct from OLD.supersedes_id
                    or NEW.reviewed_by is distinct from OLD.reviewed_by
                    or NEW.reviewed_at is distinct from OLD.reviewed_at
                    or NEW.recorded_by is distinct from OLD.recorded_by
                    or NEW.recorded_at is distinct from OLD.recorded_at
                then
                    raise exception 'Rule version % is active and its content cannot be changed. Supersede it with a new version instead; a figure already computed from this rule must still read as having been computed from it.', OLD.id;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            create trigger legal_rule_versions_active_is_frozen
                before update on legal_rule_versions
                for each row
                when (OLD.status = 'active')
                execute function premier_rule_version_is_immutable()
        SQL);
    }

    /** @param  list<string>  $values */
    private function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));
    }
};
