<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What kind of expense an account is for, said by one person and approved by another, by days.
 *
 * Each row is one statement and is never changed: another one replaces it and both stay. What it comes
 * to is kept on the posted lines beside what Odoo says of them, and never in its place.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('accounting_entry_lines', function (Blueprint $table): void {
            $table->string('classified_kind', 48)->nullable();
        });

        Schema::create('expense_kind_classifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accounting_account_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 48);
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->text('reason');
            $table->text('evidence')->nullable();
            $table->string('state', 16)->default('proposed');
            $table->foreignId('proposed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approval_id')->nullable()->constrained('approvals')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            // The days of an earlier one that a later one left as they were.
            $table->foreignId('carried_from_id')->nullable()->constrained('expense_kind_classifications')->nullOnDelete();
            $table->foreignId('replaced_by_id')->nullable()->constrained('expense_kind_classifications')->nullOnDelete();
            $table->string('replaced_because', 16)->nullable();
            $table->timestampTz('replaced_at')->nullable();
            $table->timestampTz('applied_at')->nullable();
            $table->timestampsTz();

            $table->index(['company_id', 'state'], 'expense_kind_classifications_by_company');
            $table->index(['accounting_account_id', 'state'], 'expense_kind_classifications_by_account');
            $table->index('approval_id', 'expense_kind_classifications_by_approval');
        });

        DB::statement("alter table expense_kind_classifications
            add constraint expense_kind_classifications_kind_known
                check (kind in ('expense', 'expense_other', 'expense_depreciation', 'expense_direct_cost')),
            add constraint expense_kind_classifications_state_known
                check (state in ('proposed', 'approved', 'refused', 'replaced', 'withdrawn')),
            add constraint expense_kind_classifications_days_are_ordered check (valid_to is null or valid_to >= valid_from),
            add constraint expense_kind_classifications_says_why check (btrim(reason) <> ''),
            add constraint expense_kind_classifications_says_what_replaced_it
                check ((state = 'replaced') = (replaced_because is not null) and (replaced_because is null or replaced_because in ('classification', 'source'))),
            -- One account of one company is of one kind on one day.
            add constraint expense_kind_classifications_one_a_day exclude using gist (
                int8range(company_id, company_id, '[]') with &&,
                int8range(accounting_account_id, accounting_account_id, '[]') with &&,
                daterange(valid_from, valid_to, '[]') with &&
            ) where (state = 'approved')");

        DB::statement("create unique index expense_kind_classifications_one_waits
            on expense_kind_classifications (company_id, accounting_account_id) where state = 'proposed'");
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_kind_classifications');
        Schema::table('accounting_entry_lines', function (Blueprint $table): void {
            $table->dropColumn('classified_kind');
        });
    }
};
