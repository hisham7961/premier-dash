<?php

declare(strict_types=1);

namespace App\Domain\Business\Subscriptions;

/**
 * Odoo's own subscription lifecycle, and the one judgement this platform makes about it.
 *
 * `sale.order.subscription_state` is a selection field, and the mirror stores its value verbatim —
 * `3_progress`, `6_churn` and the rest — because renaming a vendor's enum is how two systems come
 * to disagree about the same record. What that value *means for a figure* is a different question,
 * and it is the one this class answers.
 *
 * The leading digits are Odoo's, not an ordering of ours: Odoo numbers the values so its own views
 * sort them, and they are part of the stored string.
 *
 * ## The judgement, said out loud
 *
 * Monthly recurring revenue is the money a business is contracted to receive each month, and only
 * `3_progress` means "running and billing". Everything else is kept out of it, and each exclusion
 * is a decision rather than an oversight:
 *
 *   - `1_draft` is a quotation. Nobody has agreed to anything.
 *   - `2_renewal` is a renewal quotation — a *separate* order raised to extend an existing
 *     subscription. The subscription it renews is still running and still counted; counting the
 *     quotation as well would count the same revenue twice, once before it was agreed.
 *   - `4_paused` is a live contract that is not billing. It belongs in a count of subscriptions and
 *     not in a sum of monthly revenue, which is why `active_subscriptions` includes it and
 *     `recurring_revenue` does not.
 *   - `5_renewed` is an order whose successor now carries the revenue. Counting both double-counts.
 *   - `6_churn` has ended.
 *   - `7_upsell` is an upsell order against a running subscription. Odoo folds its amount into the
 *     parent's own `recurring_monthly`, so counting the upsell order too would count it twice.
 *
 * Which of these an owner would call churn, a renewal or a trial differs by how the business runs
 * its Odoo, and §17 is explicit that the source must be discovered rather than assumed. So the
 * value is mirrored as Odoo wrote it, the states are offered as a dimension the owner can cut by,
 * and the only rule fixed in code is the one a money figure cannot do without.
 */
final class SubscriptionState
{
    /** A quotation for a subscription that nobody has confirmed. */
    public const DRAFT = '1_draft';

    /** A renewal quotation raised against a running subscription. */
    public const RENEWAL_QUOTATION = '2_renewal';

    /** Running, and billing. */
    public const RUNNING = '3_progress';

    /** A live contract whose billing is suspended. */
    public const PAUSED = '4_paused';

    /** Superseded: a successor order now carries this revenue. */
    public const RENEWED = '5_renewed';

    /** Ended. */
    public const CHURNED = '6_churn';

    /** An upsell order against a running subscription, already in the parent's own figure. */
    public const UPSELL = '7_upsell';

    /** @var list<string> */
    public const ALL = [
        self::DRAFT,
        self::RENEWAL_QUOTATION,
        self::RUNNING,
        self::PAUSED,
        self::RENEWED,
        self::CHURNED,
        self::UPSELL,
    ];

    /**
     * The states a monthly recurring revenue figure is summed over.
     *
     * One state, for the reasons in this class's own note. Written as a list because the
     * SQL that reads it is a list, and because a deployment arguing for a second one should
     * be arguing with this constant rather than with an inlined string.
     *
     * @var list<string>
     */
    public const BILLING = [self::RUNNING];

    /**
     * The states a *count* of subscriptions is taken over: a live contract, billing or paused.
     *
     * Wider than `BILLING` on purpose. "How many subscriptions do we have" and "what do they pay
     * us each month" are different questions, and a paused contract is an honest yes to the first
     * and an honest no to the second.
     *
     * @var list<string>
     */
    public const LIVE = [self::RUNNING, self::PAUSED];

    /** @var array<string, array{en: string, ar: string}> */
    private const LABELS = [
        self::DRAFT => ['en' => 'Quotation', 'ar' => 'عرض سعر'],
        self::RENEWAL_QUOTATION => ['en' => 'Renewal quotation', 'ar' => 'عرض تجديد'],
        self::RUNNING => ['en' => 'Running', 'ar' => 'جارٍ'],
        self::PAUSED => ['en' => 'Paused', 'ar' => 'موقوف مؤقتاً'],
        self::RENEWED => ['en' => 'Renewed into a successor', 'ar' => 'جُدِّد إلى اشتراك لاحق'],
        self::CHURNED => ['en' => 'Ended', 'ar' => 'منتهٍ'],
        self::UPSELL => ['en' => 'Upsell', 'ar' => 'بيع إضافي'],
    ];

    public static function label(string $state): string
    {
        return self::LABELS[$state]['en'] ?? $state;
    }

    public static function labelAr(string $state): string
    {
        return self::LABELS[$state]['ar'] ?? $state;
    }
}
