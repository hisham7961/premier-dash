<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the subscription probe found, kept where a screen can read it — V3 §17.
 *
 * `SubscriptionSource` works the answer out from the capability rows, and those rows are Odoo's
 * own field metadata: knowing which of them means "this database has subscriptions" is Odoo
 * knowledge, and it belongs to the Odoo layer. A dashboard must not go through that layer to find
 * out — `LayeringTest`'s third rule says a screen reads the mirror and only the mirror reads Odoo,
 * and it is right, because a screen that reaches into the integration inherits its latency and
 * its outages.
 *
 * So the probe records its conclusion here, next to `server_series` and for the same reason: a
 * fact this platform *read*, with the time it read it, rather than one it recomputes under every
 * request. Null means nobody has asked yet, which is a different answer from "asked, and there
 * are none", and the two must not be allowed to collapse into each other.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            // 'discovered', 'absent', 'not_readable'. Null is 'not_probed'.
            $table->string('subscription_state', 24)->nullable()->after('server_major');

            // Which of Odoo's three shapes, or the external connector. Null when there is none.
            $table->string('subscription_shape', 48)->nullable()->after('subscription_state');

            $table->timestampTz('subscription_probed_at')->nullable()->after('subscription_shape');
        });
    }

    public function down(): void
    {
        Schema::table('odoo_connections', function (Blueprint $table): void {
            $table->dropColumn(['subscription_state', 'subscription_shape', 'subscription_probed_at']);
        });
    }
};
