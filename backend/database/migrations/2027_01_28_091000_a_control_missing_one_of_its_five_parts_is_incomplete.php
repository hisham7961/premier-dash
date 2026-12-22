<?php

declare(strict_types=1);

use App\Domain\Legal\Modules\Controls\ControlVocabulary;
use App\Domain\Legal\Risk\RiskVocabulary;
use App\Models\ComplianceControl;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Internal controls, their tests and their exceptions — V4 §24 (R24.26, R24.27).
 *
 * ## Why the five parts are nullable, which looks like the wrong answer
 *
 * R24.26 asks for five things on every control — objective, the risk or obligation it addresses, a
 * named owner, the evidence it requires and a test frequency — and then says the part that decides
 * this schema: *"a control missing any of these five is incomplete and must report itself as
 * incomplete."*
 *
 * A NOT NULL on all five would make that sentence unreachable. A half-defined control could not be
 * stored at all, so it would be stored somewhere else — in a spreadsheet, or as a control with a
 * placeholder owner and an empty evidence list that reads as complete. The requirement is not
 * "refuse the row"; it is "hold the row and tell the truth about it". So the columns are nullable,
 * {@see ComplianceControl::missingParts()} derives which are absent, and the coverage
 * count excludes an incomplete control from both its numerator and its denominator — because a
 * control nobody has finished defining is not evidence of control and not evidence of its absence.
 *
 * `ComplianceControlTest` holds all three halves: that the row stores, that it reports itself
 * incomplete, and that it is excluded from the count rather than counted as failing.
 *
 * ## An exception cannot be closed by the person whose test raised it
 *
 * R24.27: *"a test proving an exception cannot be closed without a remediation evidence link and a
 * decider distinct from the tester."* The second half is usually a service-layer check. Here it is
 * a CHECK, because the tester's identity travels onto the exception through a composite foreign key
 * — `(compliance_control_test_id, tested_by)` references the test's own
 * `(id, tested_by)` — so `closed_by <> tested_by` is something Postgres can see. The
 * denormalised column cannot drift from the test's, which is the whole reason for the composite
 * key rather than a plain one, and it is the same pattern the risk register's evidence rows use for
 * their scope column.
 *
 * ## Test frequency is a vocabulary this module declares and a test holds to the shared one
 *
 * The matrix asks that the frequency reuse the report scheduler's cadence vocabulary. It cannot be
 * imported: `ARCHITECTURE.md` §2 gives Legal no dependency on Reporting. So
 * {@see ControlVocabulary::FREQUENCIES} restates it as a superset — the scheduler's three plus
 * quarterly and annual, which an annual control framework needs and the scheduler does not yet
 * offer — and `ControlVocabularyTest` compares the two from outside both modules and fails on
 * drift, exactly as `RiskVocabularyTest` does for severity.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('compliance_controls', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // A stable key per entity, so a control survives being renamed.
            $table->string('control_key', 64);

            $table->string('title', 255);
            $table->string('title_ar', 255);

            // ── Part 1 of five: what the control is for ──
            $table->text('objective')->nullable();
            $table->text('objective_ar')->nullable();

            /*
             * ── Part 2: the risk or the obligation it addresses ──
             *
             * Either satisfies the part. A control over a statutory filing points at the
             * obligation; a control over a detected exposure points at the risk. Restricted on
             * delete: a control whose subject vanished is a control about nothing, and silently
             * nulling the link would make it read as merely undefined.
             */
            $table->foreignId('legal_obligation_id')->nullable()
                ->constrained('legal_obligations')->restrictOnDelete();
            $table->foreignId('legal_risk_id')->nullable()
                ->constrained('legal_risks')->restrictOnDelete();

            // ── Part 3: a named owner ──
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();

            /*
             * ── Part 4: the evidence it requires ──
             *
             * A list of evidence kinds, stored rather than derived, because what the reviewer
             * approved is part of the control's definition. An empty list is "not defined", which
             * is why the default is `[]` and the completeness check reads its length.
             */
            $table->jsonb('required_evidence')->default(DB::raw("'[]'::jsonb"));

            // ── Part 5: how often it is tested ──
            $table->string('test_frequency', 16)->nullable();

            // Not one of the five: whether this definition is in use at all.
            $table->string('status', 16)->default(ControlVocabulary::ACTIVE);

            $table->timestampTz('recorded_at');
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['legal_entity_id', 'control_key'], 'compliance_controls_key_unique');
            $table->index(['legal_entity_id', 'status']);

            // The composite the test and exception tables' foreign keys need.
            $table->unique(['id', 'legal_entity_id'], 'compliance_controls_id_entity_unique');
        });

        $this->check('compliance_controls', 'compliance_controls_status_known', sprintf(
            'status IN (%s)',
            self::quoted(ControlVocabulary::STATUSES),
        ));

        $this->check('compliance_controls', 'compliance_controls_frequency_known', sprintf(
            'test_frequency IS NULL OR test_frequency IN (%s)',
            self::quoted(ControlVocabulary::FREQUENCIES),
        ));

        $this->check('compliance_controls', 'compliance_controls_titles_are_not_blank', <<<'SQL'
            btrim(title) <> '' AND btrim(title_ar) <> '' AND btrim(control_key) <> ''
        SQL);

        /*
         * The one thing a half-defined control may NOT do: be defined in one language only. A
         * bilingual pair is all-or-nothing, because an objective present in English and absent in
         * Arabic is a control that reads as defined on one screen and undefined on the other.
         */
        $this->check('compliance_controls', 'compliance_controls_an_objective_is_bilingual', <<<'SQL'
            (objective IS NULL) = (objective_ar IS NULL)
        SQL);

        /*
         * ── A test as performed (R24.27) ──
         */
        Schema::create('compliance_control_tests', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('compliance_control_id');
            $table->unsignedBigInteger('legal_entity_id');

            /*
             * The tester. NOT NULL and restricted on delete, because the exception's
             * "decider distinct from the tester" CHECK reads this column — a tester who could be
             * nulled out is a separation of duties that lapses when somebody leaves.
             */
            $table->foreignId('tested_by')->constrained('users')->restrictOnDelete();
            $table->date('tested_on');

            // The period the test covers, which is not the day it was performed.
            $table->date('period_start');
            $table->date('period_end');

            /*
             * What the tester actually examined. R24.27 names it, and it is what makes a result
             * checkable later: "effective" with nothing beside it is an assertion.
             */
            $table->jsonb('evidence_examined')->default(DB::raw("'[]'::jsonb"));

            $table->string('result', 16);
            $table->text('note')->nullable();

            $table->timestampTz('recorded_at');
            $table->timestamps();

            $table->index(['compliance_control_id', 'tested_on']);
            $table->index('legal_entity_id');

            // The composite the exception's foreign key needs, carrying the tester with it.
            $table->unique(['id', 'tested_by'], 'compliance_control_tests_id_tester_unique');
            $table->unique(['id', 'legal_entity_id'], 'compliance_control_tests_id_entity_unique');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE compliance_control_tests
            ADD CONSTRAINT compliance_control_tests_control_foreign
            FOREIGN KEY (compliance_control_id, legal_entity_id)
            REFERENCES compliance_controls (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        $this->check('compliance_control_tests', 'compliance_control_tests_result_known', sprintf(
            'result IN (%s)',
            self::quoted(ControlVocabulary::RESULTS),
        ));

        $this->check('compliance_control_tests', 'compliance_control_tests_period_is_ordered', <<<'SQL'
            period_end >= period_start
        SQL);

        /*
         * A result reached without examining anything is not a test. `not_evaluated` is the honest
         * record of a test that could not be performed, and it is the one result that needs no
         * evidence — §35's "unknown is not compliant", in the one place a tester can express it.
         */
        $this->check('compliance_control_tests', 'compliance_control_tests_a_result_examined_something', <<<'SQL'
            result = 'not_evaluated' OR jsonb_array_length(evidence_examined) > 0
        SQL);

        /*
         * ── An exception, and what it takes to close one (R24.27) ──
         */
        Schema::create('compliance_control_exceptions', function (Blueprint $table): void {
            $table->id();

            $table->unsignedBigInteger('compliance_control_id');
            $table->unsignedBigInteger('legal_entity_id');

            /*
             * The failing test this exception arose from. NOT NULL: R24.27 asks for an exception
             * "for every failure", and an exception with no failing test behind it is a finding
             * somebody typed in — which belongs in the risk register, not here.
             */
            $table->unsignedBigInteger('compliance_control_test_id');

            /*
             * The tester, carried onto this row by the composite foreign key below so the
             * separation-of-duties CHECK can see it. Denormalised and unable to drift.
             */
            $table->unsignedBigInteger('tested_by');

            // The risk register's five, restated by `ControlVocabulary` and held to them by test.
            $table->string('severity', 16);

            $table->text('description');
            $table->text('description_ar');

            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('remediation_plan')->nullable();
            $table->date('target_date')->nullable();

            $table->string('state', 16)->default(ControlVocabulary::EXCEPTION_OPEN);

            /*
             * The closure. All three together or none: R24.27 refuses a closure without recorded
             * remediation evidence, and the reference is what a later reader follows to check it.
             */
            $table->foreignId('closed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->string('remediation_evidence_reference', 255)->nullable();

            $table->timestampTz('recorded_at');
            $table->timestamps();

            $table->index(['compliance_control_id', 'state']);
            $table->index(['legal_entity_id', 'target_date']);
        });

        DB::statement(<<<'SQL'
            ALTER TABLE compliance_control_exceptions
            ADD CONSTRAINT compliance_control_exceptions_control_foreign
            FOREIGN KEY (compliance_control_id, legal_entity_id)
            REFERENCES compliance_controls (id, legal_entity_id)
            ON DELETE CASCADE
        SQL);

        DB::statement(<<<'SQL'
            ALTER TABLE compliance_control_exceptions
            ADD CONSTRAINT compliance_control_exceptions_test_foreign
            FOREIGN KEY (compliance_control_test_id, tested_by)
            REFERENCES compliance_control_tests (id, tested_by)
            ON DELETE CASCADE
        SQL);

        $this->check('compliance_control_exceptions', 'compliance_control_exceptions_severity_known', sprintf(
            'severity IN (%s)',
            self::quoted(RiskVocabulary::SEVERITIES),
        ));

        $this->check('compliance_control_exceptions', 'compliance_control_exceptions_state_known', sprintf(
            'state IN (%s)',
            self::quoted(ControlVocabulary::EXCEPTION_STATES),
        ));

        // R24.27's first half: no closure without recorded remediation evidence.
        $this->check('compliance_control_exceptions', 'compliance_control_exceptions_a_closure_cites_evidence', <<<'SQL'
            state <> 'closed'
            OR (closed_by IS NOT NULL AND closed_at IS NOT NULL
                AND remediation_evidence_reference IS NOT NULL
                AND btrim(remediation_evidence_reference) <> '')
        SQL);

        /*
         * R24.27's second half, made structural: the person who closes an exception may not be the
         * person whose test raised it. Postgres can see this only because `tested_by` arrived
         * through the composite foreign key above.
         */
        $this->check('compliance_control_exceptions', 'compliance_control_exceptions_a_closer_is_not_the_tester', <<<'SQL'
            closed_by IS NULL OR closed_by <> tested_by
        SQL);

        $this->check('compliance_control_exceptions', 'compliance_control_exceptions_is_described', <<<'SQL'
            btrim(description) <> '' AND btrim(description_ar) <> ''
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('compliance_control_exceptions');
        Schema::dropIfExists('compliance_control_tests');
        Schema::dropIfExists('compliance_controls');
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
