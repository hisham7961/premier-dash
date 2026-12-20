<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Local budgets — V3 §37.
 *
 * §37 says "extend existing target management", and these tables are that extension rather than a
 * replacement: `sales_targets` stays exactly as it is, because a target and a budget are not the
 * same promise. A target is one number a salesperson is measured against; a budget is a plan laid
 * over a whole chart — what each category of spending is allowed and what each line of revenue is
 * expected to bring — and it is set for twelve months at a time, not for one.
 *
 * ## Two tables, because a plan and a period are different things
 *
 * §37 asks for "recurring monthly budgets and annual plans". A plan is the recurrence; the periods
 * it covers are the rows that get compared against actuals. Keeping them apart means an owner edits
 * one object and twelve comparisons move, and a single month can still be overridden — a January
 * marketing spend of twice the usual is a real plan, not a mistake to be smoothed away.
 *
 * ## Every row names exactly one company
 *
 * `company_id` is NOT NULL on both tables. A budget that spanned companies would be a figure with
 * no owner, and §58's "enforce structural company and connection isolation" is not satisfied by a
 * filter applied on the way out. Combining is a reading concern: the progress endpoint adds the
 * budgets of the companies in the reader's scope, in the reader's reporting currency, the same way
 * every other total in this platform is combined.
 *
 * ## Nothing here is accounting
 *
 * §37: "Keep management budgets separate from authoritative accounting records." These are Premier's
 * own tables. No mirror column, no `odoo_id`, no `removed_at` — there is nothing upstream for them
 * to be a copy of. Nothing is written to Odoo (§58), and no budget figure is ever added to a ledger
 * figure: the comparison publishes the two side by side and says which is which.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('budget_plans', function (Blueprint $table): void {
            $table->id();

            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('name', 190);

            // A metric id from `MetricRegistry`, narrowed to `BudgetMeasure::catalogue()`. Stored
            // as the id and not as a column of its own so that the figure a budget is compared
            // against is the same figure the explorer publishes under that name — one definition
            // of revenue, not two that can drift apart.
            $table->string('measure', 48);

            // A `BudgetScope` key: company, expense_category, revenue_category, brand,
            // product_category or business_activity. §37's list.
            $table->string('scope', 32);

            // The member within that scope. Never null: a company-wide plan carries the company's
            // own id here, exactly as the `company` dimension does, so the unique index below needs
            // no coalescing and Postgres cannot let two company-wide plans for the same year sit
            // side by side because NULLs compare as distinct.
            $table->string('member_key', 190);

            // What the member was called when the plan was written. A brand can be renamed or
            // removed upstream, and a budget whose heading becomes blank is a budget nobody can
            // read. The live label is preferred on display; this is the fallback and the record.
            $table->string('member_label', 190)->nullable();

            $table->unsignedSmallInteger('fiscal_year');

            // monthly | annual. A monthly plan repeats `amount` every month; an annual plan sets
            // the year's total and divides it. Which of the two was chosen is kept, because
            // "60,000 a year" and "5,000 a month" are the same arithmetic and different intentions,
            // and the generated months say which one an owner is editing.
            $table->string('cadence', 12);

            $table->decimal('amount', 20, 6);

            $table->string('currency_code', 3);

            // The share of the budget at which the alert fires. 100 means "tell me when it is
            // spent"; 80 means "tell me before". Per plan rather than global, because a payroll
            // budget that reaches 95% in month eleven is normal and a marketing one is not.
            $table->unsignedSmallInteger('alert_at_percent')->default(100);

            $table->text('note')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            // One plan per company, measure, scope member and year. Two would make "percentage
            // achievement" a question with two answers.
            $table->unique(['company_id', 'measure', 'scope', 'member_key', 'fiscal_year'], 'budget_plans_unique_subject');
            $table->index(['company_id', 'fiscal_year']);
        });

        Schema::create('budgets', function (Blueprint $table): void {
            $table->id();

            // Null for a one-off budget set for a single period. A plan's rows cascade with it, so
            // deleting an annual plan takes its twelve months with it rather than leaving orphans
            // that no screen can reach.
            $table->foreignId('budget_plan_id')->nullable()->constrained()->cascadeOnDelete();

            $table->foreignId('company_id')->constrained()->cascadeOnDelete();

            $table->string('measure', 48);
            $table->string('scope', 32);
            $table->string('member_key', 190);
            $table->string('member_label', 190)->nullable();

            // month | quarter | year, snapped to real boundaries on write. Stored as explicit
            // dates as well as a type, for the reason `TargetController` gives: a budget set for
            // March still describes March after the code's idea of "this month" has moved on.
            $table->string('period_type', 12);
            $table->date('period_start');
            $table->date('period_end');

            $table->decimal('amount', 20, 6);

            /*
             * What the plan last wrote here, for a row a plan wrote. Null for a one-off budget.
             *
             * This is how a regeneration tells its own work from an owner's. Without it the only
             * way to ask is to compare the month against what the plan says *now* — and when the
             * plan's own amount is what changed, that calls every month hand-edited and refuses to
             * update any of them, which is the bug this column exists to have never shipped. A
             * month is the owner's exactly when `amount` and this differ, which is a recorded fact
             * rather than a guess, and it stays true however many times the plan is edited.
             */
            $table->decimal('plan_amount', 20, 6)->nullable();

            $table->string('currency_code', 3);
            $table->unsignedSmallInteger('alert_at_percent')->default(100);

            $table->text('note')->nullable();

            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->unique(
                ['company_id', 'measure', 'scope', 'member_key', 'period_start', 'period_end'],
                'budgets_unique_subject',
            );
            $table->index(['company_id', 'period_start', 'period_end']);
            $table->index(['budget_plan_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('budgets');
        Schema::dropIfExists('budget_plans');
    }
};
