<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Models\Concerns\MirrorsOdoo;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Mirror of sale.subscription.plan — the thing that says how often a subscription bills.
 *
 * On the shape Odoo 17 and newer use, the subscription itself is a `sale.order` and carries no
 * cycle of its own: the cycle is here, as a count and a unit ("every 1 month", "every 2 weeks").
 * Monthly recurring revenue is an amount restated per month, so without this row there is no MRR
 * — which is why the plans sync with the masters, ahead of the orders that point at them.
 *
 * `period()` hands the two columns to `BillingPeriod`, which is where the arithmetic and its
 * honesty live: a yearly plan restates into months exactly, a fortnightly one only by a calendar
 * convention, and `BillingPeriod` says which of the two any given figure rests on. A plan whose
 * cycle this database did not give us answers null, and null is not monthly — a subscription
 * whose cycle is unknown contributes nothing to MRR rather than contributing a guess.
 *
 * No company column, deliberately. A plan is configuration on the Odoo database, shared by every
 * company in it, as currencies and units of measure are; the company lives on the order, which is
 * where company isolation is enforced and where every subscription figure is scoped.
 */
class SubscriptionPlan extends Model
{
    use HasFactory, MirrorsOdoo;

    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'billing_period_value' => 'integer',
            'auto_close_limit' => 'integer',
            'user_closable' => 'boolean',
            'active' => 'boolean',
            'odoo_write_date' => 'datetime',
            'synced_at' => 'datetime',
            'removed_at' => 'datetime',
        ];
    }

    /**
     * How often this plan bills, or null when the database did not say.
     */
    public function period(): ?BillingPeriod
    {
        return BillingPeriod::tryFrom($this->billing_period_unit, $this->billing_period_value);
    }
}
