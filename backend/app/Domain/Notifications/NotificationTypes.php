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

    public const EXECUTIVE_BRIEF = 'executive_brief';

    public const LARGE_ORDER = 'large_order';

    public const LARGE_PAYMENT = 'large_payment';

    public const OVERDUE_INVOICE = 'overdue_invoice';

    public const LOW_STOCK = 'low_stock';

    public const EXPIRING_STOCK = 'expiring_stock';

    public const TARGET_REACHED = 'target_reached';

    public const TARGET_AT_RISK = 'target_at_risk';

    /** V3 §37's "overspending alerts". */
    public const BUDGET_OVERSPENT = 'budget_overspent';

    public const SYNC_FAILING = 'sync_failing';

    /** V4 §21 R21.10: a risk's statutory deadline is approaching, or has passed. */
    public const LEGAL_DEADLINE_APPROACHING = 'legal_deadline_approaching';

    public const PRODUCT_PAPER_EXPIRING = 'product_paper_expiring';

    /** The daily checks on the books found something the run before them had not. */
    public const AUDIT_FINDINGS = 'audit_findings';

    /** A guardrail warned about an operation, held it for a person or refused it. */
    public const LEGAL_GUARDRAIL = 'legal_guardrail';

    public const ODOO_KEY_EXPIRING = 'odoo_key_expiring';

    public const ODOO_KEY_EXPIRED = 'odoo_key_expired';

    public const SECURITY_EVENT = 'security_event';

    /**
     * @return array<string, array{
     *     name: string, name_ar: string, permission: ?string, configurable: bool,
     *     thresholds: list<string>, description: string,
     *     push_body: string, push_body_ar: string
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
                'push_body' => 'Yesterday\'s figures are ready.',
                'push_body_ar' => 'ملخص الأمس جاهز.',
            ],
            self::EXECUTIVE_BRIEF => [
                'name' => 'Executive brief',
                'name_ar' => 'الموجز التنفيذي',
                'permission' => Permissions::DASHBOARD_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'What the Insights Center found, once each morning. Each check '
                    .'still answers to your own permissions and companies.',
                'push_body' => 'Your executive brief is ready.',
                'push_body_ar' => 'موجزك التنفيذي جاهز.',
            ],
            self::LARGE_ORDER => [
                'name' => 'Large order confirmed',
                'name_ar' => 'طلب كبير مؤكد',
                'permission' => Permissions::SALES_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_amount', 'threshold_currency'],
                'description' => 'A sales order above the amount you set.',
                'push_body' => 'A large order was confirmed.',
                'push_body_ar' => 'تم تأكيد طلب كبير.',
            ],
            self::LARGE_PAYMENT => [
                'name' => 'Large payment received',
                'name_ar' => 'دفعة كبيرة مستلمة',
                'permission' => Permissions::FINANCE_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_amount', 'threshold_currency'],
                'description' => 'Money in, above the amount you set.',
                'push_body' => 'A large payment was received.',
                'push_body_ar' => 'تم استلام دفعة كبيرة.',
            ],
            self::OVERDUE_INVOICE => [
                'name' => 'Invoice overdue',
                'name_ar' => 'فاتورة متأخرة',
                'permission' => Permissions::FINANCE_VIEW_RECEIVABLES,
                'configurable' => true,
                'thresholds' => ['threshold_amount', 'threshold_currency', 'threshold_days'],
                'description' => 'A customer invoice past its due date by the number of days you set.',
                'push_body' => 'An invoice has passed its due date.',
                'push_body_ar' => 'تجاوزت فاتورة تاريخ استحقاقها.',
            ],
            self::LOW_STOCK => [
                'name' => 'Stock running low',
                'name_ar' => 'انخفاض المخزون',
                'permission' => Permissions::INVENTORY_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_qty'],
                'description' => 'A product has fallen to or below its low-stock rule.',
                'push_body' => 'A product has fallen to its low-stock level.',
                'push_body_ar' => 'انخفض أحد المنتجات إلى حد التنبيه.',
            ],
            self::EXPIRING_STOCK => [
                'name' => 'Stock expiring',
                'name_ar' => 'مخزون قارب على الانتهاء',
                'permission' => Permissions::INVENTORY_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A lot reaches its expiry date within the number of days you set.',
                'push_body' => 'A lot is approaching its expiry date.',
                'push_body_ar' => 'اقتربت دفعة من تاريخ انتهائها.',
            ],
            self::LEGAL_DEADLINE_APPROACHING => [
                'name' => 'Compliance deadline',
                'name_ar' => 'موعد نظامي للامتثال',

                /*
                 * `legal.view` and nothing narrower. The alert says a deadline exists and when; it
                 * carries no figure and no party, so neither of the register's two narrower grants
                 * has anything to gate here — and requiring one of them would mean the reader most
                 * likely to act on a deadline is the one least likely to hear about it.
                 */
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A recorded risk or a date in a compliance register, such as a permit running out, falls within the number of days you set, or has passed.',

                /*
                 * What a lock screen says. §21 R21.10 asks by name that the penalty amount stay out
                 * of it, and the same reasoning keeps the risk's title and its counterparty out: a
                 * push leaves this platform's permissions behind entirely.
                 */
                'push_body' => 'A compliance deadline needs attention.',
                'push_body_ar' => 'موعد نظامي للامتثال يحتاج انتباهك.',
            ],
            self::PRODUCT_PAPER_EXPIRING => [
                'name' => 'Product document running out',
                'name_ar' => 'وثيقة منتج توشك على الانتهاء',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A registration, licence, certificate, safety review or appointment kept for a product runs out within the number of days you set, or has run out.',

                // Which product, which market and whose name is on it are read on the screen.
                'push_body' => 'A document kept for a product needs attention.',
                'push_body_ar' => 'وثيقة محفوظة لمنتج تحتاج انتباهك.',
            ],
            self::AUDIT_FINDINGS => [
                'name' => 'New audit findings',
                'name_ar' => 'نتائج تدقيق جديدة',

                // The page it opens costs this. What the notice counts is narrower still: only
                // findings of the checks its reader may read.
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'The daily checks on a company\'s books found something they had not found before. Only the checks your permissions open are counted.',
                'push_body' => 'The checks on the books found something new.',
                'push_body_ar' => 'وجدت فحوص الدفاتر ما لم تجده من قبل.',
            ],
            self::LEGAL_GUARDRAIL => [
                'name' => 'Guardrail notice',
                'name_ar' => 'تنبيه من الضوابط',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'An operation on this platform went ahead with a warning, is waiting for somebody to release it, or was refused.',
                'description_ar' => 'عملية على هذه المنصة مضت مع تنبيه، أو تنتظر من يأذن بها، أو رُفضت.',
                'push_body' => 'A guardrail has something for you to look at.',
                'push_body_ar' => 'لدى الضوابط ما يستحق نظرك.',
            ],
            self::TARGET_REACHED => [
                'name' => 'Target reached',
                'name_ar' => 'تحقق الهدف',
                'permission' => Permissions::TARGETS_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A sales target has been met.',
                'push_body' => 'A sales target has been met.',
                'push_body_ar' => 'تم تحقيق أحد أهداف المبيعات.',
            ],
            self::TARGET_AT_RISK => [
                'name' => 'Target behind pace',
                'name_ar' => 'الهدف متأخر عن المسار',
                'permission' => Permissions::TARGETS_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A target is behind where an even run-rate would put it, with the period more than half gone.',
                'push_body' => 'A sales target is behind pace.',
                'push_body_ar' => 'أحد أهداف المبيعات متأخر عن المسار.',
            ],
            self::BUDGET_OVERSPENT => [
                'name' => 'Budget spent',
                'name_ar' => 'استُنفدت الميزانية',
                'permission' => Permissions::TARGETS_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A spending budget has reached the share of itself its owner asked to be warned at. The warning share is set on the budget, so it is not configured here.',
                'push_body' => 'A spending budget has reached its warning share.',
                'push_body_ar' => 'بلغت إحدى ميزانيات الإنفاق حدّ التنبيه الخاص بها.',
            ],
            self::SYNC_FAILING => [
                'name' => 'Synchronisation failing',
                'name_ar' => 'فشل المزامنة',
                'permission' => Permissions::ADMIN_VIEW_SYNC_HEALTH,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'Data has stopped arriving from Odoo. Figures on the dashboard are no longer current.',
                'push_body' => 'Data has stopped arriving from Odoo.',
                'push_body_ar' => 'توقف وصول البيانات من أودو.',
            ],
            self::ODOO_KEY_EXPIRING => [
                'name' => 'Odoo API key expiring',
                'name_ar' => 'مفتاح أودو على وشك الانتهاء',
                'permission' => Permissions::ADMIN_MANAGE_ODOO,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'The key has 30, 14, 7 or 1 day left. When it lapses, every figure stops updating.',
                'push_body' => 'The Odoo API key is about to expire.',
                'push_body_ar' => 'مفتاح أودو على وشك الانتهاء.',
            ],
            self::ODOO_KEY_EXPIRED => [
                'name' => 'Odoo API key expired',
                'name_ar' => 'انتهت صلاحية مفتاح أودو',
                'permission' => Permissions::ADMIN_MANAGE_ODOO,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'The key has lapsed and nothing is being read from Odoo.',
                'push_body' => 'The Odoo API key has expired.',
                'push_body_ar' => 'انتهت صلاحية مفتاح أودو.',
            ],
            self::SECURITY_EVENT => [
                'name' => 'Security event',
                'name_ar' => 'حدث أمني',
                'permission' => Permissions::ADMIN_VIEW_AUDIT_LOG,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'A sign-in from a new device, a locked account, or a change to who can see what.',
                'push_body' => 'Something changed in account security.',
                'push_body_ar' => 'حدث تغيير يخص أمان الحسابات.',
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

    /**
     * The headline and sentence a push may carry.
     *
     * Deliberately per *type*, never per notification. A push is read off a shade by whoever
     * is holding the phone, and it travels through Google and Apple to get there, so it says
     * what kind of thing happened and nothing about how much or to whom. The figure, the
     * customer and the product are in the app, behind the lock screen, which is the whole
     * point of sending a push rather than an email.
     *
     * @return array{title: string, body: string}
     */
    public static function pushTextFor(string $type, string $locale = 'ar'): array
    {
        $meta = self::catalogue()[$type] ?? null;

        if ($meta === null) {
            // An unknown type still has to reach the app rather than vanish, but it must not
            // improvise a headline out of the row it came from.
            return $locale === 'ar'
                ? ['title' => 'تنبيه جديد', 'body' => 'افتح التطبيق للاطلاع على التفاصيل.']
                : ['title' => 'New alert', 'body' => 'Open the app for the details.'];
        }

        return $locale === 'ar'
            ? ['title' => $meta['name_ar'], 'body' => $meta['push_body_ar']]
            : ['title' => $meta['name'], 'body' => $meta['push_body']];
    }
}
