<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * V4 §10, R10.16 and R10.17 — the two ledgers that change what a tax computation comes to.
 *
 * They are one migration because they share a shape and a reason. Both hold figures somebody
 * asserted rather than figures this platform measured; both are approval-bound; and both change a
 * liability downward, which is the direction that needs the stricter handling. An estimate that
 * overstates what is owed is an inconvenience. One that understates it, or that carries a relief
 * forward past its expiry, is a filing position nobody can defend.
 *
 * The lifecycle columns, the freeze on an approved row and the chain from a revision to what it
 * revises are `legal_tax_provisions`' own, and the two trigger functions are the ones
 * `2027_01_31_092000` installed.
 *
 * What is deliberately absent from both tables: a running total. `legal_tax_period_results` has no
 * `losses_remaining` column and no `utilised` column, because a carried-forward balance that is
 * stored is a figure nobody can re-derive — if the rule's expiry changes, or a prior period's
 * result is corrected, a stored balance is simply wrong and nothing says so. The schedule is a
 * function of the approved results and the approved rules, computed on each read.
 */
return new class extends Migration
{
    public function up(): void
    {
        /*
         * R10.16 — the credits register.
         *
         * A credit reduces the tax, not the base. It is a separate table and a separate step in the
         * trace for that reason: netting it into the computed figure would produce one number that
         * answers neither "what does the rule say this comes to" nor "what did we claim against it".
         */
        Schema::create('legal_tax_credits', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();

            $table->string('tax_type', 64);
            $table->date('period_from');
            $table->date('period_to');

            $table->decimal('amount', 20, 6);
            $table->char('currency_code', 3);

            // eligible | uncertain | ineligible. `uncertain` is the state the requirement exists
            // for: a credit nobody is sure of is excluded from the figure and surfaced for review,
            // never quietly applied and never quietly dropped.
            $table->string('eligibility', 16);
            $table->text('eligibility_basis');
            $table->text('eligibility_basis_ar');

            /*
             * A pointer to the evidence, never the evidence itself.
             *
             * §33's privacy-by-default: the thing that proves a credit is often a tax authority's
             * letter or an assessment carrying figures and identifiers that have no business in an
             * ordinary API response. What is stored is what kind of document it is and a reference
             * somebody can look up, which is enough to audit the claim and not enough to leak it.
             */
            $table->string('evidence_kind', 64)->nullable();
            $table->string('evidence_reference', 160)->nullable();

            $this->lifecycle($table, 'legal_tax_credits');

            $table->index(['legal_entity_id', 'jurisdiction_id', 'tax_type', 'period_from'], 'ltc_entity_period_idx');
        });

        DB::statement(<<<'SQL'
            alter table legal_tax_credits
                add constraint legal_tax_credits_amount_is_not_negative
                    check (amount >= 0),
                add constraint legal_tax_credits_eligibility_known
                    check (eligibility in ('eligible', 'uncertain', 'ineligible'))
        SQL);

        /*
         * R10.17 — one approved taxable result for any one day, signed.
         *
         * Negative is a loss arising; positive is a profit that losses may be set against. One
         * table rather than two, because a period has one taxable result and splitting it into a
         * "losses" table and a "profits" table would let both hold a row for the same period —
         * which is a contradiction the schedule would have to pick a winner for.
         *
         * Taxable profit is NOT derivable here. Nothing in the accounting mirror holds it, no
         * `DerivedFigure` computes it, and accounting profit is not taxable profit in any
         * jurisdiction this platform covers. So it is asserted, with a basis, and approved — the
         * same standing as a provision, for the same reason.
         */
        Schema::create('legal_tax_period_results', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();

            $table->string('tax_type', 64);
            $table->date('period_from');
            $table->date('period_to');

            // Signed. A loss is negative, which is the arithmetic the schedule does anyway, and
            // storing it unsigned with a separate `is_loss` flag would make a sign error a silent
            // reversal rather than an obvious one.
            $table->decimal('result', 20, 6);
            $table->char('currency_code', 3);

            $table->text('basis');
            $table->text('basis_ar');

            $this->lifecycle($table, 'legal_tax_period_results');

            $table->index(['legal_entity_id', 'jurisdiction_id', 'tax_type', 'period_from'], 'ltpr_entity_period_idx');
        });

        /*
         * One carried result for any one day, on the results and **not** on the credits.
         *
         * Two approved results covering one day is an unanswerable question about which the schedule
         * walks, and the schedule would answer it by whichever row the database handed back first —
         * a carried-forward balance that changes between two identical reads.
         *
         * Credits are the opposite case. A business may hold several against one tax for one period,
         * from different sources and with different evidence, and refusing the second would refuse a
         * true statement.
         */
        DB::statement(<<<'SQL'
            alter table legal_tax_period_results
                add constraint legal_tax_period_results_one_carried_per_day exclude using gist (
                    legal_entity_id with =,
                    jurisdiction_id with =,
                    tax_type with =,
                    daterange(period_from, period_to, '[]') with &&
                ) where (status = 'approved' and superseded_by_id is null)
        SQL);

        foreach (['legal_tax_credits', 'legal_tax_period_results'] as $table) {
            DB::statement(<<<SQL
                alter table {$table}
                    add constraint {$table}_status_known
                        check (status in ('proposed', 'approved', 'rejected', 'withdrawn')),
                    add constraint {$table}_period_runs_forwards
                        check (period_to >= period_from),
                    add constraint {$table}_only_approved_is_superseded
                        check (superseded_by_id is null or status = 'approved')
            SQL);

            DB::statement(<<<SQL
                create trigger {$table}_approved_is_frozen
                    before update on {$table}
                    for each row
                    when (OLD.status = 'approved')
                    execute function premier_tax_ledger_entry_is_immutable()
            SQL);

            DB::statement(<<<SQL
                create trigger {$table}_approved_is_undeletable
                    before delete on {$table}
                    for each row
                    when (OLD.status = 'approved' and pg_trigger_depth() = 0)
                    execute function premier_tax_ledger_entry_is_undeletable()
            SQL);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tax_period_results');
        Schema::dropIfExists('legal_tax_credits');
    }

    /** The columns that make a row a claim somebody proposed and somebody else may have decided. */
    private function lifecycle(Blueprint $table, string $own): void
    {
        $table->string('status', 16);
        $table->string('content_digest', 64);

        $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('proposed_at');
        $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestamp('decided_at')->nullable();
        $table->text('decision_note')->nullable();

        $table->foreignId('supersedes_id')->nullable()->constrained($own)->nullOnDelete();
        $table->foreignId('superseded_by_id')->nullable()->constrained($own)->nullOnDelete();

        $table->timestamps();
    }
};
