<?php

declare(strict_types=1);

namespace App\Domain\Sync\Mappers;

use App\Domain\Business\Subscriptions\BillingPeriod;
use App\Domain\Sync\Support\OdooValue;
use App\Domain\Sync\Support\ReferenceResolver;
use App\Models\OdooConnection;

/**
 * sale.subscription.plan -> subscription_plans.
 *
 * Master data, and small: a handful of rows that say how often each kind of subscription bills.
 * It syncs with the other masters so that an order pointing at a plan finds it already there.
 *
 * The model arrives with Odoo's enterprise `sale_subscription` module. A database without that
 * module does not have it, and this mapper never runs there: `SyncRunner` asks
 * `CapabilityDiscovery` first and reports the step skipped, with the model named, rather than
 * failing it. That is the whole reason §17 insists the source be discovered — the same codebase
 * has to be correct on a database that has subscriptions and on one that does not.
 *
 * Nothing here is normalised. The cycle is stored as Odoo wrote it, a count and a unit, because
 * restating it per month is arithmetic in one case and a calendar convention in another, and
 * `BillingPeriod` is where that distinction is kept and reported. A mapper that divided here
 * would throw the distinction away and leave a figure nobody could trace.
 */
final class SubscriptionPlanMapper extends BaseMapper
{
    public function model(): string
    {
        return 'sale.subscription.plan';
    }

    public function table(): string
    {
        return 'subscription_plans';
    }

    public function map(array $record, OdooConnection $connection, ReferenceResolver $resolver): ?array
    {
        $name = OdooValue::string($record['name'] ?? null);

        // A plan with no name is a plan nothing can be reported by. Skipped, and reported as a
        // mapping error rather than stored under a made-up label.
        if ($name === null) {
            return null;
        }

        $value = OdooValue::int($record['billing_period_value'] ?? null);
        $unit = OdooValue::string($record['billing_period_unit'] ?? null);

        return [
            ...$this->envelope($record, $connection),
            'name' => $name,
            // `int()` answers null for Odoo's `false`, so a plan whose cycle the database did not
            // give us stays unknown. `BillingPeriod::tryFrom` then returns null and the
            // subscription contributes to no recurring figure, which is the honest outcome.
            'billing_period_value' => $value,
            'billing_period_unit' => $unit,
            // Derived once, here, by the class that owns the arithmetic — see the migration. Null
            // when the cycle could not be read, which keeps a plan of unknown cycle out of every
            // grouping by cycle instead of filing it under a guess.
            'billing_cycle_key' => BillingPeriod::tryFrom($unit, $value)?->key(),
            'auto_close_limit' => OdooValue::int($record['auto_close_limit'] ?? null),
            'user_closable' => array_key_exists('user_closable', $record)
                ? OdooValue::bool($record['user_closable'], false)
                : null,
            'active' => OdooValue::bool($record['active'] ?? true, true),
        ];
    }
}
