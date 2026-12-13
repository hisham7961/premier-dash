<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('code', 16)->nullable();
            $table->string('type', 24);                 // sale|purchase|cash|bank|general
            $table->string('currency_code', 3)->nullable();
            $table->unsignedBigInteger('default_account_odoo_id')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'type']);
        });

        Schema::create('accounting_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('code', 32);
            $table->string('name');
            // Odoo account_type, e.g. asset_receivable, liability_payable, income, expense,
            // expense_direct_cost (COGS), asset_cash. The classification drives every P&L figure.
            $table->string('account_type', 48);
            $table->string('internal_group', 24)->nullable(); // asset|liability|equity|income|expense
            $table->boolean('reconcile')->default(false);
            $table->boolean('deprecated')->default(false);
            $table->string('currency_code', 3)->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'account_type']);
            $table->index(['company_id', 'internal_group']);
            $table->index(['company_id', 'code']);
        });

        // account.move restricted to customer/supplier documents.
        Schema::create('invoices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name', 64)->nullable();
            $table->string('move_type', 24);   // out_invoice|out_refund|in_invoice|in_refund|out_receipt|in_receipt
            $table->string('state', 16);       // draft|posted|cancel
            $table->string('payment_state', 24)->nullable(); // not_paid|in_payment|paid|partial|reversed|invoicing_legacy

            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->unsignedBigInteger('partner_odoo_id')->nullable();
            $table->unsignedBigInteger('commercial_partner_odoo_id')->nullable();
            $table->string('partner_name')->nullable();

            $table->date('invoice_date')->nullable();        // document date
            $table->date('date');                            // accounting date
            $table->date('invoice_date_due')->nullable();

            $table->string('currency_code', 3);
            $table->decimal('amount_untaxed', 20, 6)->default(0);
            $table->decimal('amount_tax', 20, 6)->default(0);
            $table->decimal('amount_total', 20, 6)->default(0);
            $table->decimal('amount_residual', 20, 6)->default(0);
            // *_signed are in company currency and already carry the sign convention
            // (credit notes negative), exactly as Odoo reports them.
            $table->decimal('amount_untaxed_signed', 20, 6)->default(0);
            $table->decimal('amount_total_signed', 20, 6)->default(0);
            $table->decimal('amount_residual_signed', 20, 6)->default(0);
            $table->string('company_currency_code', 3);
            $table->decimal('rate_to_company', 28, 12)->nullable();

            $table->unsignedBigInteger('journal_odoo_id')->nullable();
            $table->string('invoice_origin')->nullable();
            $table->string('ref')->nullable();
            $table->unsignedBigInteger('reversed_entry_odoo_id')->nullable(); // credit note -> original
            $table->unsignedBigInteger('salesperson_odoo_id')->nullable();

            $table->timestamp('odoo_create_date')->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'invoice_date']);
            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'move_type', 'state', 'invoice_date']);
            $table->index(['company_id', 'payment_state']);
            $table->index(['company_id', 'invoice_date_due']);
            $table->index('partner_id');
            $table->index('name');
            $table->index('odoo_write_date');
        });

        // Product-level invoice lines, for document display and product profitability.
        // NOT the ledger — see accounting_entry_lines for that.
        Schema::create('invoice_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('invoice_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('move_odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->foreignId('product_id')->nullable()->constrained('products')->nullOnDelete();
            $table->unsignedBigInteger('product_odoo_id')->nullable();
            $table->foreignId('product_brand_id')->nullable()->constrained()->nullOnDelete();
            $table->text('name')->nullable();

            $table->decimal('quantity', 20, 6)->default(0);
            $table->decimal('price_unit', 20, 6)->default(0);
            $table->decimal('discount', 9, 4)->default(0);
            $table->decimal('price_subtotal', 20, 6)->default(0);
            $table->decimal('price_total', 20, 6)->default(0);
            $table->string('currency_code', 3);
            $table->unsignedBigInteger('account_odoo_id')->nullable();
            $table->string('move_type', 24);
            $table->string('move_state', 16);
            $table->date('invoice_date')->nullable();
            $table->decimal('sign', 3, 0)->default(1);   // +1 invoice, -1 credit note

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'invoice_date']);
            $table->index(['product_id', 'invoice_date']);
            $table->index('invoice_id');
            $table->index('product_brand_id');
        });

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name', 64)->nullable();
            $table->string('payment_type', 16);    // inbound | outbound
            $table->string('partner_type', 16)->nullable(); // customer | supplier
            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->unsignedBigInteger('partner_odoo_id')->nullable();
            $table->string('partner_name')->nullable();

            $table->string('state', 24);           // draft|in_process|paid|canceled|rejected (19)
            $table->date('date');
            $table->decimal('amount', 20, 6)->default(0);
            $table->string('currency_code', 3);
            $table->decimal('amount_company', 20, 6)->nullable();
            $table->string('company_currency_code', 3);
            $table->decimal('rate_to_company', 28, 12)->nullable();

            $table->unsignedBigInteger('journal_odoo_id')->nullable();
            $table->string('journal_type', 24)->nullable();
            $table->unsignedBigInteger('move_odoo_id')->nullable();
            $table->boolean('is_internal_transfer')->default(false);
            $table->boolean('is_reconciled')->default(false);
            $table->string('memo')->nullable();

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'payment_type', 'partner_type', 'date']);
            $table->index('partner_id');
            $table->index('move_odoo_id');
        });

        // account.move of move_type 'entry' — pure journal entries.
        Schema::create('accounting_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('name', 64)->nullable();
            $table->string('ref')->nullable();
            $table->date('date');
            $table->string('state', 16);
            $table->string('move_type', 24)->default('entry');
            $table->unsignedBigInteger('journal_odoo_id')->nullable();
            $table->decimal('amount_total_signed', 20, 6)->default(0);
            $table->string('currency_code', 3)->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();
            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'date']);
        });

        // THE LEDGER. Every account.move.line of every move (invoices, payments, entries).
        // All balance-sheet and P&L figures come from here. Never summed together with
        // invoice_items or sales_order_items.
        Schema::create('accounting_entry_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->unsignedBigInteger('move_odoo_id');
            $table->foreignId('invoice_id')->nullable()->constrained('invoices')->nullOnDelete();
            $table->foreignId('accounting_entry_id')->nullable()->constrained()->nullOnDelete();
            $table->string('move_name', 64)->nullable();
            $table->string('move_type', 24)->nullable();
            $table->string('move_state', 16);

            $table->foreignId('accounting_account_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedBigInteger('account_odoo_id')->nullable();
            $table->string('account_code', 32)->nullable();
            $table->string('account_type', 48)->nullable();   // denormalised: avoids a join on every aggregate
            $table->string('internal_group', 24)->nullable();

            $table->foreignId('partner_id')->nullable()->constrained('partners')->nullOnDelete();
            $table->unsignedBigInteger('partner_odoo_id')->nullable();
            $table->unsignedBigInteger('journal_odoo_id')->nullable();
            $table->string('journal_type', 24)->nullable();
            $table->unsignedBigInteger('product_odoo_id')->nullable();

            $table->date('date');
            $table->date('date_maturity')->nullable();
            $table->text('name')->nullable();

            // Company-currency amounts (Odoo stores debit/credit/balance in company currency).
            $table->decimal('debit', 20, 6)->default(0);
            $table->decimal('credit', 20, 6)->default(0);
            $table->decimal('balance', 20, 6)->default(0);
            // Foreign-currency amount when the line carries one.
            $table->decimal('amount_currency', 20, 6)->nullable();
            $table->string('currency_code', 3)->nullable();
            $table->string('company_currency_code', 3);
            $table->decimal('amount_residual', 20, 6)->default(0);
            $table->decimal('amount_residual_currency', 20, 6)->nullable();

            $table->unsignedBigInteger('full_reconcile_odoo_id')->nullable();
            $table->string('matching_number', 32)->nullable();
            $table->boolean('reconciled')->default(false);

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'date']);
            $table->index(['company_id', 'account_type', 'date']);
            $table->index(['company_id', 'internal_group', 'date']);
            $table->index(['company_id', 'journal_type', 'date']);
            $table->index(['partner_id', 'account_type']);
            $table->index('move_odoo_id');
            $table->index('full_reconcile_odoo_id');
            $table->index('invoice_id');
            $table->index('date_maturity');
        });

        // account.partial.reconcile — lets us evaluate "was this open as of date X?".
        Schema::create('accounting_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('debit_move_line_odoo_id');
            $table->unsignedBigInteger('credit_move_line_odoo_id');
            $table->decimal('amount', 20, 6)->default(0);
            $table->decimal('debit_amount_currency', 20, 6)->nullable();
            $table->decimal('credit_amount_currency', 20, 6)->nullable();
            $table->string('currency_code', 3)->nullable();
            $table->date('max_date');     // the date the settlement became effective
            $table->unsignedBigInteger('full_reconcile_odoo_id')->nullable();
            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['company_id', 'max_date']);
            $table->index('debit_move_line_odoo_id');
            $table->index('credit_move_line_odoo_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('accounting_reconciliations');
        Schema::dropIfExists('accounting_entry_lines');
        Schema::dropIfExists('accounting_entries');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('invoice_items');
        Schema::dropIfExists('invoices');
        Schema::dropIfExists('accounting_accounts');
        Schema::dropIfExists('journals');
    }
};
