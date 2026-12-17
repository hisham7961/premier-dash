<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One stable key per billing cycle, so revenue can be cut by it — V3 §17.
 *
 * §17 asks for revenue by billing cycle. Grouping needs a key, and the two columns Odoo gives are a
 * count and a unit: "every 2 weeks" is `2` and `week`. Building the key in SQL would mean writing
 * `BillingPeriod::key()`'s rule a second time, in a second language, and it would be wrong for an
 * older database besides — `BillingPeriod` also *normalises* the vocabulary, turning Odoo 16's
 * `quarterly` into three months, and a `CASE` expression cannot do that.
 *
 * So the key is derived once, by the class that owns the definition, at the moment the plan is
 * mirrored. The same choice `units_of_measure.unit_group` makes, and for the same reason: a
 * grouping key that two schemes both feed is worth computing where the schemes are understood.
 *
 * Null when the database gave us no cycle, and null is not monthly. A plan whose cycle is unknown
 * groups under nothing, and the revenue on it is reported as revenue whose cycle is not recorded
 * rather than quietly filed under a cycle somebody guessed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            // 'month', '2_week', '3_month' — `BillingPeriod::key()`, which is also what §17's
            // "revenue by billing cycle" groups on.
            $table->string('billing_cycle_key', 24)->nullable()->after('billing_period_unit');
            $table->index('billing_cycle_key');
        });
    }

    public function down(): void
    {
        Schema::table('subscription_plans', function (Blueprint $table): void {
            $table->dropIndex(['billing_cycle_key']);
            $table->dropColumn('billing_cycle_key');
        });
    }
};
