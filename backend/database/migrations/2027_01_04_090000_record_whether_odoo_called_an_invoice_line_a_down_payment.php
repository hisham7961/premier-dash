<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Whether Odoo calls this invoice line a down payment.
 *
 * §13's P1's last quantity limitation, recorded in the tracker's §9 since the correction landed and
 * stated there in these terms: *"Odoo writes a down payment as a `display_type = 'product'` line at
 * quantity 1.0, and it genuinely belongs to the document. Only `is_downpayment` tells it apart, and
 * this mirror does not request that field. One unit per down-payment invoice, on a service
 * product."*
 *
 * The line is **not** excluded from the mirror, and that decision stands. A down payment and the
 * deduction that cancels it on the final invoice are a pair, both belong to the document and to its
 * revenue, and dropping either half would make the invoice total wrong — which is a worse error than
 * the one being corrected. What is wrong is only that a down payment counts as **one unit of a
 * physical product** in a quantity metric, and the remedy is to know which lines they are so the
 * quantity measures can leave them out while the money measures keep them.
 *
 * ## Nullable, and the null is a third answer
 *
 * `null` means *this instance did not say*, which is not the same as `false`. The field is on
 * `account.move.line` from Odoo 17 and on the move before that, so an older instance answers
 * nothing — and a mirror that stored `false` for silence would claim to know that a line is an
 * ordinary sale when nobody said so. Every row written before this column existed is null too, for
 * the same reason and with the same meaning. `DownPaymentLines` in the Data Quality Center reports
 * how many there are rather than leaving the owner to infer it, which is the same arrangement
 * `display_type`'s own gap already has.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', function (Blueprint $table): void {
            $table->boolean('is_downpayment')->nullable()->after('display_type');

            // Partial, because the true rows are a handful against a table of millions and the
            // question every reader asks is "which of these are down payments".
            $table->index(['company_id', 'is_downpayment'], 'invoice_items_down_payment_index');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table): void {
            $table->dropIndex('invoice_items_down_payment_index');
            $table->dropColumn('is_downpayment');
        });
    }
};
