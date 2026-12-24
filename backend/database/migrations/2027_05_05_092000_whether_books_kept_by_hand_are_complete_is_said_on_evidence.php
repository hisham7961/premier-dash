<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What it takes to say that the books a company keeps here are complete for a month: what its business
 * expects in them, what a bank or a counterparty says it held, what is missing and by name, and who said
 * that it is all there.
 *
 * The state of a month is worked out from these each time and kept nowhere. No month gets one here.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_book_expectations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            // An entry on an account, or a paper that says what an account held at the end of the month.
            $table->string('kind', 16);
            $table->string('account_code', 64)->nullable();
            $table->string('account_name', 255);
            $table->unsignedSmallInteger('every_months')->default(1);
            $table->date('first_month');
            $table->date('last_month')->nullable();
            $table->foreignId('said_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('said_at');
            $table->foreignId('ended_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('ended_at')->nullable();
            $table->text('ended_because')->nullable();
            $table->index('legal_entity_id');
        });

        Schema::create('legal_book_balances', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->string('account_code', 64)->nullable();
            $table->string('account_name', 255);
            $table->date('on_day');
            // Debit is above nought, as the account stands in the books and not as a bank words it.
            $table->decimal('amount', 20, 4);
            $table->char('currency', 3);
            $table->foreignId('evidence_document_id')->constrained('legal_documents')->restrictOnDelete();
            $table->foreignId('entered_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('entered_at');
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->text('withdrawn_because')->nullable();
            $table->index(['legal_entity_id', 'on_day']);
        });
        DB::statement("create unique index legal_book_balances_once on legal_book_balances (legal_entity_id, coalesce(account_code, ''), (case when account_code is null then lower(account_name) else '' end), on_day) where withdrawn_at is null");

        Schema::create('legal_book_gaps', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->date('month');
            $table->text('what');
            // What it answers, where it answers something the month was found short of.
            $table->foreignId('expectation_id')->nullable()->constrained('legal_book_expectations')->restrictOnDelete();
            $table->foreignId('balance_id')->nullable()->constrained('legal_book_balances')->restrictOnDelete();
            $table->foreignId('opened_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('opened_at');
            $table->foreignId('settled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settled_at')->nullable();
            $table->text('settled_how')->nullable();
            $table->foreignId('accepted_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('accepted_at')->nullable();
            $table->text('accepted_because')->nullable();
            $table->date('accepted_until')->nullable();
            $table->index(['legal_entity_id', 'month']);
        });

        Schema::create('legal_book_attestations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->restrictOnDelete();
            $table->date('month');
            // Of everything the month rested on when it was put to somebody. It holds for that and no more.
            $table->char('evidence_digest', 64);
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->restrictOnDelete();
            $table->foreignId('asked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('asked_at');
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('withdrawn_at')->nullable();
            $table->text('withdrawn_because')->nullable();
            $table->index(['legal_entity_id', 'month']);
        });

        // Closes signed before completeness was part of what is signed. They say nothing of it, until the
        // period is opened and signed again.
        Schema::create('legal_book_earlier_closes', function (Blueprint $table): void {
            $table->foreignId('closing_period_id')->primary()->constrained('legal_closing_periods')->cascadeOnDelete();
            $table->unsignedBigInteger('last_approval_id');
        });
        DB::statement("insert into legal_book_earlier_closes (closing_period_id, last_approval_id)
            select period.id, (select coalesce(max(id), 0) from approvals) from legal_closing_periods period
            where period.legal_entity_id is not null and period.company_id is null and period.status = 'approved'");

        foreach ([
            'legal_book_expectations' => [
                'kind_known' => "kind in ('entry', 'balance')",
                'now_and_then' => 'every_months between 1 and 12',
                'whole_months' => 'extract(day from first_month) = 1 and (last_month is null or (extract(day from last_month) = 1 and last_month >= first_month))',
            ],
            'legal_book_balances' => [
                'end_of_a_month' => "on_day = (date_trunc('month', on_day) + interval '1 month - 1 day')::date",
            ],
            'legal_book_gaps' => [
                'whole_month' => 'extract(day from month) = 1',
                'settled_says_how' => "settled_at is null or btrim(coalesce(settled_how, '')) <> ''",
                'accepted_says_why' => "accepted_at is null or btrim(coalesce(accepted_because, '')) <> ''",
                'accepted_by_another' => 'accepted_by is null or opened_by is null or accepted_by <> opened_by',
            ],
            'legal_book_attestations' => [
                'whole_month' => 'extract(day from month) = 1',
                'approved_through_a_request' => 'approved_at is null or approval_id is not null',
                'approved_by_another' => 'approved_by is null or asked_by is null or approved_by <> asked_by',
            ],
        ] as $table => $rules) {
            foreach ($rules as $name => $rule) {
                DB::statement("alter table {$table} add constraint {$table}_{$name} check ({$rule})");
            }
        }
    }

    public function down(): void
    {
        foreach (['legal_book_earlier_closes', 'legal_book_attestations', 'legal_book_gaps', 'legal_book_balances', 'legal_book_expectations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
