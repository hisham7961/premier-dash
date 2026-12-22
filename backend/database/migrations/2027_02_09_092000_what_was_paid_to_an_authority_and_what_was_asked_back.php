<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What an entity paid an authority for one tax and one period, and what it asked back.
 *
 * Both are things that happened somewhere else and that a person wrote down here. Nothing in this
 * platform pays, asks for a refund or receives one.
 *
 * A payment is kept as it was recorded. One recorded wrongly is taken off with a reason and recorded
 * again, so that what was once relied on can still be read. Its paper may arrive later and be added.
 *
 * A claim is its steps: when it was put to the authority, what the authority said, what came back.
 * Where it stands is the last of them and is written nowhere else. What is still owed is worked out
 * from these rows each time it is asked and is kept nowhere either.
 */
return new class extends Migration
{
    private const STATES = "'prepared', 'claimed', 'queried', 'agreed', 'refused', 'received', 'dropped'";

    private const TAXES = "'corporate_income', 'sales_tax', 'vat', 'gst', 'withholding', 'digital_services', 'customs', 'payroll'";

    public function up(): void
    {
        Schema::create('legal_tax_payments', function (Blueprint $table): void {
            $this->forOneTaxAndPeriod($table);
            $table->date('paid_on');
            // The bank's or the authority's own number for it.
            $table->string('reference', 160);
            $table->unsignedBigInteger('document_id')->nullable();
            $table->text('note')->nullable();
            $this->recorded($table);
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->text('withdrawal_reason')->nullable();
            $table->timestampsTz();
            $this->paper($table, 'legal_tax_payments', 'document_id', 'legal_documents');
            $table->index(['legal_entity_id', 'company_id', 'period_from'], 'legal_tax_payments_period_idx');
        });

        Schema::create('legal_tax_refund_claims', function (Blueprint $table): void {
            $this->forOneTaxAndPeriod($table);
            // Why it is owed back.
            $table->text('basis');
            // The letters with the authority about it.
            $table->unsignedBigInteger('correspondence_id')->nullable();
            $this->recorded($table);
            $table->timestampsTz();
            $this->paper($table, 'legal_tax_refund_claims', 'correspondence_id', 'legal_correspondence');
            $table->unique(['id', 'legal_entity_id', 'company_id'], 'legal_tax_refund_claims_id_scope_unique');
            $table->index(['legal_entity_id', 'company_id', 'period_from'], 'legal_tax_refund_claims_period_idx');
        });

        Schema::create('legal_tax_refund_steps', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('claim_id');
            $table->unsignedBigInteger('legal_entity_id');
            $table->unsignedBigInteger('company_id');
            $table->string('state', 12);
            $table->date('happened_on');
            // What the authority agreed to, or what arrived, in the currency of the claim.
            $table->decimal('amount', 20, 6)->nullable();
            $table->string('reference', 160)->nullable();
            $table->unsignedBigInteger('document_id')->nullable();
            $table->text('note')->nullable();
            $this->recorded($table);
            $table->timestampsTz();
            $table->foreign(['claim_id', 'legal_entity_id', 'company_id'], 'legal_tax_refund_steps_claim_foreign')
                ->references(['id', 'legal_entity_id', 'company_id'])->on('legal_tax_refund_claims')->cascadeOnDelete();
            $this->paper($table, 'legal_tax_refund_steps', 'document_id', 'legal_documents');
            $table->index(['claim_id', 'id'], 'legal_tax_refund_steps_order_idx');
        });

        foreach (['legal_tax_payments', 'legal_tax_refund_claims'] as $name) {
            DB::statement("alter table {$name}
                add constraint {$name}_tax_known check (tax_domain in (".self::TAXES.")),
                add constraint {$name}_period_runs_forwards check (period_to >= period_from),
                add constraint {$name}_amount_is_something check (amount > 0)");
        }

        DB::statement(<<<'SQL'
            alter table legal_tax_payments
                add constraint legal_tax_payments_names_itself check (btrim(reference) <> ''),
                add constraint legal_tax_payments_withdrawal_says_why
                    check ((withdrawn_at is null) = (withdrawal_reason is null))
        SQL);
        // The same payment written down twice would halve what is still owed.
        DB::statement(<<<'SQL'
            create unique index legal_tax_payments_once on legal_tax_payments
                (company_id, jurisdiction_id, tax_domain, period_from, period_to, lower(btrim(reference)), paid_on, amount, currency_code)
                where withdrawn_at is null
        SQL);
        DB::statement('alter table legal_tax_refund_steps
            add constraint legal_tax_refund_steps_state_known check (state in ('.self::STATES.")),
            add constraint legal_tax_refund_steps_amount_is_where_one_was_given
                check ((state in ('agreed', 'received')) = (amount is not null) and (amount is null or amount > 0)),
            add constraint legal_tax_refund_steps_an_end_says_why
                check (state not in ('refused', 'dropped') or btrim(coalesce(note, '')) <> '')");

        $this->guards();
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tax_refund_steps');
        Schema::dropIfExists('legal_tax_refund_claims');
        Schema::dropIfExists('legal_tax_payments');
        DB::unprepared('drop function if exists premier_tax_settlement_is_kept()');
    }

    /**
     * What happened stays as it was written. Three things may still be filled in, each once: the
     * paper, the letters, and that a payment was taken off. Somebody's account being removed is not
     * a change to what they wrote.
     */
    private function guards(): void
    {
        DB::unprepared(<<<'SQL'
            create or replace function premier_tax_settlement_is_kept() returns trigger as $$
            declare
                once text[] := array['document_id', 'correspondence_id', 'withdrawn_at', 'withdrawal_reason'];
                free text[] := array['recorded_by', 'withdrawn_by', 'updated_at'];
                was jsonb := to_jsonb(old);
                now_is jsonb := to_jsonb(new);
                field text;
            begin
                for field in select jsonb_object_keys(now_is) loop
                    if field = any(free) or was->field is not distinct from now_is->field then
                        continue;
                    end if;

                    if field = any(once) and was->field = 'null'::jsonb then
                        continue;
                    end if;

                    raise exception 'a tax payment or refund is kept as it was recorded: % cannot change', field
                        using errcode = 'check_violation';
                end loop;

                return new;
            end;
            $$ language plpgsql
        SQL);

        foreach (['legal_tax_payments', 'legal_tax_refund_claims', 'legal_tax_refund_steps'] as $table) {
            DB::unprepared("create trigger {$table}_is_kept before update on {$table}
                for each row execute function premier_tax_settlement_is_kept()");
        }
    }

    private function forOneTaxAndPeriod(Blueprint $table): void
    {
        $table->id();
        $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
        $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
        $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
        $table->foreignId('authority_id')->nullable()->constrained('legal_authorities')->restrictOnDelete();
        $table->string('tax_domain', 32);
        $table->date('period_from');
        $table->date('period_to');
        $table->decimal('amount', 20, 6);
        $table->char('currency_code', 3);
    }

    private function recorded(Blueprint $table): void
    {
        $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
        $table->timestampTz('recorded_at');
    }

    /** A paper is the entity's own, or it is no evidence of this. */
    private function paper(Blueprint $table, string $name, string $column, string $kept): void
    {
        $table->foreign([$column, 'legal_entity_id'], $name.'_'.$column.'_foreign')
            ->references(['id', 'legal_entity_id'])->on($kept)->noActionOnDelete();
    }
};
