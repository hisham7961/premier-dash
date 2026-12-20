<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Somewhere to put the subscriptions the probe found — V3 §17.
 *
 * The probe answered the question §17 opens with: which shape, if any, does this database record
 * subscriptions in. For Odoo 17 and newer the answer is that there is no subscription record —
 * a subscription is a `sale.order` that says it is one, through `is_subscription`, and points at
 * a `sale.subscription.plan` for its billing cycle. So the mirror needs no subscriptions table:
 * it needs the fields on the orders it already holds, and the plans they point at.
 *
 * Two things are deliberate here.
 *
 * **`is_subscription` is nullable, and null is not false.** A database without the enterprise
 * subscription module does not have the field, and a mirror that recorded "false" for an order it
 * never asked about would be stating a fact it does not have. Null means not read — because the
 * module is absent, or because this row was mirrored before this release — and every figure built
 * on these columns has to treat it that way. "Never treat missing data as zero" (§58) is the same
 * rule one column down.
 *
 * **The plans are their own table, keyed by connection and not by company.** A plan is master data
 * on the Odoo database, shared by every company in it, exactly as currencies and units are; the
 * company is on the order, which is where company isolation is enforced. Keeping the plan separate
 * rather than denormalising its cycle onto each order is what makes "revenue by plan" a dimension
 * and not a string comparison, and it is the only place `BillingPeriod` can read a billing cycle
 * from on this shape.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_plans', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('odoo_id');

            $table->string('name');

            // How often a plan bills, in Odoo 17-and-newer's own vocabulary: a count and a unit
            // ('week', 'month', 'year'). Stored as Odoo wrote them rather than normalised to
            // months here, because `BillingPeriod` is where that conversion lives and it records
            // which cycles restate exactly and which rest on a calendar convention.
            $table->unsignedInteger('billing_period_value')->nullable();
            $table->string('billing_period_unit', 16)->nullable();

            // After how many unpaid invoices Odoo closes the subscription by itself, and whether
            // the customer may close it from the portal. Both are the plan's churn settings, and
            // §17 asks for churn to be read rather than assumed.
            $table->unsignedInteger('auto_close_limit')->nullable();
            $table->boolean('user_closable')->nullable();

            $table->boolean('active')->default(true);

            $table->timestamp('odoo_write_date')->nullable();
            $table->timestamp('synced_at')->nullable();
            // Odoo may stop having a plan, and incremental reads can never see a deletion.
            $table->timestampTz('removed_at')->nullable();
            $table->timestamps();

            $table->unique(['odoo_connection_id', 'odoo_id']);
            $table->index('name');
            $table->index('removed_at');
        });

        Schema::table('sales_orders', function (Blueprint $table): void {
            // Null is "not read": the module is absent, or this row predates the mirror asking.
            $table->boolean('is_subscription')->nullable()->after('delivery_status');

            // Odoo's own lifecycle: 1_draft, 2_renewal, 3_progress, 4_paused, 5_renewed,
            // 6_churn, 7_upsell. Stored verbatim — the selection keys differ between releases
            // and a mirror that renamed them would be guessing on the owner's behalf.
            $table->string('subscription_state', 24)->nullable()->after('is_subscription');

            $table->foreignId('subscription_plan_id')->nullable()->after('subscription_state')
                ->constrained('subscription_plans')->nullOnDelete();
            $table->unsignedBigInteger('subscription_plan_odoo_id')->nullable()->after('subscription_plan_id');
            $table->string('subscription_plan_name')->nullable()->after('subscription_plan_odoo_id');

            // Odoo's own monthly figure for this subscription, in the order's own currency
            // (`currency_code`), not the company's. Read rather than derived wherever the
            // database offers it; where it does not, the plan's cycle is what MRR is built from.
            $table->decimal('recurring_monthly', 20, 6)->nullable()->after('subscription_plan_name');

            $table->date('next_invoice_date')->nullable()->after('recurring_monthly');
            $table->date('subscription_start_date')->nullable()->after('next_invoice_date');
            $table->date('subscription_end_date')->nullable()->after('subscription_start_date');
            // When this customer's *first* contract began, which is what a cohort is cut on.
            $table->date('first_contract_date')->nullable()->after('subscription_end_date');
        });

        /*
         * Partial indexes, because almost no order is a subscription.
         *
         * On a trading company's database every row here has `is_subscription` null or false, and
         * a full composite index over all of them would be paid for by every write to the largest
         * table in the mirror in exchange for nothing. `WHERE is_subscription` indexes the rows a
         * subscription figure actually reads — and, on a database without the module, indexes
         * nothing at all.
         */
        DB::statement('CREATE INDEX IF NOT EXISTS sales_orders_subscription_index ON sales_orders (company_id, subscription_state, next_invoice_date) WHERE is_subscription');
        DB::statement('CREATE INDEX IF NOT EXISTS sales_orders_subscription_plan_index ON sales_orders (subscription_plan_id, company_id) WHERE is_subscription');

        /*
         * Read the orders again, once, on the accounts that are known to have subscriptions.
         *
         * Incremental synchronisation reads by `write_date`, so an order that has not changed
         * since this release will never be read again and its new columns would stay null
         * forever — a permanent "not known" that looks exactly like a database without the
         * module. Clearing the cursor for this one step is bookkeeping: nothing is deleted,
         * nothing is issued to Odoo here, and the next run of the step re-reads `sale.order` and
         * upserts over what is already held.
         *
         * Narrow on purpose. Only the `sales_orders` step, and only on a connection the probe has
         * already recorded as carrying the shape this release learned to read. An account with no
         * subscriptions, or one nobody has probed, is left exactly as it was.
         */
        if (Schema::hasTable('sync_checkpoints') && Schema::hasTable('odoo_connections')) {
            DB::table('sync_checkpoints')
                ->where('step_key', 'sales_orders')
                ->whereIn('odoo_connection_id', DB::table('odoo_connections')
                    ->where('subscription_state', 'discovered')
                    ->where('subscription_shape', 'sale_order_subscription')
                    ->select('id'))
                ->update([
                    'cursor_write_date' => null,
                    'backfill_complete' => false,
                    'full_import_completed_at' => null,
                    'full_import_provider' => null,
                    'full_import_mode' => null,
                ]);
        }
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS sales_orders_subscription_plan_index');
        DB::statement('DROP INDEX IF EXISTS sales_orders_subscription_index');

        Schema::table('sales_orders', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('subscription_plan_id');
            $table->dropColumn([
                'is_subscription', 'subscription_state', 'subscription_plan_odoo_id',
                'subscription_plan_name', 'recurring_monthly', 'next_invoice_date',
                'subscription_start_date', 'subscription_end_date', 'first_contract_date',
            ]);
        });

        Schema::dropIfExists('subscription_plans');
    }
};
