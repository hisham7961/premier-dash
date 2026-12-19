<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * V3 §34's local approval, rejection and notes — as a log, not as a flag.
 *
 * §34: *"Support local recommendation approval, rejection, notes, and export. Never create purchase
 * orders inside Odoo. Do not mark a recommendation as ordered without evidence or an explicit local
 * status."* Two things follow from that sentence, and this table is both of them.
 *
 * **Local.** Nothing here is mirrored, nothing here is written to Odoo, and no row here is ever
 * inferred from one. A purchase order appearing in Odoo tomorrow does not mark anything as ordered:
 * somebody says so, through this table, and their name and the minute are on the row. The mirror
 * tables all carry `odoo_connection_id` and `odoo_id` and a `synced_at`; this one carries none of
 * them, which is the structural statement that it is this platform's own.
 *
 * **A log.** A decision is about a figure, and the figure moves. An owner who approved 200 units on
 * Monday has not approved the 240 that Thursday's forecast asks for, and a single mutable row would
 * quietly convert the one into the other. So each decision is its own row, with the quantity, the
 * reorder point, the risk and the cost it was taken against recorded beside it, and the current
 * decision for a product is simply the latest row. The history is then an audit trail for free —
 * who approved what, when, and against which figure — which is the thing an owner actually wants
 * when a delivery turns out to be wrong.
 *
 * ## No unique key on company and product
 *
 * Deliberate, and the reason is the paragraph above: a second decision about the same product does
 * not replace the first, it follows it. Reads take the latest by `decided_at`, then by `id` for two
 * in the same second.
 *
 * ## The quantity is nullable
 *
 * A decision can be taken against a recommendation that refused to publish a quantity — *"this
 * product is not assessable; I am buying 500 anyway"* is a legitimate thing for an owner to record,
 * and it is more honest stored as a decision with no suggested quantity behind it than as one with
 * a figure invented to fill the column.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reorder_decisions', function (Blueprint $table): void {
            $table->id();

            // Scoped like everything else: a decision belongs to one company, and V3 §58 forbids a
            // row that could belong to several. Cascading, because a company removed from the
            // platform takes its own purchasing decisions with it.
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();
            $table->foreignId('product_id')->constrained('products')->cascadeOnDelete();

            // approved | rejected | ordered | cleared. Not an enum type, because adding a status to
            // a Postgres enum needs a migration that cannot run inside a transaction, and the
            // allowed values are asserted in `ReorderDecision` where a reader will look for them.
            $table->string('status', 16);

            $table->text('note')->nullable();

            // The owner's own reference for an order they placed elsewhere — a PO number from their
            // purchasing system. Evidence in §34's sense, and optional: the explicit local status is
            // itself what §34 accepts, and demanding a reference would push people to invent one.
            $table->string('reference', 64)->nullable();

            // What the recommendation said at the moment this was decided. Null where it said
            // nothing: a product the engine refused can still be decided about.
            $table->decimal('quantity', 20, 6)->nullable();
            $table->decimal('reorder_point', 20, 6)->nullable();
            $table->decimal('cost', 20, 6)->nullable();
            $table->string('cost_currency', 3)->nullable();
            $table->string('risk', 24)->nullable();

            // Nullable so that removing a user does not erase the decision they took. An unnamed
            // decision is worse than an anonymous one only if the row disappears with the name.
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at');

            $table->timestamps();

            // The read this table exists for: the latest decision per product, per company.
            $table->index(['company_id', 'product_id', 'decided_at']);
            // And the second one: what was decided lately, across a company.
            $table->index(['company_id', 'decided_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reorder_decisions');
    }
};
