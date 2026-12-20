<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A record of what this platform has *seen*, so recurring revenue can be compared over time.
 *
 * V3 §17 asks for expansion, contraction, churned recurring revenue, revenue churn, net and gross
 * revenue retention and cohort retention. Every one of those is a comparison of a subscription's
 * worth at two moments, and Odoo gives this mirror exactly one: `recurring_monthly` as it stands
 * now. `sale.order` keeps no amount history, `mail.tracking.value` is not in the read allowlist and
 * would not carry it reliably anyway, and there is no report that answers "what was this contract
 * worth in March".
 *
 * So the history is not fetched. It is **observed**: each sync records what each subscription is
 * worth today, and a comparison is possible only between two days this platform actually looked.
 * Three properties follow, and all three are deliberate:
 *
 * 1. **Nothing is backfilled.** A contract that began in 2024 and was first seen in 2026 has one
 *    observation, dated 2026. Writing an observation dated 2024 from `subscription_start_date`
 *    would be inventing a measurement — the amount may have changed five times since — and §58
 *    forbids fabricating a financial result.
 *
 * 2. **Observation is recorded separately from the data.** `subscription_observation_runs` holds
 *    one row per connection per day the observer ran, whether or not it found a subscription.
 *    Without it, "no change recorded in April" and "nobody looked in April" are the same absence,
 *    and the first is an answer while the second is a gap.
 *
 * 3. **Only changes are stored.** A row is written when a subscription's measurable state differs
 *    from the last one recorded for it, plus one on the first sighting. A thousand subscriptions
 *    observed daily for a year is a thousand rows plus whatever actually changed, not 365,000.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('subscription_observations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->cascadeOnDelete();

            // The company the subscription belongs to, carried on the observation rather than
            // reached through the order, because every figure built on these rows is scoped by
            // company and a join to get there would be a scope this table could not enforce.
            $table->foreignId('company_id')->constrained('companies')->cascadeOnDelete();

            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('order_odoo_id');

            // The business-local day this platform looked, not the day Odoo changed anything.
            $table->date('observed_on');

            $table->string('subscription_state', 24)->nullable();
            $table->decimal('recurring_monthly', 20, 6)->nullable();
            $table->string('currency_code', 8)->nullable();
            $table->unsignedBigInteger('subscription_plan_odoo_id')->nullable();
            $table->string('billing_cycle_key', 24)->nullable();

            // The buyer, so customer churn and retention need no join to a table whose rows can
            // be removed from under them.
            $table->unsignedBigInteger('commercial_partner_odoo_id')->nullable();

            // Odoo's own last-written timestamp at the moment of the observation. A change this
            // platform recorded against an unchanged `write_date` is this platform's own doing —
            // a mapper fix, a re-read — and not a change in the business.
            $table->timestampTz('odoo_write_date')->nullable();

            // Whether this is the first time this subscription was ever seen. A first sighting is
            // not a new subscription: the contract may be years old. Every figure that counts
            // "new" has to be able to tell the two apart.
            $table->boolean('first_sighting')->default(false);

            $table->timestampTz('created_at')->nullable();

            // One observation per subscription per day. A second sync on the same day updates the
            // day's row rather than adding to it, so a day is one measurement however often the
            // platform ran.
            $table->unique(['sales_order_id', 'observed_on']);
            $table->index(['company_id', 'observed_on']);
            $table->index(['odoo_connection_id', 'observed_on']);
            $table->index(['commercial_partner_odoo_id', 'observed_on']);
        });

        Schema::create('subscription_observation_runs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('odoo_connection_id')->constrained('odoo_connections')->cascadeOnDelete();
            $table->date('observed_on');

            // How many subscriptions were in scope that day, and how many of them changed. Nought
            // seen is a valid observation: it is how "this account has no subscriptions" is
            // distinguished from "nobody asked".
            $table->unsignedInteger('subscriptions_seen')->default(0);
            $table->unsignedInteger('observations_written')->default(0);
            $table->timestampTz('ran_at')->nullable();

            $table->unique(['odoo_connection_id', 'observed_on']);
        });

        Schema::table('odoo_connections', function (Blueprint $table): void {
            // The first day this platform observed subscriptions on this connection. Published as
            // the coverage boundary: before it, no question about change has an answer, and the
            // engine says so rather than answering from one end of the range.
            $table->date('subscription_history_from')->nullable()->after('subscription_shape');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('subscription_observations');
        Schema::dropIfExists('subscription_observation_runs');

        if (Schema::hasColumn('odoo_connections', 'subscription_history_from')) {
            Schema::table('odoo_connections', function (Blueprint $table): void {
                $table->dropColumn('subscription_history_from');
            });
        }
    }
};
