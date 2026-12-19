<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A local classification of each company's own income accounts.
 *
 * The other half of §26's mapping, and the thing V3 §37 could not be finished without. §37 asks
 * for budgets by revenue category; §26 built the expense half of this a milestone earlier and left
 * income untouched, so a revenue-category budget had nothing to be measured against and was
 * declared and refused by name. This table is what removes the refusal.
 *
 * Everything in `expense_account_categories`'s own docblock applies here for the same reasons, and
 * is not repeated: the row is keyed on the local `accounting_account_id` and not on the account
 * code, because a code is unique inside one chart and nowhere else; `company_id` is stored
 * alongside because `CompanyScoped` filters on it and a scope that depends on a join is a scope a
 * later query forgets; `source` tells a discovered row from an administrator's own, so a sync can
 * correct the first without ever undoing the second.
 *
 * ## What Odoo classifies here, and what it does not
 *
 * Odoo gives income two account types: `income` and `income_other`. The second is "other income" —
 * the gain that is not trading revenue — and that one is discoverable. Everything that matters to
 * an owner asking where the revenue came from is `income`: product sales, services, rent,
 * commission and subscriptions are indistinguishable in the ledger, exactly as payroll and rent are
 * on the expense side, and only the chart's own structure says which is which.
 *
 * So this is a mapping and not a rule, it is never derived from an account's name, and it is never
 * written back to Odoo — §58 forbids writing to Odoo at all.
 *
 * ## Deliberately not merged with the expense table
 *
 * One `account_categories` table with a `kind` column was the obvious shape and the wrong one. The
 * two vocabularies are disjoint, the two permissions are different — payroll is a disclosure
 * boundary and no revenue category is — and a single table would make every expense query carry a
 * predicate whose only job is to keep income out of it. The join column is the same either way, so
 * nothing is gained by sharing the row.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('revenue_account_categories', function (Blueprint $table): void {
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

            // One classification per account, for §26's "avoid double counting": an account that
            // is both product sales and services is a question for the administrator, not a sum to
            // be taken twice.
            $table->unique(['company_id', 'accounting_account_id'], 'revenue_account_categories_unique');

            $table->index(['company_id', 'category']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('revenue_account_categories');
    }
};
