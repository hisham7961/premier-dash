<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A tax provision per entity, jurisdiction and period — V4 R10.18.
 *
 * A provision is what a business books for tax it expects to owe before the authority has agreed.
 * It is therefore an **estimate the business asserts**, not a figure read from anywhere: the mirror
 * cannot produce it, no rule computes it, and nothing in Odoo holds it. That is the whole reason it
 * needs its own table and its own approval — an estimate carried in the accounts without a name
 * against it is the thing §7 forbids.
 *
 * ## Why not a column on something that exists
 *
 * `CashFlowAssumption` is the near precedent and the completion matrix names it. Two things are
 * taken from it and one is deliberately left: the proposed/approved/rejected/withdrawn lifecycle
 * and the immutability of an approved figure are taken; its isolation is not. That model rests on
 * every caller remembering a `whereIn`, which is one forgotten clause away from showing one
 * business another's provision, and its approval writes no audit row. This table is scoped the way
 * every other legal ledger is — through `legal_entity_id` and the entity scope — and its approval
 * goes through `ApprovalGate`, which writes the audit row the precedent lacks.
 *
 * ## The digest, and what immutability actually means here
 *
 * An approval is spent on a *figure*, not on a row. `content_digest` is computed over the amount,
 * currency, period, tax type and basis, so an approval that was granted for 40,000 cannot be
 * carried over to 60,000 by an update: changing any of those changes the digest, and the approved
 * row is matched on it. An approved provision is never edited. A business that revises its estimate
 * supersedes the old row with a new one, and `superseded_by_id` keeps the chain, because last
 * year's accounts cited last year's provision and that figure still has to be readable.
 *
 * ## One approved provision per period
 *
 * Enforced in the database rather than in a service, as a partial unique index over the four
 * columns that identify the question. Two approved provisions for one entity, one jurisdiction,
 * one tax type and one period are not two estimates — they are an unanswerable question about
 * which figure the accounts carry, and the place to refuse that is the place that cannot be
 * bypassed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_tax_provisions', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();

            // Restricted, not cascaded: a jurisdiction with a provision booked against it is a
            // jurisdiction this business has taken a position in, and deleting it should fail
            // loudly rather than silently discard the position.
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();

            $table->string('tax_type', 64);
            $table->date('period_from');
            $table->date('period_to');

            // The same width and scale as every other money column in this schema, so a provision
            // and the liability it provides against can be compared without a conversion.
            $table->decimal('amount', 20, 6);
            $table->char('currency_code', 3);

            /*
             * Why the basis is NOT NULL in both languages.
             *
             * §7 asks that an estimate carry what it rests on. A provision with no basis is a
             * number somebody typed, and the screen would have nothing honest to render beside it.
             * Both languages, because this platform's default locale is Arabic and a basis that
             * exists only in English is withheld from the reader most likely to need it.
             */
            $table->text('basis');
            $table->text('basis_ar');

            $table->string('status', 16);
            $table->string('content_digest', 64);

            $table->foreignId('proposed_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('proposed_at');

            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();

            $table->foreignId('superseded_by_id')->nullable()
                ->constrained('legal_tax_provisions')->nullOnDelete();

            $table->timestamps();

            $table->index(['legal_entity_id', 'jurisdiction_id', 'period_to'], 'ltp_entity_jurisdiction_period_idx');
            $table->index(['legal_entity_id', 'status'], 'ltp_entity_status_idx');
        });

        /*
         * One approved provision per entity, jurisdiction, tax type and period.
         *
         * Raw SQL because the schema builder has no partial-index verb, and partial is the point:
         * any number of proposals, withdrawals and superseded rows may exist for one period — they
         * are the history — but only one row may be the figure the accounts currently carry.
         */
        DB::statement(
            'CREATE UNIQUE INDEX ltp_one_approved_per_period_uq ON legal_tax_provisions '
            .'(legal_entity_id, jurisdiction_id, tax_type, period_from, period_to) '
            ."WHERE status = 'approved' AND superseded_by_id IS NULL"
        );
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tax_provisions');
    }
};
