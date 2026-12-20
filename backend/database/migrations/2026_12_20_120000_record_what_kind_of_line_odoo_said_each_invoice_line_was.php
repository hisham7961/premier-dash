<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What Odoo said each mirrored invoice line *is*.
 *
 * `invoice_items` is built from `account.move.line`, and that model carries more than the lines a
 * customer would recognise. Odoo's own answer to "which of these is a document line" is the domain
 * on `account.move.invoice_line_ids`, which in 19.0 reads:
 *
 *     [('display_type', 'in', ('product', 'line_section', 'line_subsection', 'line_note'))]
 *
 * Everything else on the move — `cogs`, `tax`, `discount`, `rounding`, `payment_term`, `epd` and
 * the three `non_deductible_*` kinds — is the ledger's half of the same document.
 *
 * The mirror had no way to record that distinction and so could not act on it. A `cogs` line
 * satisfies `product_id != false`, because Odoo copies the product and the quantity onto it to
 * record what was costed, and it was mirrored as though a second sale had happened. The money was
 * unaffected — a cost entry is two equal and opposite halves and vanishes from any total — and the
 * quantity was not, because both halves carry a *positive* quantity.
 *
 * So the column is Odoo's own word for the line, stored verbatim rather than reduced to a boolean.
 * Three reasons for verbatim:
 *
 *   - A boolean answers today's question and no later one. "Is this a down payment", "is this an
 *     early-payment discount", "why is this invoice's line count higher than its product count"
 *     are all answered by the value and none by a flag.
 *   - The vocabulary is Odoo's and it grows: 2 values through 15.0, 8 in 16.0, 9 in 17.0 and 18.0,
 *     13 in 19.0, and an Enterprise module may add more. A column that stores what arrived cannot
 *     be wrong about a value nobody here has seen yet.
 *   - A row that was mirrored before this column existed is distinguishable from one that arrived
 *     with no `display_type` at all only if "null" keeps meaning "not recorded". It does, and
 *     `premier:classify-invoice-lines` is what fills those in.
 *
 * Nullable, and deliberately: null means **this mirror does not know**, not "ordinary line". Odoo
 * 15.0 and earlier left `display_type` false on every line that was not a section or a note, and an
 * instance that does not serve the field at all leaves it absent. Readers treat null as commercial,
 * which is what it was before this column existed — the column narrows what is counted only where
 * Odoo actually said something.
 *
 * Nothing is deleted here and nothing is backfilled here. A migration runs unattended; deciding
 * that four hundred thousand existing rows are not sales is not something to do unattended, and
 * `premier:classify-invoice-lines --dry-run` is where that decision is made visible first.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('invoice_items') || Schema::hasColumn('invoice_items', 'display_type')) {
            return;
        }

        Schema::table('invoice_items', function (Blueprint $table): void {
            $table->string('display_type', 32)->nullable()->after('name');

            // Every reader that counts a quantity now asks "and is this a commercial line", so
            // the column is in the predicate of the largest aggregates in the application.
            $table->index(['company_id', 'display_type'], 'invoice_items_company_display_type_index');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('invoice_items') || ! Schema::hasColumn('invoice_items', 'display_type')) {
            return;
        }

        Schema::table('invoice_items', function (Blueprint $table): void {
            $table->dropIndex('invoice_items_company_display_type_index');
            $table->dropColumn('display_type');
        });
    }
};
