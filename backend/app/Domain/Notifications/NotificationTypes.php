<?php

declare(strict_types=1);

namespace App\Domain\Notifications;

use App\Domain\Access\Permissions;

/**
 * Every kind of alert the platform can raise.
 *
 * Each type declares the permission a person must hold to receive it, so a notification can
 * never tell someone a number their dashboard would refuse to show them. `configurable` marks
 * the types the owner can switch off; the rest are operational warnings about the platform
 * itself, which would be worse than useless if they could be silenced.
 */
final class NotificationTypes
{
    public const DAILY_SUMMARY = 'daily_summary';

    public const LARGE_ORDER = 'large_order';

    public const LARGE_PAYMENT = 'large_payment';

    public const OVERDUE_INVOICE = 'overdue_invoice';

    public const LOW_STOCK = 'low_stock';

    public const EXPIRING_STOCK = 'expiring_stock';

    public const TARGET_REACHED = 'target_reached';

    public const TARGET_AT_RISK = 'target_at_risk';

    public const SYNC_FAILING = 'sync_failing';

    public const ODOO_KEY_EXPIRING = 'odoo_key_expiring';

    public const ODOO_KEY_EXPIRED = 'odoo_key_expired';

    public const SECURITY_EVENT = 'security_event';

    /**
     * @return array<string, array{
     *     name: string, name_ar: string, permission: ?string, configurable: bool,
     *     thresholds: list<string>, description: string
     * }>
     */
    public static function catalogue(): array
    {
        return [
            self::DAILY_SUMMARY => [
                'name' => 'Daily summary',
                'name_ar' => 'الملخص اليومي',
                'permission' => Permissions::DASHBOARD_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'Yesterday\'s figures, once each morning.',
            ],
            self::LARGE_ORDER => [
                'name' => 'Large order confirmed',
                'name_ar' => 'طلب كبير مؤكد',
                'permission' => Permissions::SALES_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_amount', 'threshold_currency'],
                'description' => 'A sales order above the amount you set.',
            ],
            self::LARGE_PAYMENT => [
                'name' => 'Large payment received',
                'name_ar' => 'دفعة كبيرة مستلمة',
                'permission' => Permissions::FINANCE_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_amount', 'threshold_currency'],
                'description' => 'Money in, above the amount you set.',
            ],
            self::OVERDUE_INVOICE => [
                'name' => 'Invoice overdue',
                'name_ar' => 'فاتورة متأخرة',
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'configurable' => true,
                'thresholds' => ['threshold_amount', 'threshold_currency', 'threshold_days'],
                'description' => 'A customer invoice past its due date by the number of days you set.',
            ],
            self::LOW_STOCK => [
                'name' => 'Stock running low',
                'name_ar' => 'انخفاض المخزون',
                'permission' => Permissions::INVENTORY_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_qty'],
                'description' => 'A product has fallen to or below its low-stock rule.',
            ],
            self::EXPIRING_STOCK => [
                'name' => 'Stock expiring',
                'name_ar' => 'مخزون قارب على الانتهاء',
                'permission' => Permissions::INVENTORY_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A lot reaches its expiry date within the number of days you set.',
            ],
            self::TARGET_REACHED => [
                'name' => 'Target reached',
                'name_ar' => 'تحقق الهدف',
                'permission' => Permissions::TARGETS_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A sales target has been met.',
            ],
            self::TARGET_AT_RISK => [
                'name' => 'Target behind pace',
                'name_ar' => 'الهدف متأخر عن المسار',
                'permission' => Permissions::TARGETS_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A target is behind where an even run-rate would put it, with the period more than half gone.',
            ],
            self::SYNC_FAILING => [
                'name' => 'Synchronisation failing',
                'name_ar' => 'فشل المزامنة',
                'permission' => Permissions::ADMIN_VIEW_SYNC_HEALTH,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'Data has stopped arriving from Odoo. Figures on the dashboard are no longer current.',
            ],
            self::ODOO_KEY_EXPIRING => [
                'name' => 'Odoo API key expiring',
                'name_ar' => 'مفتاح أودو على وشك الانتهاء',
                'permission' => Permissions::ADMIN_MANAGE_ODOO,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'The key has 30, 14, 7 or 1 day left. When it lapses, every figure stops updating.',
            ],
            self::ODOO_KEY_EXPIRED => [
                'name' => 'Odoo API key expired',
                'name_ar' => 'انتهت صلاحية مفتاح أودو',
                'permission' => Permissions::ADMIN_MANAGE_ODOO,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'The key has lapsed and nothing is being read from Odoo.',
            ],
            self::SECURITY_EVENT => [
                'name' => 'Security event',
                'name_ar' => 'حدث أمني',
                'permission' => Permissions::ADMIN_VIEW_AUDIT_LOG,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'A sign-in from a new device, a locked account, or a change to who can see what.',
            ],
        ];
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::catalogue());
    }

    /** @return list<string> */
    public static function configurable(): array
    {
        return array_keys(array_filter(
            self::catalogue(),
            static fn (array $meta): bool => $meta['configurable'],
        ));
    }

    public static function permissionFor(string $type): ?string
    {
        return self::catalogue()[$type]['permission'] ?? null;
    }
}
