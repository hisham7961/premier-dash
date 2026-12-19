<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V3 §35's "local approved planning assumptions" — the one cash figure nobody's records contain.
 *
 * Every other input to the cash flow statement is a document: an invoice with a residual, a
 * purchase order line not yet billed, a ledger entry repeated often enough to read as a cadence.
 * A planning assumption is none of those. It is an owner saying *"the loan instalment leaves on the
 * fifth"* about money no system has heard of yet, and §35 asks for it by name while also demanding
 * that actual, confirmed, expected and assumed cash be told apart. So it is stored here, in this
 * platform's own table, and published in the statement's assumed chain where it cannot touch a
 * figure headed closing cash.
 *
 * **Local.** No `odoo_connection_id`, no `odoo_id`, no `synced_at` — the three columns every mirror
 * table carries. Nothing here is written to Odoo and nothing here is ever inferred from it.
 *
 * ## The money is immutable; only the status moves
 *
 * There is no amend. An owner who wants a different figure withdraws the row and enters another,
 * and the reason is the same one that made `reorder_decisions` a log: an approval is an approval
 * *of a figure*. A mutable amount column would let Monday's approval of 2,000 quietly become
 * Thursday's approval of 12,000, with the approver's name still on it. Here the figure a person
 * approved is the figure in the row, permanently, and `status` is the only thing a later decision
 * changes.
 *
 * ## Only `approved` reaches the statement
 *
 * §35 says *approved* planning assumptions, and a proposal is not an assumption. A row sits at
 * `proposed` until somebody with the authority decides on it, and the statement counts nothing else
 * — though it does say how many proposals are waiting, because an owner who entered a plan and
 * cannot see it in the figures deserves to be told why rather than left to wonder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('cash_flow_assumptions', function (Blueprint $table): void {
            $table->id();

            // One company, as V3 §58 requires of every row: a plan that belonged to several would
            // be a figure in a statement nobody authorised.
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            // inflow | outflow. The amount is unsigned and this carries the sign, so a plan can
            // never be entered as a negative inflow that reads as money arriving.
            $table->string('direction', 8);

            // What the owner calls it: "Loan instalment", "Shareholder injection". It is published
            // in the statement's inputs, because §35 asks for the assumptions to be exposed and a
            // figure with no name is not exposed by being printed.
            $table->string('label', 120);

            $table->decimal('amount', 20, 6);
            $table->string('currency', 3);

            // The day it is expected. Never in the past: a plan about a day that has been and gone
            // is not a plan, and the statement has no bucket to put it in.
            $table->date('expected_on');

            $table->text('note')->nullable();

            // proposed | approved | rejected | withdrawn. A string rather than a Postgres enum,
            // because adding a value to an enum needs a migration that cannot run in a transaction;
            // the allowed values live in `CashFlowAssumption`, where a reader will look.
            $table->string('status', 16)->default('proposed');

            // Nullable so removing a user does not delete the plan they entered. An anonymous plan
            // is better than a vanished one.
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();

            $table->timestamps();

            // The read the statement makes: approved plans for these companies, in a date window.
            $table->index(['company_id', 'status', 'expected_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('cash_flow_assumptions');
    }
};
