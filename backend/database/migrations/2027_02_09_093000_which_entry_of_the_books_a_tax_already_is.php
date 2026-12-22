<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * That a tax of one period is already owed in the books, and on which entry.
 *
 * An accountant who closes a tax period posts what is owed as a bill or a journal entry. Nothing in
 * Odoo ties that entry to the tax and the period, so a person says it here, and what is owed is not
 * counted once from the books and a second time from the return.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('legal_tax_book_entries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('legal_entity_id')->constrained('legal_entities')->cascadeOnDelete();
            $table->foreignId('company_id')->constrained('companies')->restrictOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('jurisdictions')->restrictOnDelete();
            $table->string('tax_domain', 32);
            $table->date('period_from');
            $table->date('period_to');
            // The entry as the books know it. The number alone is not enough: two accounts of Odoo
            // number their entries alike.
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->restrictOnDelete();
            $table->unsignedBigInteger('move_odoo_id');
            $table->string('number', 160);
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('recorded_at');
            $table->foreignId('withdrawn_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('withdrawn_at')->nullable();
            $table->text('withdrawal_reason')->nullable();
            $table->timestampsTz();
            $table->index(['legal_entity_id', 'company_id', 'period_from'], 'legal_tax_book_entries_period_idx');
        });

        DB::statement(<<<'SQL'
            alter table legal_tax_book_entries
                add constraint legal_tax_book_entries_tax_known check (tax_domain in
                    ('corporate_income', 'sales_tax', 'vat', 'gst', 'withholding', 'digital_services', 'customs', 'payroll')),
                add constraint legal_tax_book_entries_period_runs_forwards check (period_to >= period_from),
                add constraint legal_tax_book_entries_withdrawal_says_why
                    check ((withdrawn_at is null) = (withdrawal_reason is null))
        SQL);
        DB::statement(<<<'SQL'
            create unique index legal_tax_book_entries_one_to_a_period on legal_tax_book_entries
                (company_id, jurisdiction_id, tax_domain, period_from, period_to) where withdrawn_at is null
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('legal_tax_book_entries');
    }
};
