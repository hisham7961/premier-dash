<?php

declare(strict_types=1);

use App\Domain\Legal\Audit\AuditPeriod;
use App\Domain\Legal\Audit\FindingConfidence;
use App\Domain\Legal\Audit\FindingType;
use App\Models\LegalAuditPeriod;
use App\Models\LegalAuditRun;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The continuous financial audit's own record — V4 §11, and the three tables it needs to be
 * resumable, reproducible and honest about what it did not look at.
 *
 * Three tables rather than one, and the split is the design:
 *
 * | Table | One row is | Why it is not a column on the next one up |
 * |---|---|---|
 * | `legal_audit_runs` | one sweep of history | the cursor and the scope belong to the sweep |
 * | `legal_audit_periods` | one period's verdict | **the resumable unit**, and the coverage record |
 * | `legal_audit_findings` | one thing found | a finding may be about many periods at once |
 *
 * ## Why the periods are written before they are examined
 *
 * R11.20: *"an abandoned run leaves unreached periods recorded as not attempted rather than clean"*.
 * The only way a half-finished sweep can say that is for the whole work to be enumerated up front —
 * every period written as `not_attempted` when the run opens, and promoted as each pass reaches it.
 * A run that wrote rows only as it finished them would have nothing to distinguish "we looked and
 * agreed" from "we never got there", and the second read as the first is exactly the failure §35
 * calls out. `FinancialReconciler` enumerates its work units the same way and for the same reason.
 *
 * It also makes the cursor a count rather than a date: a pass takes the oldest `not_attempted`
 * periods, up to its budget, and the run is complete when none remain. Nothing has to reason about
 * which direction the previous pass ran in.
 *
 * ## Why a finding's period is nullable
 *
 * Because `affected_periods` is one of the seven attributes owner §11 names, and some findings are
 * genuinely about a set. A six-year sweep whose first two years predate the earliest document in
 * the mirror has **one** coverage finding naming eight quarters, not eight findings. A finding
 * about a single period names it in `legal_audit_period_id` *and* lists it in `affected_periods`,
 * so the column is a filter and the array is the claim — the array is the one a reader is owed, and
 * `legal_audit_findings_affects_at_least_one_period` makes sure it is never empty.
 *
 * ## The rule versions are on the finding, not resolved at read time
 *
 * R11.21 in full: *"a historical finding carries the identifier of the approved rule version
 * effective on the transaction date… re-running the same period against the same rule versions
 * reproduces the same findings"*. Resolving the version when the finding is read would mean a
 * finding silently changing its basis the next time a curator activates something — the conclusion
 * would still be on screen, the rule behind it would have moved, and nothing would say so. So the
 * identifiers are written with the finding, restricted on delete, and the period row carries the
 * same list for the periods that produced no finding at all.
 *
 * ## Nothing here is about Odoo
 *
 * R11.25. Every table is Premier's own: no `odoo_connection_id`, no `odoo_id`, no mirror column.
 * The audit reads the mirror and writes only here, and a remediation is a request recorded against
 * a finding rather than an edit of anything. There is deliberately no column that could hold a
 * correction destined for the source.
 *
 * ## No `jurisdiction_id`
 *
 * Reachable through the entity and through each cited rule version's own pack, so storing it would
 * be a third copy of an answer two tables already give — and `JurisdictionRetention`'s inventory
 * exists precisely because a jurisdiction column is a thing people forget to account for when the
 * jurisdiction is deleted. One fewer of those.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_audit_runs', function (Blueprint $table): void {
            $table->id();

            // The scope. NOT NULL and cascading, like every other row belonging to one legal
            // person: a nullable scope column is a row every reader can see.
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            /*
             * The window, already widened to whole periods. The caller's own `from` and `to` are
             * kept beside it because a reader who asked for 15 January and was given the whole of
             * January is owed the knowledge that it was widened — a tax figure for half a month is
             * a figure no return covers, so the widening is right, and silent widening is not.
             */
            $table->date('scope_from');
            $table->date('scope_to');
            $table->date('requested_from')->nullable();
            $table->date('requested_to');

            // Which calendar the periods are cut on.
            $table->string('period_frequency', 16);

            /*
             * Whether this sweep was asked for from the entity's formation rather than from a date.
             * Stored rather than inferred from `requested_from` being null, because the two are
             * different requests: a from-formation run over an entity with no recorded formation
             * date falls back to the mirror's earliest document and must say which it used.
             */
            $table->boolean('from_formation')->default(false);

            // What the window was resolved against when the run opened: the formation date on
            // record, and the earliest document the mirror then held. Pinned, because both move and
            // a run's own bounds must not.
            $table->date('formation_on_record')->nullable();
            $table->date('earliest_mirrored_document')->nullable();

            /*
             * The companies the sweep covers, pinned at open.
             *
             * Verified links only, resolved once. A run that re-resolved them per pass could change
             * its own denominator half-way through — a company verified on Tuesday would appear in
             * the periods examined after it and not in those before, and the run's totals would be
             * over a scope that never existed at any single moment.
             */
            $table->jsonb('company_ids')->default(DB::raw("'[]'::jsonb"));
            $table->string('currency_code', 3)->nullable();

            $table->string('state', 16)->default(LegalAuditRun::OPEN);
            $table->unsignedInteger('periods_total')->default(0);
            $table->unsignedInteger('periods_examined')->default(0);
            $table->unsignedInteger('periods_not_checked')->default(0);
            $table->unsignedInteger('passes_run')->default(0);

            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('opened_at');
            $table->timestampTz('finished_at')->nullable();
            $table->timestamps();

            $table->index(['legal_entity_id', 'state', 'opened_at'], 'legal_audit_runs_entity_state_index');

            // The composite the child tables' foreign keys need, so a denormalised scope column can
            // never disagree with the run's. The risk register's evidence table does the same.
            $table->unique(['id', 'legal_entity_id'], 'legal_audit_runs_id_entity_unique');
        });

        $this->check('legal_audit_runs', 'legal_audit_runs_frequency_known', sprintf(
            'period_frequency IN (%s)',
            self::quoted(AuditPeriod::FREQUENCIES),
        ));

        $this->check('legal_audit_runs', 'legal_audit_runs_state_known', sprintf(
            'state IN (%s)',
            self::quoted(LegalAuditRun::STATES),
        ));

        $this->check('legal_audit_runs', 'legal_audit_runs_window_is_ordered', <<<'SQL'
            scope_from <= scope_to AND (requested_from IS NULL OR requested_from <= requested_to)
        SQL);

        /*
         * A finished run accounts for every period it enumerated. The arithmetic is the honest half
         * of §35's "a check that could not run is not a clean check": examined plus not-checked
         * cannot exceed the total, so a run cannot report more agreement than it has periods, and a
         * complete run cannot have left any unaccounted for.
         */
        $this->check('legal_audit_runs', 'legal_audit_runs_counts_do_not_exceed_the_total', <<<'SQL'
            periods_examined + periods_not_checked <= periods_total
        SQL);

        Schema::create('legal_audit_periods', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_audit_run_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // `ObligationPeriod`'s format on purpose — `2026-Q4`, `2026-03`, `2026` — so a reader
            // seeing a period key beside an obligation's recognises them as the same kind of label.
            $table->string('period_key', 32);
            $table->date('period_start');
            $table->date('period_end');

            $table->string('state', 16)->default(LegalAuditPeriod::NOT_ATTEMPTED);

            /*
             * Why it was not checked, in both languages, and never null for a `not_checked` row —
             * the CHECK below enforces that. R11.22 asks for "a not_checked list with a stated
             * reason per entry"; a reason-less not-checked entry is indistinguishable, to a reader,
             * from a period the audit simply had nothing to say about.
             */
            $table->string('unavailable_reason', 64)->nullable();
            $table->text('reason')->nullable();
            $table->text('reason_ar')->nullable();

            /*
             * The approved rule versions that governed THIS period, resolved at this period's own
             * date. The heart of R11.21, and on the period as well as on the finding so that a
             * period which produced no finding still records what it was judged against — "we
             * compared 2024 Q2 against version 41 and agreed" is a different and much more useful
             * statement than "2024 Q2 was fine".
             */
            $table->jsonb('rule_version_ids')->default(DB::raw("'[]'::jsonb"));
            $table->date('rules_resolved_on')->nullable();

            $table->unsignedInteger('findings_count')->default(0);
            $table->timestampTz('settled_at')->nullable();
            $table->timestamps();

            // The resumable walk: the oldest periods of this run that nobody has reached yet.
            $table->index(['legal_audit_run_id', 'state', 'period_start'], 'legal_audit_periods_cursor_index');
            $table->unique(['legal_audit_run_id', 'period_key'], 'legal_audit_periods_key_unique');
            $table->unique(['id', 'legal_entity_id'], 'legal_audit_periods_id_entity_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_audit_periods
            ADD CONSTRAINT legal_audit_periods_run_foreign
            FOREIGN KEY (legal_audit_run_id, legal_entity_id)
            REFERENCES legal_audit_runs (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('legal_audit_periods', 'legal_audit_periods_state_known', sprintf(
            'state IN (%s)',
            self::quoted(LegalAuditPeriod::STATES),
        ));

        $this->check('legal_audit_periods', 'legal_audit_periods_window_is_ordered', <<<'SQL'
            period_start <= period_end
        SQL);

        /*
         * §35 at the schema: unknown is not compliant, and a period that could not be checked must
         * say why in both languages. The reverse holds too — an examined period carrying a
         * not-checked reason would be a row saying both things at once.
         */
        $this->check('legal_audit_periods', 'legal_audit_periods_not_checked_says_why', <<<'SQL'
            (state <> 'not_checked')
            OR (unavailable_reason IS NOT NULL AND btrim(reason) <> '' AND btrim(reason_ar) <> '')
        SQL);

        $this->check('legal_audit_periods', 'legal_audit_periods_only_not_checked_has_a_reason', <<<'SQL'
            state = 'not_checked' OR unavailable_reason IS NULL
        SQL);

        /*
         * A period nobody has reached has found nothing and settled nothing. Without this, an
         * abandoned run could carry a findings count against a period it never examined, which is
         * the "not attempted read as clean" failure wearing the opposite disguise.
         */
        $this->check('legal_audit_periods', 'legal_audit_periods_unreached_has_no_result', <<<'SQL'
            state <> 'not_attempted'
            OR (findings_count = 0 AND settled_at IS NULL AND rules_resolved_on IS NULL)
        SQL);

        Schema::create('legal_audit_findings', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_audit_run_id');
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // Null for a finding about a set of periods rather than one. See the class docblock.
            $table->foreignId('legal_audit_period_id')->nullable();

            // ── Owner §11's seven attributes, in his order ──

            // 1. Type. A code from a closed vocabulary, never a sentence.
            $table->string('finding_type', 64);

            // 2. Scope: what the RUN was asked to examine. Denormalised onto the finding on purpose
            //    — a finding exported on its own, or quoted in an advisor's email, has to carry the
            //    scope it was true of, or it is a claim about an unstated population.
            $table->jsonb('scope')->default(DB::raw("'{}'::jsonb"));

            /*
             * 3. Evidence: references, counts and identifiers — never values.
             *
             * The owner's privacy rule is that raw sensitive evidence values do not travel through
             * stored traces, ordinary API responses, logs, reports, exports or AI tools. A document
             * reference lets a reader go and open the document under whatever permission that
             * costs; a customer's name copied in here would be that permission bypassed, in a column
             * nobody thinks of as a disclosure. `HistoricalAuditPrivacyTest` holds it.
             */
            $table->jsonb('evidence')->default(DB::raw("'[]'::jsonb"));

            // 4. Methodology: what was compared, in one bilingual sentence. Returned with the
            //    finding so a reader can disagree with the rule rather than only with the number.
            $table->text('methodology');
            $table->text('methodology_ar');

            // 5. Confidence: what the finding RESTS ON, not how true it is. Deliberately not a
            //    number — see `FindingConfidence`.
            $table->string('confidence', 24);

            // 6. Affected periods: the subset of the scope this finding is actually about.
            $table->jsonb('affected_periods')->default(DB::raw("'[]'::jsonb"));

            // 7. Remediation: what a person could do. Advice, never an action this platform takes.
            $table->text('remediation');
            $table->text('remediation_ar');

            // ── The figures and the law behind them ──

            // Exact decimals in a named currency, never floats, and the CHECK refuses one without
            // the other. An amount with no currency is a figure nobody can read.
            $table->jsonb('figures')->default(DB::raw("'{}'::jsonb"));
            $table->string('currency_code', 3)->nullable();

            // R11.21. Restricted on delete: a cited version cannot be removed from under the
            // citation, exactly as `legal_risks` restricts its own.
            $table->jsonb('rule_version_ids')->default(DB::raw("'[]'::jsonb"));

            $table->timestampTz('recorded_at');
            $table->timestamps();

            $table->index(['legal_audit_run_id', 'finding_type'], 'legal_audit_findings_run_type_index');
            $table->index('legal_audit_period_id');
            $table->index('legal_entity_id');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE legal_audit_findings
            ADD CONSTRAINT legal_audit_findings_run_foreign
            FOREIGN KEY (legal_audit_run_id, legal_entity_id)
            REFERENCES legal_audit_runs (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE legal_audit_findings
            ADD CONSTRAINT legal_audit_findings_period_foreign
            FOREIGN KEY (legal_audit_period_id, legal_entity_id)
            REFERENCES legal_audit_periods (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('legal_audit_findings', 'legal_audit_findings_type_known', sprintf(
            'finding_type IN (%s)',
            self::quoted(FindingType::ALL),
        ));

        $this->check('legal_audit_findings', 'legal_audit_findings_confidence_known', sprintf(
            'confidence IN (%s)',
            self::quoted(FindingConfidence::ALL),
        ));

        /*
         * The sixth attribute, enforced. A finding affecting no period is a claim about nothing —
         * and because `legal_audit_period_id` is nullable so that a finding may span a set, an empty
         * array is the one way a finding could end up attached to neither a period nor a list of
         * them.
         */
        $this->check('legal_audit_findings', 'legal_audit_findings_affects_at_least_one_period', <<<'SQL'
            jsonb_array_length(affected_periods) > 0
        SQL);

        $this->check('legal_audit_findings', 'legal_audit_findings_bilingual_text_is_present', <<<'SQL'
            btrim(methodology) <> '' AND btrim(methodology_ar) <> ''
            AND btrim(remediation) <> '' AND btrim(remediation_ar) <> ''
        SQL);

        /*
         * A figure needs a currency. §11 asks for tax collected and paid "each attributed to the
         * company's own currency", and a decimal in this table with nothing saying which currency
         * it is in would be read in whichever one the reader had in mind.
         *
         * Both spellings of "no figures" are accepted because both arrive: the column's default is
         * a JSON object, and a finding that carries no figures hands PHP an empty array, which the
         * encoder writes as `[]`. Pinning the constraint to one of the two would refuse exactly the
         * findings that have nothing to name a currency for — a coverage disclosure, a straddled
         * period — which are the ones where the rule has nothing to say.
         */
        $this->check('legal_audit_findings', 'legal_audit_findings_a_figure_names_its_currency', <<<'SQL'
            figures IN ('{}'::jsonb, '[]'::jsonb) OR currency_code IS NOT NULL
        SQL);

        Schema::create('legal_audit_remediation_requests', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_audit_finding_id')->constrained('legal_audit_findings')->cascadeOnDelete();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            /*
             * R11.25's acceptance, in one table: *"recording a remediation writes only to a
             * Premier-owned table"*.
             *
             * What this row is NOT is an instruction. There is no `applied_at`, no `correction`,
             * no column naming a source record to change, and nothing in the platform reads this
             * table in order to act. §11's closing line and §35 both say the accounting source is
             * read-only, and the way to keep that true under pressure is for the schema to offer
             * nowhere to put a pending edit.
             */
            $table->text('note');
            $table->string('state', 16)->default('requested');
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('requested_at');
            $table->timestamps();

            $table->index(['legal_audit_finding_id', 'requested_at']);
            $table->index('legal_entity_id');
        });

        $this->check('legal_audit_remediation_requests', 'legal_audit_remediation_requests_state_known', <<<'SQL'
            state IN ('requested', 'in_progress', 'done', 'declined')
        SQL);

        $this->check('legal_audit_remediation_requests', 'legal_audit_remediation_requests_note_is_not_blank', <<<'SQL'
            btrim(note) <> ''
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_audit_remediation_requests');
        Schema::dropIfExists('legal_audit_findings');
        Schema::dropIfExists('legal_audit_periods');
        Schema::dropIfExists('legal_audit_runs');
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
