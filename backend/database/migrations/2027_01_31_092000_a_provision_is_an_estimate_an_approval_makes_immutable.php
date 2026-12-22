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
 * ## What immutability means here, and who holds it
 *
 * An approval is spent on a *claim*: the amount, the currency, the period, the tax, the law it is
 * owed under and the basis written for it. `content_digest` is that claim's signature as it was
 * proposed, and the approval is checked against the signature recomputed from the columns as they
 * stand — so a row whose amount moved without its digest moving is caught.
 *
 * Once approved, the row is frozen by `premier_tax_ledger_entry_is_immutable` and not only by the
 * absence of an edit endpoint. A business that revises its estimate proposes a second row naming
 * the first in `supersedes_id`; the first stays carried until the second is approved, and only then
 * is `superseded_by_id` written on it. Last year's accounts cited last year's provision, and that
 * figure still has to be readable.
 *
 * ## One carried provision for any one day
 *
 * An exclusion constraint and not a unique index, because the question is about *overlap*. Unique
 * over the two dates refuses a second provision for exactly January to December and accepts one for
 * October to December beside it — two figures carried for the same quarter, and a total that counts
 * that quarter twice. The database refuses any two carried rows that share a day, for one entity,
 * one jurisdiction and one tax, and that is the place nothing can go round.
 */
return new class extends Migration
{
    public function up(): void
    {
        // For the equality half of the exclusion constraint: gist indexes ranges natively and
        // integers and strings only through this extension. Trusted, so it needs what `pg_trgm`
        // already needed here and no more.
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');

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

            // Nullable, and emptied when the person is removed. An attribution that outlives the
            // person it names is what `set null` is for, and a restrict here would have made
            // everybody who ever proposed a figure impossible to delete — the shape
            // `2027_01_07_090000` corrected in three other places.
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('proposed_at');

            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->text('decision_note')->nullable();

            // What this row asks to replace, stated when it is proposed and signed with it.
            $table->foreignId('supersedes_id')->nullable()
                ->constrained('legal_tax_provisions')->nullOnDelete();

            // What replaced this row, written only when the replacement is approved.
            $table->foreignId('superseded_by_id')->nullable()
                ->constrained('legal_tax_provisions')->nullOnDelete();

            $table->timestamps();

            $table->index(['legal_entity_id', 'jurisdiction_id', 'period_to'], 'ltp_entity_jurisdiction_period_idx');
            $table->index(['legal_entity_id', 'status'], 'ltp_entity_status_idx');
        });

        DB::statement(<<<'SQL'
            alter table legal_tax_provisions
                add constraint legal_tax_provisions_status_known
                    check (status in ('proposed', 'approved', 'rejected', 'withdrawn')),
                add constraint legal_tax_provisions_period_runs_forwards
                    check (period_to >= period_from),
                add constraint legal_tax_provisions_amount_is_not_negative
                    check (amount >= 0),
                add constraint legal_tax_provisions_only_approved_is_superseded
                    check (superseded_by_id is null or status = 'approved')
        SQL);

        // Partial, so that any number of proposals, refusals and superseded rows may sit beside
        // the one figure the accounts carry. They are the history of it.
        DB::statement(<<<'SQL'
            alter table legal_tax_provisions
                add constraint legal_tax_provisions_one_carried_per_day exclude using gist (
                    legal_entity_id with =,
                    jurisdiction_id with =,
                    tax_type with =,
                    daterange(period_from, period_to, '[]') with &&
                ) where (status = 'approved' and superseded_by_id is null)
        SQL);

        $this->installTheFreeze();

        DB::statement(<<<'SQL'
            create trigger legal_tax_provisions_approved_is_frozen
                before update on legal_tax_provisions
                for each row
                when (OLD.status = 'approved')
                execute function premier_tax_ledger_entry_is_immutable()
        SQL);

        // The depth guard lets the entity's own cascade through, as on `legal_governance_acts`.
        DB::statement(<<<'SQL'
            create trigger legal_tax_provisions_approved_is_undeletable
                before delete on legal_tax_provisions
                for each row
                when (OLD.status = 'approved' and pg_trigger_depth() = 0)
                execute function premier_tax_ledger_entry_is_undeletable()
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tax_provisions');

        DB::statement('drop function if exists premier_tax_ledger_entry_is_immutable()');
        DB::statement('drop function if exists premier_tax_ledger_entry_is_undeletable()');

        // `btree_gist` stays. Dropping an extension on the way down could take somebody else's
        // index with it, and an installed extension nobody uses costs nothing.
    }

    /**
     * What an approved entry in any of §10's tax ledgers may still have done to it.
     *
     * Written once and used by three tables: provisions here, credits and period results in
     * `2027_01_31_094000`. It names the four columns that may move and freezes every other, so a
     * column added later is frozen until somebody decides otherwise — the opposite default is how a
     * signed row comes to carry a field nobody signed.
     *
     * The four: `superseded_by_id`, written once when a revision is approved and never rewritten;
     * the two attributions, which may be emptied when a person is removed and never handed to
     * somebody else; and `updated_at`, which moves with them.
     */
    private function installTheFreeze(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_tax_ledger_entry_is_immutable() returns trigger as $$
            declare
                movable constant text[] := array['superseded_by_id', 'proposed_by', 'decided_by', 'updated_at'];
            begin
                if (to_jsonb(NEW) - movable) is distinct from (to_jsonb(OLD) - movable) then
                    raise exception 'Entry % of % is approved and cannot be changed. Propose a revision that supersedes it; a figure somebody cited has to stay the figure they cited.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                if OLD.superseded_by_id is not null and NEW.superseded_by_id is distinct from OLD.superseded_by_id then
                    raise exception 'Entry % of % has already been superseded, and what superseded it cannot be rewritten.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                if (NEW.proposed_by is not null and NEW.proposed_by is distinct from OLD.proposed_by)
                    or (NEW.decided_by is not null and NEW.decided_by is distinct from OLD.decided_by)
                then
                    raise exception 'Entry % of % was proposed and decided by the people it names, and cannot be attributed to somebody else.', OLD.id, TG_TABLE_NAME
                        using errcode = 'check_violation';
                end if;

                return NEW;
            end;
            $$ language plpgsql;
        SQL);

        DB::unprepared(<<<'SQL'
            create or replace function premier_tax_ledger_entry_is_undeletable() returns trigger as $$
            begin
                raise exception 'Entry % of % is approved and is superseded, never deleted.', OLD.id, TG_TABLE_NAME
                    using errcode = 'check_violation';
            end;
            $$ language plpgsql;
        SQL);
    }
};
