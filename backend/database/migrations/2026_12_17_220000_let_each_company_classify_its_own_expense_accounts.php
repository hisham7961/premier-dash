<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A local classification of each company's own expense accounts.
 *
 * V3 §26: "Allow customizable mappings based on actual chart of accounts and analytic
 * classifications. Do not hardcode account numbers across companies." The reason is simple — 6100
 * is rent in one company's chart and a vehicle lease in another's, and nothing in Odoo says which.
 * Odoo classifies cost of revenue and depreciation with account types of their own, and everything
 * else in the expense group is just `expense`.
 *
 * So the mapping is local: Premier's own, per company, applied by an administrator to a chart
 * Premier only reads. It is deliberately NOT written back to Odoo — §58 forbids writing to Odoo at
 * all — and it is not derived from account names, because matching "salary" or "رواتب" in a
 * free-text field would be a confident wrong answer in a bilingual chart.
 *
 * ## Why the row is keyed on the account and not the code
 *
 * `accounting_account_id` is the local primary key of the mirrored account, which already carries
 * `(odoo_connection_id, odoo_id)` as its composite unique. Keying on the code instead would
 * reintroduce exactly the collision V3 §4 and §5 exist to prevent: a code is unique within one
 * company's chart and nowhere else, and two connected accounts share codes as a matter of course.
 *
 * `company_id` is stored alongside even though the account implies it. It is what `CompanyScoped`
 * filters on, so without it every read of this table would need a join to be scoped at all — and a
 * scope that depends on a join is a scope that a future query forgets.
 *
 * ## Why `source` exists
 *
 * Two rows can say "this account is depreciation": one because Odoo's account type says so, one
 * because an administrator said so. The first should update itself when the chart changes; the
 * second must not be overwritten by a sync. `source` is what tells them apart, and
 * `assigned_by_user_id` is who to ask about a surprising one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_account_categories', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('accounting_account_id')->constrained('accounting_accounts')->cascadeOnDelete();

            $table->string('category', 48);

            // 'discovered' — from Odoo's own account type. 'manual' — an administrator's choice,
            // which a sync must never overwrite.
            $table->string('source', 16)->default('manual');

            $table->foreignId('assigned_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('note')->nullable();

            $table->timestamps();

            // One classification per account. An account that is both payroll and rent is a
            // question for the administrator, not a sum to be taken twice — §26's
            // "avoid double counting an expense represented by several related records".
            $table->unique(['company_id', 'accounting_account_id'], 'expense_account_categories_unique');

            $table->index(['company_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_account_categories');
    }
};
