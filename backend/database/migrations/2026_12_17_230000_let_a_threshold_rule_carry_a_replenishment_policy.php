<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The replenishment policy V3 §34 asks to be configurable, on the rule table that already exists.
 *
 * §34: "Allow configurable: service level targets; safety stock method; minimum coverage days;
 * maximum coverage days; review frequency; supplier lead times; purchase budgets; packaging
 * multiples." Every one of those is a setting that belongs to a company, or to a brand, or to one
 * product, or to one supplier — which is exactly the shape `inventory_thresholds` already is. It
 * carries `company_id`, `product_id`, `product_brand_id`, `warehouse_id`, a priority and an active
 * flag, and an admin screen that writes them.
 *
 * So this extends that table rather than standing a second one beside it. A second table would
 * duplicate the scope columns, the precedence rule, the company condition on every read, and the
 * authorisation in `ThresholdController::authoriseScope()` — four chances to let the two disagree
 * about which company a rule belongs to, which is the one thing V3 §4 says must never be in doubt.
 *
 * ## Every column is nullable with no default
 *
 * A row that exists today says one thing: warn me below this quantity, and this many days before
 * expiry. It must go on saying exactly that and nothing about replenishment. A column with a
 * default would make every existing row assert a service level its author never chose, and then
 * "nobody configured this" and "somebody configured it to the default" would be the same state in
 * the database and indistinguishable on the screen.
 *
 * Null means the rule is silent on that field, so resolution falls through to the next rule below
 * it, and the fallbacks live in the resolver where each one can be labelled as a default rather
 * than presented as a choice. §34 asks for a calculation explanation with every figure; an
 * explanation that cannot tell a default from a decision is not one.
 *
 * ## Why a supplier scope
 *
 * A lead time is a property of a supplier, not of a product. One wholesaler against four hundred
 * products should be entered once, and `supplier_id` is a local `partners.id` rather than an Odoo
 * partner id so that two connected servers cannot have their partner 42 mean each other's
 * supplier — the same collision §5 exists to prevent.
 *
 * A supplier row carries what a supplier constrains: the wait, a minimum order, an order multiple,
 * a budget. It deliberately does not carry a service level or coverage days, which are decisions
 * about a product's own risk and are read from the product chain.
 *
 * ## What is not here
 *
 * No reorder point, no safety stock quantity, no recommended quantity. Those are derived from a
 * policy, a measured demand and a measured lead time, and storing a derived figure would let it
 * survive the inputs that produced it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventory_thresholds', function (Blueprint $table): void {
            // A supplier's own rule. Nullable like every other scope column: most rules name none.
            $table->foreignId('supplier_id')->nullable()->after('product_brand_id')
                ->constrained('partners')->cascadeOnDelete();

            // The share of replenishment cycles that should not run out, e.g. 0.9500. Stored to
            // four places because a safety stock is read off a z table keyed by this exact string.
            $table->decimal('service_level', 5, 4)->nullable();

            // 'measured' — z times the measured spread of demand and of the wait.
            // 'coverage_days' — a flat number of days of demand, named in safety_stock_days.
            // 'none' — no safety stock, by choice rather than for want of evidence.
            $table->string('safety_stock_method', 24)->nullable();
            $table->unsignedSmallInteger('safety_stock_days')->nullable();

            // Coverage bounds, in days of forecast demand. A recommendation is never below the
            // minimum and never above the maximum, which is what stops one quiet month from
            // ordering a year's stock.
            $table->unsignedSmallInteger('min_coverage_days')->nullable();
            $table->unsignedSmallInteger('max_coverage_days')->nullable();

            // Days between readings of the reorder list. Demand accrues over them too, so the
            // reorder point has to cover the wait plus this.
            $table->unsignedSmallInteger('review_days')->nullable();

            // A wait entered by the owner. Used only where none can be measured: what a supplier
            // does outranks what anybody says it does.
            $table->decimal('lead_time_days', 8, 2)->nullable();

            // Packaging. An order is rounded up to a multiple and never placed below the minimum.
            $table->decimal('minimum_order_qty', 20, 6)->nullable();
            $table->decimal('order_multiple', 20, 6)->nullable();

            // A cap on what a run of recommendations may propose spending, in the company's own
            // currency. Meaningful for a company or a supplier; meaningless for one product, and
            // refused there.
            $table->decimal('purchase_budget', 20, 6)->nullable();

            $table->index(['supplier_id', 'company_id']);

            // A rule may now be written to say only "order in boxes of twelve" and nothing about
            // low stock. The column defaulted to nought, and nought is a threshold a product can
            // cross, so a policy row would have quietly joined the low-stock list the day the
            // shelf emptied. Nullable with no default, and the queries that read it already
            // coalesce across the three widths and treat a null as "this width is silent", which
            // is exactly what a policy-only row means.
            $table->decimal('low_stock_qty', 20, 6)->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('inventory_thresholds', function (Blueprint $table): void {
            $table->decimal('low_stock_qty', 20, 6)->default(0)->change();
            $table->dropIndex(['supplier_id', 'company_id']);
            $table->dropForeign(['supplier_id']);
            $table->dropColumn([
                'supplier_id',
                'service_level',
                'safety_stock_method',
                'safety_stock_days',
                'min_coverage_days',
                'max_coverage_days',
                'review_days',
                'lead_time_days',
                'minimum_order_qty',
                'order_multiple',
                'purchase_budget',
            ]);
        });
    }
};
