<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Units of measure, and which unit each document line was written in.
 *
 * Until now the mirror carried one unit per *product* — `products.uom_name`, a label copied from
 * the product's default `uom_id` — and every quantity metric decided whether it was adding
 * comparable things by counting distinct values of that label. Odoo does not work that way: the
 * unit lives on the line (`sale.order.line.product_uom_id`), so the same product can be sold in
 * Units on one line and in Dozens on the next. Both lines carry the product's single label, the
 * distinct count comes back as one, and twelve plus one is reported as thirteen of something.
 *
 * Two things are added here:
 *
 *  - `units_of_measure` — Odoo's `uom.uom`, with the two fields that make a conversion possible:
 *    the category (units are comparable only inside one) and the factor (how many of this unit
 *    make one of the category's reference unit). `reference_name` is derived, not read: a
 *    post-sync pass fills it with the name of the factor-1 unit in the same category, so a
 *    converted figure can say what it is now counted in without a second join.
 *
 *  - `uom_id` / `uom_odoo_id` on every line table that carries a quantity, and on `products` for
 *    its default unit, so the engine reads the line's own unit rather than its product's default.
 *    Stock quants are the exception by nature: Odoo holds them in the product's own unit, so the
 *    inventory metrics read the product's.
 *
 * Nothing here is written back to Odoo, and nothing in it is a rate the application invents:
 * the factor is Odoo's own, and a line whose unit is unknown keeps the honest "this mirror does
 * not know" path rather than being assumed to be in pieces.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units_of_measure', function (Blueprint $table) {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');                   // uom.uom id

            $table->string('name', 96);
            $table->unsignedBigInteger('category_odoo_id')->nullable();
            $table->string('category_name', 96)->nullable();

            // Odoo publishes the same ratio twice, and which of the two it holds exactly depends
            // on the unit's type: for a unit bigger than the reference the owner enters
            // `factor_inv` (a dozen is 12) and Odoo computes `factor` from it (0.083333…); for a
            // smaller one the owner enters `factor` (a gram is 1000 to the kilogram) and
            // `factor_inv` is the computed one. Both are stored as Odoo gave them, at this
            // column's precision, and the engine multiplies by `factor_inv` when there is one
            // precisely because dividing by a truncated 0.083333333333 is not twelve.
            $table->decimal('factor', 28, 12)->nullable();
            $table->decimal('factor_inv', 28, 12)->nullable();
            $table->decimal('rounding', 20, 6)->nullable();
            $table->string('uom_type', 16)->nullable();              // reference | bigger | smaller
            $table->string('reference_name', 96)->nullable();        // derived; see PostSyncPasses
            $table->boolean('active')->default(true);

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            $table->timestamp('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index(['odoo_connection_id', 'category_odoo_id']);
        });

        // Both the local key and the Odoo id, exactly as every other mirrored reference on these
        // tables: the FK is what analytics joins on, and the Odoo id is what repairs the link on
        // a later pass when the unit had not synced yet.
        foreach ([
            'sales_order_items' => 'product_odoo_id',
            'invoice_items' => 'product_odoo_id',
            'inventory_movements' => 'product_odoo_id',
            'purchase_order_items' => 'product_odoo_id',
            'products' => 'uom_name',
        ] as $factTable => $after) {
            Schema::table($factTable, function (Blueprint $table) use ($after): void {
                $table->foreignId('uom_id')->nullable()->after($after)
                    ->constrained('units_of_measure')->nullOnDelete();
                $table->unsignedBigInteger('uom_odoo_id')->nullable()->after('uom_id');
            });
        }
    }

    public function down(): void
    {
        foreach (['sales_order_items', 'invoice_items', 'inventory_movements', 'purchase_order_items', 'products'] as $factTable) {
            Schema::table($factTable, function (Blueprint $table): void {
                $table->dropConstrainedForeignId('uom_id');
                $table->dropColumn('uom_odoo_id');
            });
        }

        Schema::dropIfExists('units_of_measure');
    }
};
