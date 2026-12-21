<?php

declare(strict_types=1);

use App\Domain\Legal\Rules\RuleEvaluator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What a legal entity owes, which rule said so, and what has actually been done about it.
 *
 * §9 is the section this table answers, and it is unusually specific about the shape. Six of its
 * sentences are constraints below rather than conventions above, because each one is a way the table
 * could tell a comfortable lie:
 *
 * ## Two axes, never one
 *
 * §9: "Implement the owner-defined statuses: Compliant, Pending, At Risk, Non-Compliant, Unknown,
 * Not Applicable, Under Review. **Track lifecycle separately** (draft, assigned, in progress,
 * submitted, accepted/rejected, remedied, closed)."
 *
 * Those are two different questions and collapsing them is the obvious economy to make. "Submitted"
 * is not a compliance status — a filing submitted and rejected is submitted and non-compliant at the
 * same time — and "compliant" is not a lifecycle state, because an obligation can be compliant with
 * nothing left to do. So `compliance_status` and `lifecycle_state` are separate NOT NULL columns
 * with separate CHECK constraints, and nothing may derive one from the other.
 *
 * ## Unknown is a third answer and the database refuses to spend it
 *
 * §9: "Use explicit applicability yes/no/unknown and reasons, with **no implicit conversion of
 * unknown to not applicable**." §4: "No coverage means unknown, not 100% compliance."
 *
 * `legal_obligations_not_applicable_rests_on_a_no` refuses `not_applicable` unless applicability is
 * literally `no`. `legal_obligations_unknown_is_not_a_clean_bill` refuses `compliant` and
 * `not_applicable` on an unknown applicability. Between them, the one conversion §9 names cannot be
 * written — not by a service, not by a console script, not by a future session in a hurry. An
 * obligation this platform cannot decide reads `unknown`, which is less useful and true.
 *
 * ## Compliant costs evidence, and the database counts it
 *
 * §9: "Compliant requires evidence and applicable approved rule coverage; **pending approval is not
 * proof of fulfillment**." A CHECK cannot count rows in another table, so
 * `premier_obligation_compliant_has_evidence()` does — on the transition into `compliant`, which is
 * the moment the claim becomes load-bearing. The rule half is a CHECK: a compliant obligation names
 * the rule version that determined it, or is a reviewed manual one whose provenance is recorded.
 *
 * ## A deadline carries where it came from
 *
 * §9: "A legal deadline must carry source, applicable local calendar/timezone and rule version;
 * adjust only according to reviewed law, not a generic holiday assumption." So `due_on` cannot be
 * written without `due_timezone`, and `due_basis` is the sentence saying which article set it.
 * Nothing in this schema shifts a date off a weekend or a public holiday, and nothing should until a
 * reviewed rule says which calendar applies — a generic adjustment is a deadline this platform
 * invented.
 *
 * ## The dedupe key is five columns, and `trigger_key` is NOT NULL for that reason
 *
 * §9: "Deduplicate on canonical legal entity, jurisdiction, obligation type/rule identity, period and
 * trigger." A nullable `trigger_key` would defeat it: PostgreSQL treats NULLs as distinct in a unique
 * index, so two obligations with no trigger would both be allowed and the same filing would appear
 * twice. It is NOT NULL with an empty-string default, so "no trigger" collides with "no trigger".
 *
 * ## Scope
 *
 * An obligation is a private fact about one legal person, so `legal_entity_id` is NOT NULL and
 * `LegalEntityScope` filters every query — unlike `jurisdictions` and the packs, which are public
 * knowledge about a country. `legal_obligation_evidence` carries the same column so the scope reaches
 * it directly, and a composite foreign key guarantees the denormalised value can never disagree with
 * its obligation's.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
        |--------------------------------------------------------------------------
        | legal_obligations
        |--------------------------------------------------------------------------
        */
        Schema::create('legal_obligations', function (Blueprint $table): void {
            $table->id();

            // The scope. Cascade, like every other record belonging to one legal person: removing an
            // entity removes what it owed, and the entity itself cannot be removed while a
            // verified link or a consumed approval bears somebody's name.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // Restricted rather than nulled, for the reason `country_packs.jurisdiction_id` is: an
            // obligation detached from its jurisdiction is an obligation owed nowhere, which is
            // worse than a refused delete. `JurisdictionRetention` refuses it first, with counts and
            // a sentence; this is the guard a `DELETE` issued outside that class still meets.
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();

            // The question this obligation is an instance of. Null only for a manual obligation,
            // which by definition no rule produced.
            $table->foreignId('legal_rule_id')->nullable()->constrained('legal_rules')->restrictOnDelete();

            // §9's "obligation type/rule identity": the rule's own key for a derived obligation, an
            // operator's slug for a manual one. Part of the dedupe key, which is why it is stored
            // rather than joined — the rule's key may be renamed, and an obligation already filed
            // must keep the identity it was filed under.
            $table->string('obligation_key', 128);
            $table->string('topic', 64);

            // §9's six kinds: "periodic, annual, rolling-threshold, conditional, one-off and
            // event-driven".
            $table->string('recurrence', 24);

            // The period, as a comparable label: `2026`, `2026-Q1`, `2026-03`, `once`. Part of the
            // dedupe key. The dates below are the same period as dates, for the calendar and for
            // range queries; both exist because a label sorts and compares and a date does arithmetic.
            $table->string('period_key', 32);
            $table->date('period_start')->nullable();
            $table->date('period_end')->nullable();

            // §9's "trigger". NOT NULL with an empty default so that "no trigger" deduplicates
            // against "no trigger" — see the class docblock.
            $table->string('trigger_key', 128)->default('');

            $table->string('origin', 16);

            // §9: "allow reviewed manual obligations with provenance". Required for a manual one by
            // the CHECK below: a manually added obligation with no account of where it came from is
            // indistinguishable from one this platform derived, and §7 keeps those apart.
            $table->text('manual_provenance')->nullable();

            // ── §9's two axes ──
            $table->string('applicability', 8);

            // The verdict's own account of itself: the evaluated tree, the inputs nothing supplied,
            // the evidence that was refused. §9 asks for "reasons" beside the answer, and a reason
            // stored as prose cannot be re-read by the engine that produced it.
            $table->jsonb('applicability_reason')->default(DB::raw("'{}'::jsonb"));

            $table->string('compliance_status', 16);
            $table->string('lifecycle_state', 16);

            // Which answer produced this, and when this platform decided it. The legal clock is
            // `period_*` and `due_on`; this is the system clock, and §8 requires the two be kept
            // apart. A rule version is restricted on delete because an obligation that cannot name
            // the rule behind it cannot be reproduced, and §9 asks that status be reproducible.
            $table->foreignId('determined_rule_version_id')
                ->nullable()
                ->constrained('legal_rule_versions')
                ->restrictOnDelete();
            $table->timestampTz('determined_at');

            // ── The deadline, with where it came from ──
            $table->date('due_on')->nullable();
            $table->string('due_timezone', 64)->nullable();
            $table->text('due_basis')->nullable();

            // §9: "owner, assignees". The accountable person. Assignment itself — several assignees,
            // progress, escalation — is the task half of the workflow primitive and arrives with it;
            // the owner is here because an obligation with nobody accountable is a finding nobody
            // receives.
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();

            // §9: "reasons for closure". Required by the CHECK below when the lifecycle is closed:
            // an obligation closed with no reason is a row that stopped being tracked.
            $table->text('closure_reason')->nullable();

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            // §9's dedupe key, exactly.
            $table->unique(
                ['legal_entity_id', 'jurisdiction_id', 'obligation_key', 'period_key', 'trigger_key'],
                'legal_obligations_identity_unique',
            );

            // The composite the evidence table's foreign key needs, so a denormalised
            // `legal_entity_id` there cannot disagree with the obligation's.
            $table->unique(['id', 'legal_entity_id'], 'legal_obligations_id_entity_unique');

            // The Control Tower reads by status within a scope; the calendar reads by date.
            $table->index(['legal_entity_id', 'compliance_status', 'due_on'], 'legal_obligations_status_index');
            $table->index(['legal_entity_id', 'due_on'], 'legal_obligations_due_index');
            $table->index(['jurisdiction_id', 'topic'], 'legal_obligations_jurisdiction_index');
            $table->index('legal_rule_id');
            $table->index('determined_rule_version_id');
        });

        $this->check('legal_obligations', 'legal_obligations_recurrence_known', <<<'SQL'
            recurrence IN ('periodic', 'annual', 'rolling_threshold', 'conditional', 'one_off', 'event_driven')
        SQL);

        $this->check('legal_obligations', 'legal_obligations_origin_known', <<<'SQL'
            origin IN ('derived', 'manual')
        SQL);

        $this->check('legal_obligations', 'legal_obligations_applicability_known', sprintf(
            'applicability IN (%s)',
            implode(', ', array_map(static fn (string $a): string => "'".$a."'", RuleEvaluator::ANSWERS)),
        ));

        $this->check('legal_obligations', 'legal_obligations_status_known', <<<'SQL'
            compliance_status IN ('compliant', 'pending', 'at_risk', 'non_compliant', 'unknown', 'not_applicable', 'under_review')
        SQL);

        $this->check('legal_obligations', 'legal_obligations_lifecycle_known', <<<'SQL'
            lifecycle_state IN ('draft', 'assigned', 'in_progress', 'submitted', 'accepted', 'rejected', 'remedied', 'closed')
        SQL);

        // §9's central rule, and the one most likely to be written away by accident. "Not applicable"
        // is a statement that the law does not reach this entity, and only an applicability of `no`
        // says that. An `unknown` means nobody could tell, which is a different thing and must not
        // be filed as a clean answer.
        $this->check('legal_obligations', 'legal_obligations_not_applicable_rests_on_a_no', <<<'SQL'
            compliance_status <> 'not_applicable' OR applicability = 'no'
        SQL);

        // The same rule from the other side. An obligation whose applicability could not be decided
        // may read `unknown`, `under_review` or `pending` — all of which are honest — and may not
        // read `compliant`, `not_applicable`, `at_risk` or `non_compliant`, each of which claims
        // somebody established something.
        $this->check('legal_obligations', 'legal_obligations_unknown_is_not_a_clean_bill', <<<'SQL'
            applicability <> 'unknown' OR compliance_status IN ('unknown', 'under_review', 'pending')
        SQL);

        // "Compliant requires ... applicable approved rule coverage". The evidence half is the
        // trigger below; this is the coverage half. A manual obligation has no rule version by
        // definition, and its provenance is what stands in its place — which the next CHECK requires.
        $this->check('legal_obligations', 'legal_obligations_compliant_rests_on_a_rule', <<<'SQL'
            compliance_status <> 'compliant'
            OR (applicability = 'yes' AND (determined_rule_version_id IS NOT NULL OR origin = 'manual'))
        SQL);

        $this->check('legal_obligations', 'legal_obligations_derived_names_its_rule', <<<'SQL'
            origin <> 'derived' OR legal_rule_id IS NOT NULL
        SQL);

        $this->check('legal_obligations', 'legal_obligations_manual_states_its_provenance', <<<'SQL'
            origin <> 'manual' OR (manual_provenance IS NOT NULL AND btrim(manual_provenance) <> '')
        SQL);

        $this->check('legal_obligations', 'legal_obligations_closure_states_its_reason', <<<'SQL'
            lifecycle_state <> 'closed' OR (closure_reason IS NOT NULL AND btrim(closure_reason) <> '')
        SQL);

        // A deadline with no calendar behind it is a date this platform chose. §9 requires the zone
        // to travel with the date, because "the 28th" in Dubai and "the 28th" in a server's UTC are
        // not the same moment and a filing window closes on one of them.
        $this->check('legal_obligations', 'legal_obligations_due_date_carries_its_zone', <<<'SQL'
            due_on IS NULL OR (due_timezone IS NOT NULL AND btrim(due_timezone) <> '')
        SQL);

        $this->check('legal_obligations', 'legal_obligations_period_ends_after_it_starts', <<<'SQL'
            period_start IS NULL OR period_end IS NULL OR period_end >= period_start
        SQL);

        /*
        |--------------------------------------------------------------------------
        | legal_obligation_evidence
        |--------------------------------------------------------------------------
        |
        | What was actually done, and what proves it. §9 asks for "evidence ... filing receipts", and
        | §22's document intelligence will add more kinds; the closed list below is what can be
        | recorded honestly today, and growing it is a migration rather than a free-text field.
        */
        Schema::create('legal_obligation_evidence', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('legal_obligation_id');

            // Denormalised so `LegalEntityScope` reaches this table directly rather than through a
            // join that a forgetful caller can leave out. The composite foreign key below is what
            // makes the duplication safe: the pair must exist on `legal_obligations`, so this column
            // cannot name a different entity from the obligation it belongs to.
            $table->unsignedBigInteger('legal_entity_id');

            $table->string('kind', 32);

            // What it points at: a receipt number, a stored document path, a transaction reference.
            // Deliberately a string rather than a polymorphic pair — the kinds point at different
            // systems, and a `*_type`/`*_id` column pair would claim they are all rows in this
            // database.
            $table->string('reference', 255);
            $table->text('description')->nullable();

            // When the evidence is a text, the exact version of it. Restricted on delete, like every
            // other citation: an accepted source version cannot be deleted at all, and evidence that
            // could lose its citation would be evidence of nothing.
            $table->foreignId('legal_source_version_id')
                ->nullable()
                ->constrained('legal_source_versions')
                ->restrictOnDelete();

            // The legal clock and the system clock, kept apart as everywhere else: when the thing
            // being evidenced happened, and when this platform was told about it.
            $table->date('occurred_on')->nullable();
            $table->timestampTz('recorded_at');

            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['legal_obligation_id', 'recorded_at']);
            $table->index('legal_entity_id');
            $table->index('legal_source_version_id');
        });

        // The composite key. Written as SQL because Laravel's Blueprint has no two-column foreign
        // key with a cascade, and this is the thing that makes the denormalised scope column safe
        // rather than merely convenient.
        DB::statement(<<<'SQL'
            ALTER TABLE legal_obligation_evidence
            ADD CONSTRAINT legal_obligation_evidence_obligation_foreign
            FOREIGN KEY (legal_obligation_id, legal_entity_id)
            REFERENCES legal_obligations (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_kind_known', <<<'SQL'
            kind IN ('filing_receipt', 'document', 'source_version', 'transaction', 'attestation', 'external_reference')
        SQL);

        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_reference_is_not_blank', <<<'SQL'
            btrim(reference) <> ''
        SQL);

        // A `source_version` kind that names no source version is a citation that cites nothing.
        $this->check('legal_obligation_evidence', 'legal_obligation_evidence_source_kind_cites_one', <<<'SQL'
            kind <> 'source_version' OR legal_source_version_id IS NOT NULL
        SQL);

        $this->installEvidenceTrigger();
    }

    public function down(): void
    {
        DB::statement('drop trigger if exists legal_obligations_compliant_has_evidence on legal_obligations');
        DB::statement('drop function if exists premier_obligation_compliant_has_evidence()');

        Schema::dropIfExists('legal_obligation_evidence');
        Schema::dropIfExists('legal_obligations');
    }

    /**
     * A compliant obligation must have something behind it.
     *
     * §9: "Compliant requires evidence and applicable approved rule coverage; pending approval is not
     * proof of fulfillment." A CHECK cannot count rows in another table, so this does — on the
     * transition into `compliant`, which is the moment the claim becomes load-bearing. Every other
     * status may stand with no evidence at all, because "at risk" and "unknown" are claims about
     * what is *not* established.
     *
     * The consequence to keep in mind: evidence is recorded first and the status moves second. That
     * ordering is the point. A row that could be marked compliant and then have its evidence
     * attached is a row that was compliant, briefly, on nothing.
     */
    private function installEvidenceTrigger(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_obligation_compliant_has_evidence() returns trigger as $$
            declare
                proofs integer;
            begin
                select count(*) into proofs
                from legal_obligation_evidence
                where legal_obligation_id = NEW.id;

                if proofs = 0 then
                    raise exception 'Obligation % cannot be marked compliant: nothing has been recorded as evidence that it was met. A compliant status with no evidence is a claim this platform cannot support.', NEW.id;
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);

        DB::statement(<<<'SQL'
            create trigger legal_obligations_compliant_has_evidence
                before insert or update on legal_obligations
                for each row
                when (NEW.compliance_status = 'compliant')
                execute function premier_obligation_compliant_has_evidence()
        SQL);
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
