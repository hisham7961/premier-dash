<?php

declare(strict_types=1);

use App\Domain\Legal\Closing\ClosingLifecycle;
use App\Domain\Legal\Closing\ClosingScope;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The closing workspace — V4 §12 R12.2, R12.3, R12.7, R12.19.
 *
 * Three tables: the period, the checklist completions recorded against it, and the register of
 * what the accountant still does not have. The schema's job is to make two sentences true of the
 * database rather than of the code that reads it.
 *
 * ## "A close is never complete while something blocks it"
 *
 * The checklist table records **completions only**. There is no row for an outstanding item and
 * no status column that could hold one, because the checklist itself is declared in code
 * ({@see ClosingScope} names the scopes, `ChecklistRegistry` the items) and R12.3 is explicit that
 * items "are declared in code and never created from request input". A reader asking what is
 * outstanding gets the registry minus the completions — which cannot drift, because the
 * outstanding set is not stored anywhere to drift from.
 *
 * The consequence worth stating: a checklist item that nobody has recorded reads as *outstanding*,
 * never as *satisfied*. An absent row is the unknown state, and §35's "unknown is not compliant"
 * is therefore the default rather than a rule something has to remember to apply.
 *
 * ## "Missing is not zero"
 *
 * `legal_closing_blockers` carries **no amount column**, deliberately. It is the register of
 * financial data the accountant needs and does not have, and the one thing nobody can state about
 * data they do not hold is its value. A nullable `amount` here would be filled with 0 by the first
 * screen that wanted a total, and R12.7's acceptance — "a missing amount is never rendered as 0" —
 * would then be false of the schema rather than of a presenter. What the row carries instead is
 * *what* is missing, *what it affects*, *who it was asked of* and *when it is due*.
 *
 * ## Scope
 *
 * `company_id` is NOT NULL on all three and `CompanyScoped` filters every query. R12.19 asks for
 * exactly that, and for none of `odoo_connection_id`, `odoo_id` or `synced_at` — a closing period
 * is this platform's own record of its own process, not a mirror of anything Odoo holds, and the
 * three columns are how a row in this database says it belongs to Odoo. Odoo stays read-only:
 * nothing here is ever written back, and a period "closed" here locks nothing in the ERP.
 *
 * The two child tables carry `company_id` as well, and their foreign key into the period is
 * **composite** — `(closing_period_id, company_id)` references `(id, company_id)`. A plain key into
 * `legal_closing_periods (id)` would let a checklist completion of one company name a period of
 * another; every reader resolves the chain through the scoped model so nothing would leak, but the
 * row would assert that one company's close was signed off against another's period, and a register
 * whose purpose is to say whose close is whose cannot carry a row like that. The precedent and the
 * reasoning are in `2027_01_19_090000_a_link_names_one_legal_person_or_none.php`.
 *
 * ## The fiscal anchor is recorded on the period, not read back from the entity
 *
 * `fiscal_year_start_month` and `fiscal_year_start_day` are the anchor that *resolved these
 * bounds*, copied onto the row when the period was opened. The live anchor is the legal entity's
 * `fiscal_period` fact, which is dated and can be superseded — and a period that recomputed its
 * bounds from the current fact would silently change what it covers, invalidating a review that
 * was recorded against the old span without anybody being told. Pinned at open, like a risk's
 * cited rule version.
 *
 * Both are nullable because a calendar month needs no anchor: the bounds of November are the
 * bounds of November under any fiscal year. A quarter and a year do need one, and where the entity
 * has recorded no `fiscal_period` fact the period is refused rather than resolved against an
 * assumed January — the same refusal `ObligationPeriod::financialYearOf()` already makes, for the
 * reason §1 gives: an assumed fiscal year is an invented filing window.
 *
 * ## The snapshot fingerprint
 *
 * `source_fingerprint` is R12.13's substrate: the digest of the figures the readiness rested on
 * when it was last computed. A review or an approval is bound to a fingerprint, and a sync that
 * moves a figure inside the period changes it, which is what lets an approval be invalidated by
 * the data moving under it rather than only by somebody reopening the period by hand. It is
 * `char(64)` for the same reason `approvals.payload_digest` is — one algorithm, one width, one
 * `ApprovalDigest` producing both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_closing_periods', function (Blueprint $table): void {
            $table->id();

            // The scope. NOT NULL, cascading: a company removed takes its own closing record with
            // it, because the record is about that company's books and nothing else.
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            // month | quarter | year. The CHECK below closes it against ClosingScope.
            $table->string('scope', 16);

            /*
             * The exact bounds, resolved once and stored. Dates rather than timestamps: a closing
             * period is a span of accounting days, and a timezone on its edge is the kind of
             * difference that puts an invoice in two periods or in none.
             */
            $table->date('period_start');
            $table->date('period_end');

            // The anchor these bounds were resolved from. Null for a calendar month. See the
            // docblock: pinned at open so a superseded fiscal fact cannot rewrite a closed span.
            $table->unsignedSmallInteger('fiscal_year_start_month')->nullable();
            $table->unsignedSmallInteger('fiscal_year_start_day')->nullable();

            /*
             * What a person calls it — `2026-11`, `FY2026-Q3`, `FY2026`. Derived from the scope and
             * the anchor, stored because it is what appears on an exported file and on a screen,
             * and a label recomputed later under a changed anchor would not match the file.
             */
            $table->string('label', 32);

            // open | in_progress | in_review | approved | reopened. Only declared transitions are
            // accepted, by ClosingLifecycle; the CHECK holds the vocabulary itself.
            $table->string('status', 16)->default(ClosingLifecycle::OPEN);

            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('opened_at');

            /*
             * Reopening, and why. R12.13 requires that reopening invalidate the approvals that
             * rested on the period, and the reason is kept because "this was reopened" without it
             * is the one fact a later reader cannot reconstruct from anything else.
             */
            $table->foreignId('reopened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('reopened_at')->nullable();
            $table->text('reopen_reason')->nullable();

            // The digest of the figures the last readiness computation rested on. Null until one
            // has been computed: a period nobody has measured has no fingerprint, and an empty
            // string would read as one that happened to hash to nothing.
            $table->char('source_fingerprint', 64)->nullable();
            $table->timestampTz('source_fingerprint_at')->nullable();

            $table->timestampsTz();

            /*
             * One period per company per scope per start. Two rows for the same November would be
             * two checklists, two registers and two review chains for one close, and the second
             * one is the one nobody looks at.
             */
            $table->unique(['company_id', 'scope', 'period_start'], 'legal_closing_periods_unique_span');

            // The composite target the children point at. Postgres needs the unique index to exist
            // before a composite foreign key may reference it.
            $table->unique(['id', 'company_id'], 'legal_closing_periods_id_company_unique');

            $table->index(['company_id', 'status']);
        });

        $this->check('legal_closing_periods', 'legal_closing_periods_scope_known', <<<SQL
            scope IN ({$this->quoted(ClosingScope::ALL)})
        SQL);

        $this->check('legal_closing_periods', 'legal_closing_periods_status_known', <<<SQL
            status IN ({$this->quoted(ClosingLifecycle::ALL)})
        SQL);

        // A span that ends before it starts is not a period. Cheap, and it catches a caller that
        // swapped the two arguments — which reads as an empty close rather than as an error.
        $this->check('legal_closing_periods', 'legal_closing_periods_span_is_ordered', <<<'SQL'
            period_end >= period_start
        SQL);

        /*
         * The anchor is both columns or neither. Half an anchor cannot resolve a year, and a row
         * carrying only a month would be read by the next engineer as "day 1 assumed" — which is
         * the assumption this module refuses to make.
         */
        $this->check('legal_closing_periods', 'legal_closing_periods_anchor_is_whole', <<<'SQL'
            (fiscal_year_start_month IS NULL) = (fiscal_year_start_day IS NULL)
        SQL);

        $this->check('legal_closing_periods', 'legal_closing_periods_anchor_is_a_date', <<<'SQL'
            (fiscal_year_start_month IS NULL OR fiscal_year_start_month BETWEEN 1 AND 12)
            AND (fiscal_year_start_day IS NULL OR fiscal_year_start_day BETWEEN 1 AND 31)
        SQL);

        /*
         * A reopened period names who reopened it and when. The status is reachable only through
         * `ClosingLifecycle`, which fills all three together; the CHECK is here because a status
         * that says a period was reopened with nothing saying by whom is a period whose approvals
         * were invalidated by nobody.
         */
        $this->check('legal_closing_periods', 'legal_closing_periods_reopening_is_attributed', <<<'SQL'
            status <> 'reopened' OR (reopened_at IS NOT NULL AND reopen_reason IS NOT NULL)
        SQL);

        // The fingerprint and its instant travel together: a digest with no time is a digest
        // nobody can say is stale.
        $this->check('legal_closing_periods', 'legal_closing_periods_fingerprint_is_dated', <<<'SQL'
            (source_fingerprint IS NULL) = (source_fingerprint_at IS NULL)
        SQL);

        $this->check('legal_closing_periods', 'legal_closing_periods_fingerprint_is_lowercase_hex', <<<'SQL'
            source_fingerprint IS NULL OR source_fingerprint ~ '^[0-9a-f]{64}$'
        SQL);

        Schema::create('legal_closing_checklist_items', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('closing_period_id');

            /*
             * The registry key. A string rather than a foreign key because the item is declared in
             * code: there is no table of items to point at, and R12.3 forbids one being created
             * from request input. A key the registry no longer declares is reported as retired
             * rather than hidden — a completion recorded against an item that has since been
             * withdrawn is still a thing somebody did.
             */
            $table->string('item_key', 64);

            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('completed_at');

            /*
             * What the person pointed at. Free text and not a document key: the evidence for "the
             * bank reconciliation is done" lives in the accounting source or on somebody's desk,
             * and a foreign key here would claim this database holds it. §22's document store is
             * where an attached file will land; this column is what a close can say today without
             * overstating what it has.
             */
            $table->text('evidence_reference')->nullable();
            $table->text('note')->nullable();

            $table->timestampsTz();

            // One completion per item per period. Re-completing is an update, not a second row:
            // two rows would make "who signed this off" a question with two answers.
            $table->unique(['closing_period_id', 'item_key'], 'legal_closing_checklist_unique_item');

            $table->index(['company_id', 'closing_period_id']);
        });

        $this->composite('legal_closing_checklist_items', 'legal_closing_checklist_items_period_foreign');

        Schema::create('legal_closing_blockers', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->unsignedBigInteger('closing_period_id');

            // What is missing, in both languages. Both required, for the reason the risk register
            // gives: a register half of whose rows the owner cannot read is a register they
            // cannot use.
            $table->string('subject', 255);
            $table->string('subject_ar', 255);

            // The records or the sub-period it affects — R12.7's "the records or sub-period it
            // affects", which is what turns "a bank statement is missing" into something a reader
            // can act on.
            $table->text('affects');
            $table->text('affects_ar');

            /*
             * Who it was asked of. Free text: the answer is usually a bank, a supplier or the
             * company's own accountant, and none of them is a row in this database. A foreign key
             * into `users` would restrict the register to people who hold a login here, which is
             * the opposite of the population it is about.
             */
            $table->string('requested_from', 255)->nullable();
            $table->date('due_on')->nullable();

            // open | answered | withdrawn.
            $table->string('status', 16)->default('open');

            /*
             * Whether an open entry holds readiness back. True by default, and that default is the
             * requirement: R12.7 says an unanswered blocking entry holds readiness back "instead of
             * being counted as zero", so the safe reading has to be the one a caller gets by
             * saying nothing.
             */
            $table->boolean('blocking')->default(true);

            $table->foreignId('raised_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('raised_at');

            $table->foreignId('answered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('answered_at')->nullable();

            // What came back. Text, and nothing numeric: see the docblock on why this register
            // holds no amount.
            $table->text('answer')->nullable();

            $table->timestampsTz();

            $table->index(['company_id', 'closing_period_id', 'status']);
            $table->index(['company_id', 'due_on']);
        });

        $this->composite('legal_closing_blockers', 'legal_closing_blockers_period_foreign');

        $this->check('legal_closing_blockers', 'legal_closing_blockers_status_known', <<<'SQL'
            status IN ('open', 'answered', 'withdrawn')
        SQL);

        /*
         * An answered entry says who answered it and when. Without this a register could show an
         * entry as answered with nothing behind it — which is the exact shape of a blocking item
         * cleared to let a close through.
         */
        $this->check('legal_closing_blockers', 'legal_closing_blockers_answer_is_attributed', <<<'SQL'
            status <> 'answered' OR (answered_at IS NOT NULL AND answer IS NOT NULL)
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_closing_blockers');
        Schema::dropIfExists('legal_closing_checklist_items');
        Schema::dropIfExists('legal_closing_periods');
    }

    /**
     * The composite key into the period, so a child row cannot name another company's close.
     */
    private function composite(string $table, string $name): void
    {
        DB::statement(<<<SQL
            ALTER TABLE {$table}
            ADD CONSTRAINT {$name}
            FOREIGN KEY (closing_period_id, company_id)
            REFERENCES legal_closing_periods (id, company_id)
            ON DELETE CASCADE
        SQL);
    }

    /**
     * Add a CHECK constraint. Laravel's Blueprint has no `check`, so this is raw DDL — the same
     * helper the approvals and risk migrations carry, for the same reason.
     */
    private function check(string $table, string $name, string $expression): void
    {
        $expression = trim($expression);

        DB::statement("ALTER TABLE {$table} ADD CONSTRAINT {$name} CHECK ({$expression})");
    }

    /**
     * A PHP vocabulary as a SQL list, so the constraint and the class cannot disagree.
     *
     * @param  list<string>  $values
     */
    private function quoted(array $values): string
    {
        return implode(', ', array_map(static fn (string $v): string => "'".$v."'", $values));
    }
};
