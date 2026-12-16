<?php

declare(strict_types=1);

namespace App\Domain\Odoo\Contracts;

/**
 * A billing system that is not Odoo, for a company whose subscriptions are not in Odoo.
 *
 * §17 ends with a condition this platform has to be ready for: "If Odoo does not contain the
 * required subscription data, provide a future connector interface for authorized external
 * billing systems. Do not invent subscription records." Many companies run Odoo for accounting
 * and a billing platform for subscriptions, and on those databases every subscription probe in
 * `SubscriptionSource` correctly answers "nothing here" — the records exist, somewhere else.
 *
 * This is the seam for that somewhere else, and it is deliberately only a seam. No
 * implementation ships: `SubscriptionConnectors` holds none, the container binds none, and a
 * deployment with no connector configured reports that no source was discovered rather than
 * producing a figure. Writing an implementation means a credential, a host on the connection's
 * approved list, and the owner's authorisation — none of which this platform may assume.
 *
 * The shape mirrors `OdooProvider`: every method reads, there is no method that writes, and the
 * amounts come back as strings so that no money passes through a float on its way in.
 */
interface SubscriptionBillingProvider
{
    /**
     * The billing system's name, for the audit trail and the owner's screen.
     */
    public function name(): string;

    /**
     * Whether a credential for this provider is actually configured.
     *
     * A provider that is registered but not configured is not a source: the owner has named the
     * system without connecting it, and a metric built on it would be a figure with nothing
     * behind it.
     */
    public function isConfigured(): bool;

    /**
     * The plans this billing system offers.
     *
     * `billing_period_unit` and `billing_period_value` are read by
     * `App\Domain\Business\Subscriptions\BillingPeriod`, which normalises them the same way it
     * normalises Odoo's own two vocabularies.
     *
     * @return list<array{external_id:string, name:string, billing_period_unit:string, billing_period_value:int, currency:string, amount:string}>
     */
    public function plans(): array;

    /**
     * Subscriptions that changed since a point in time, one page at a time.
     *
     * The platform mirrors rather than queries live, for the same reason it mirrors Odoo: a
     * dashboard that asks a billing API per screen is a dashboard that is down when the API is.
     *
     * @return list<array{external_id:string, plan_external_id:?string, customer_external_id:?string, customer_name:?string, state:string, currency:string, recurring_amount:string, started_at:?string, renews_at:?string, ended_at:?string, cancelled_at:?string, trial_ends_at:?string}>
     */
    public function subscriptions(string $changedSince, int $offset = 0, int $limit = 200): array;

    /**
     * Prove the credential reads and nothing more, the way the Odoo connection test does.
     *
     * @return array{ok:bool, message:string}
     */
    public function testConnection(): array;
}
