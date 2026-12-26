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

    /** A file somebody asked to have made for them, day after day, is there. */
    public const SCHEDULED_REPORT = 'scheduled_report';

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

    /** A dated legal matter is coming up: a risk's deadline, a filing, a hearing, an act to renew. */
    public const LEGAL_DEADLINE_APPROACHING = 'legal_deadline_approaching';

    public const PRODUCT_PAPER_EXPIRING = 'product_paper_expiring';

    /** The daily checks on the books found something the run before them had not. */
    public const AUDIT_FINDINGS = 'audit_findings';

    /** A guardrail warned about an operation, held it for a person or refused it. */
    public const LEGAL_GUARDRAIL = 'legal_guardrail';

    public const LEGAL_OBLIGATION_OVERDUE = 'legal_obligation_overdue';

    public const LEGAL_RENEWAL_DUE = 'legal_renewal_due';

    public const STRATEGY_INCIDENT = 'strategy_incident';

    public const LEGAL_REGULATION_CHANGED = 'legal_regulation_changed';

    public const LEGAL_APPROVAL_PENDING = 'legal_approval_pending';

    /** The same, of what is decided on a page of the business: planned cash, a purchase, how tax is set up, a group of companies. */
    public const DECISION_WAITING = 'decision_waiting';

    /** What a scheduled look at the business found, one subject at a time. */
    public const LEGAL_MONITORING = 'legal_monitoring';

    public const LEGAL_SOURCE_UNREACHABLE = 'legal_source_unreachable';

    /** A filing is due soon and the books it is made from are not closed. */
    public const LEGAL_CLOSING_UNFINISHED = 'legal_closing_unfinished';

    /** What the legal officer's run left for people, a run that did not get through, or an attempt outside with no answer. */
    public const LEGAL_OFFICER = 'legal_officer';

    /** An adviser from outside asked the business for something, or has an answer waiting. */
    public const LEGAL_ADVISER_REQUEST = 'legal_adviser_request';

    /** Somebody was given a duty, a task, a risk or a case, or was asked to step in on a duty. */
    public const LEGAL_WORK_GIVEN = 'legal_work_given';

    /** A product seriously harmed somebody, or product is being taken back from the market. */
    public const LEGAL_PRODUCT_CASE = 'legal_product_case';

    /** Somebody confirmed that a party a company deals with is on a sanctions list. */
    public const LEGAL_SANCTIONS_MATCH = 'legal_sanctions_match';

    /** An authority's system answered about a filing that was sent to it from here. */
    public const LEGAL_FILING_ANSWERED = 'legal_filing_answered';

    /** Something a company follows outside changed. */
    public const STRATEGY_WATCH_CHANGE = 'strategy_watch_change';

    /** What waits in the strategic center for the one who is told, longer than its company allows. */
    public const STRATEGY_REMINDER = 'strategy_reminder';

    /** A brief of the strategic center that its reader asked to be told of. */
    public const STRATEGY_BRIEF = 'strategy_brief';

    /** Something grave in a company, told between two briefs. */
    public const STRATEGY_BRIEF_CRITICAL = 'strategy_brief_critical';

    /** The legal work itself gave up, is not moving, or is about to run out of what it needs. */
    public const LEGAL_WORK_HEALTH = 'legal_work_health';

    public const ODOO_KEY_EXPIRING = 'odoo_key_expiring';

    public const ODOO_KEY_EXPIRED = 'odoo_key_expired';

    public const SECURITY_EVENT = 'security_event';

    /** The malware scan found something in a file, or stopped answering. */
    public const MALWARE_SCAN = 'malware_scan';

    /** Somebody is being let back into their account: opened, used, over. */
    public const ACCOUNT_RECOVERY = 'account_recovery';

    /** A competitor of one company did something that weighs. */
    public const RIVAL_CHANGE = 'rival_change';

    /** Work of the workforce center that was given to somebody, or that they asked for and is done. */
    public const WORKFORCE_GIVEN = 'workforce_given';

    /** Work of the workforce center that goes on only when somebody does something. */
    public const WORKFORCE_WAITS = 'workforce_waits';

    /** Something in an office goes wrong again and again, or is late beyond whoever answers for it. */
    public const WORKFORCE_TROUBLE = 'workforce_trouble';

    /** What a day of an office came to, for whoever asked to be told. */
    public const WORKFORCE_DAY = 'workforce_day';

    public const WORKFORCE_MESSAGE = 'workforce_message';

    public const WORKFORCE_MEETING = 'workforce_meeting';

    /** A source of the connectivity center reads no more until somebody does something about it. */
    public const ENTERPRISE_SOURCE = 'enterprise_source';

    /**
     * The alerts that are worked out of what came from Odoo, and the datasets each one is read from.
     *
     * They wait while the books of the companies they are about are being read for the first time. One
     * whose dataset Odoo never gave goes on waiting for that dataset alone. Those without a dataset are
     * worked out of the figures, and each figure says by itself what was never read.
     *
     * Every other alert rests on what people recorded, on the law or on this platform, or looks at the
     * books and says what it could not look at. None of those waits.
     *
     * @var array<string, list<string>>
     */
    public const READ_FROM_ODOO = [
        self::LARGE_ORDER => ['sales_orders'],
        self::LARGE_PAYMENT => ['payments'],
        self::OVERDUE_INVOICE => ['invoices'],
        self::LOW_STOCK => ['products', 'locations', 'quants'],
        self::EXPIRING_STOCK => ['products', 'locations', 'lots', 'quants'],
        self::TARGET_REACHED => [],
        self::TARGET_AT_RISK => [],
        self::BUDGET_OVERSPENT => [],
        self::DAILY_SUMMARY => [],
        self::EXECUTIVE_BRIEF => [],
    ];

    /**
     * `escalates_to` is the permission a person needs to be told the second time, when nobody
     * answered the first. A type without it is news rather than something to be taken on.
     *
     * `about` says whose audience decides: `legal_entity` for a notice that belongs to one legal
     * person and is refused without naming it.
     *
     * `urgent` goes out at any hour, by every channel that is connected and past the daily limit. For
     * what somebody has to be able to stop while it is still going on.
     *
     * `any_of` stands where a kind tells of things that each have a permission of their own. Whoever
     * holds one of them can be told, and every notice names the one it asks for.
     *
     * @return array<string, array{
     *     name: string, name_ar: string, permission: ?string, configurable: bool,
     *     thresholds: list<string>, description: string, description_ar: string,
     *     push_body: string, push_body_ar: string, escalates_to?: string, about?: string, urgent?: bool,
     *     any_of?: list<string>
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
                'description_ar' => 'أرقام الأمس، مرة كل صباح.',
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
                'description_ar' => 'ما وجده مركز الرؤى، مرة كل صباح. وكل فحص يلتزم بصلاحياتك وشركاتك.',
                'push_body' => 'Your executive brief is ready.',
                'push_body_ar' => 'موجزك التنفيذي جاهز.',
            ],
            self::SCHEDULED_REPORT => [
                'name' => 'Scheduled report ready',
                'name_ar' => 'التقرير المجدول جاهز',
                'permission' => Permissions::REPORTS_EXPORT,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A report you scheduled has been made. It goes to you alone.',
                'description_ar' => 'أُعد تقرير وضعت له جدولة. يصل إليك وحدك.',
                'push_body' => 'A report you scheduled is ready.',
                'push_body_ar' => 'تقرير وضعت له جدولة جاهز.',
            ],
            self::LARGE_ORDER => [
                'name' => 'Large order confirmed',
                'name_ar' => 'طلب كبير مؤكد',
                'permission' => Permissions::SALES_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_amount', 'threshold_currency'],
                'description' => 'A sales order above the amount you set.',
                'description_ar' => 'طلب بيع يتجاوز المبلغ الذي تحدده.',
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
                'description_ar' => 'مبلغ وارد يتجاوز الحد الذي تحدده.',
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
                'description_ar' => 'فاتورة عميل تجاوزت استحقاقها بعدد الأيام الذي تحدده.',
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
                'description_ar' => 'منتج بلغ حد المخزون المنخفض المحدد له أو نزل عنه.',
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
                'description_ar' => 'دفعة تنتهي صلاحيتها خلال عدد الأيام الذي تحدده.',
                'push_body' => 'A lot is approaching its expiry date.',
                'push_body_ar' => 'اقتربت دفعة من تاريخ انتهائها.',
            ],
            // Its sentence rests on figures, so each notice names what its reader has to hold beside this.
            self::STRATEGY_INCIDENT => [
                'name' => 'Incident found by a guardian',
                'name_ar' => 'حادثة وجدها أحد الحراس',
                'permission' => Permissions::STRATEGY_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A guardian of the strategic center found something that is new, got worse or came back. How grave it has to be is set for each guardian.',
                'description_ar' => 'وجد أحد حراس المركز الاستراتيجي أمراً جديداً أو ازداد سوءاً أو عاد من جديد. ويُضبط لكل حارس ابتداءً من أي درجة يُنبَّه.',
                'push_body' => 'A guardian found something that needs a look.',
                'push_body_ar' => 'وجد أحد الحراس ما يحتاج إلى نظر.',
                'about' => 'legal_entity',
            ],
            /*
             * The compliance centre's own. Each costs `legal.view` or something narrower, none
             * carries a figure or a party's name in any field, and the lock-screen sentence says
             * only what kind of thing it is: a push leaves this platform's permissions behind.
             */
            self::LEGAL_DEADLINE_APPROACHING => [
                'name' => 'Compliance deadline',
                'name_ar' => 'موعد نظامي للامتثال',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A dated matter in the compliance calendar or in one of its registers falls due within the number of days you set, or has passed.',
                'description_ar' => 'أمر مؤرخ في تقويم الامتثال أو في أحد سجلاته يحل خلال عدد الأيام الذي تحدده، أو انقضى موعده.',
                'push_body' => 'A compliance deadline needs attention.',
                'push_body_ar' => 'موعد نظامي للامتثال يحتاج انتباهك.',
                'escalates_to' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'about' => 'legal_entity',
            ],
            self::LEGAL_OBLIGATION_OVERDUE => [
                'name' => 'Obligation overdue',
                'name_ar' => 'التزام فات موعده',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'An obligation passed its due date with no filing recorded.',
                'description_ar' => 'التزام انقضى موعده دون تسجيل ما يثبت تقديمه.',
                'push_body' => 'An obligation has passed its due date.',
                'push_body_ar' => 'انقضى موعد أحد الالتزامات.',
                'escalates_to' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'about' => 'legal_entity',
            ],
            self::LEGAL_RENEWAL_DUE => [
                'name' => 'Licence or registration renewal',
                'name_ar' => 'تجديد ترخيص أو تسجيل',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A licence, a registration, a document or an agreement with a related party lapses within the number of days you set.',
                'description_ar' => 'ترخيص أو تسجيل أو مستند أو اتفاق مع طرف ذي علاقة تنتهي مدته خلال عدد الأيام الذي تحدده.',
                'push_body' => 'A licence, a document or an agreement runs out soon, or has run out.',
                'push_body_ar' => 'ترخيص أو مستند أو اتفاق تنتهي مدته قريباً، أو انتهت.',
                'escalates_to' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'about' => 'legal_entity',
            ],
            self::LEGAL_REGULATION_CHANGED => [
                'name' => 'Regulatory change',
                'name_ar' => 'تغيّر تنظيمي',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'The text of an official source changed, or a rule that applies to one of your entities did. No rule changes until a person approves it.',
                'description_ar' => 'تغيّر نص مصدر رسمي، أو قاعدة تنطبق على إحدى جهاتك. ولا تتغير أي قاعدة قبل أن يعتمدها شخص.',
                'push_body' => 'An official text or a rule has changed.',
                'push_body_ar' => 'تغيّر نص رسمي أو إحدى القواعد.',
                'escalates_to' => Permissions::LEGAL_APPROVE_RULES,
                'about' => 'legal_entity',
            ],
            self::LEGAL_APPROVAL_PENDING => [
                'name' => 'Approval waiting',
                'name_ar' => 'اعتماد ينتظر القرار',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A decision is waiting for somebody who may give it, and you are one of them.',
                'description_ar' => 'قرار ينتظر من يملك صلاحية إصداره، وأنت منهم.',
                'push_body' => 'An approval is waiting for a decision.',
                'push_body_ar' => 'اعتماد ينتظر القرار.',
            ],
            self::DECISION_WAITING => [
                'name' => 'Business decision waiting',
                'name_ar' => 'قرار يخص أعمال الشركة ينتظر من يصدره',
                // Each of these decisions has a permission of its own. Whoever holds none of them is never told.
                'permission' => null,
                'any_of' => [
                    Permissions::FINANCE_PLAN_CASH, Permissions::INVENTORY_DECIDE_REORDER,
                    Permissions::TAX_APPROVE_SETTINGS, Permissions::FINANCE_APPROVE_CONSOLIDATION, Permissions::FINANCE_APPROVE_CLASSIFICATION,
                ],
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A planned receipt or payment, a purchase, the kind of an expense account, a change to how a company’s tax is set up or something a group of companies is added up by is waiting for a decision, and you may give it.',
                'description_ar' => 'مبلغ مخطَّط لتحصيله أو دفعه، أو شراء، أو صنف حساب مصروفات، أو تغيير في إعدادات ضريبة شركة، أو ما تُوحَّد به قوائم مجموعة شركات ينتظر قراراً، ولديك صلاحية إصداره.',
                'push_body' => 'A decision about the business is waiting for you.',
                'push_body_ar' => 'قرار يخص أعمال الشركة ينتظرك.',
            ],
            self::LEGAL_MONITORING => [
                'name' => 'Monitoring finding',
                'name_ar' => 'نتيجة متابعة دورية',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A scheduled look at one of your entities found something to examine.',
                'description_ar' => 'متابعة مجدولة لإحدى جهاتك وجدت ما يستحق النظر.',
                'push_body' => 'Scheduled monitoring found something to look at.',
                'push_body_ar' => 'وجدت المتابعة الدورية ما يستحق النظر.',
                'about' => 'legal_entity',
            ],
            self::LEGAL_SOURCE_UNREACHABLE => [
                'name' => 'Official source not being read',
                'name_ar' => 'مصدر رسمي لا تتم قراءته',
                'permission' => Permissions::LEGAL_MANAGE_JURISDICTIONS,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'An official source could not be read, is no longer published, or was not read in time, so a change in it would go unseen.',
                'description_ar' => 'تعذرت قراءة مصدر رسمي، أو لم يعد منشوراً، أو لم يُقرأ في موعده، فقد يفوت أي تغيير فيه.',
                'push_body' => 'An official source is not being read.',
                'push_body_ar' => 'مصدر رسمي لا تتم قراءته.',
            ],
            self::PRODUCT_PAPER_EXPIRING => [
                'name' => 'Product document running out',
                'name_ar' => 'وثيقة منتج توشك على الانتهاء',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A registration, licence, certificate, safety review or appointment kept for a product runs out within the number of days you set, or has run out.',
                'description_ar' => 'تسجيل أو ترخيص أو شهادة أو مراجعة سلامة أو تعيين محفوظ لمنتج تنتهي مدته خلال عدد الأيام الذي تحدده، أو انتهت.',

                // Which product, which market and whose name is on it are read on the screen.
                'push_body' => 'A document kept for a product needs attention.',
                'push_body_ar' => 'وثيقة محفوظة لمنتج تحتاج انتباهك.',
                'about' => 'legal_entity',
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
                'description_ar' => 'وجدت الفحوص اليومية على دفاتر إحدى الشركات ما لم تجده من قبل. ولا يُحسب إلا ما تفتحه صلاحياتك من الفحوص.',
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
            self::LEGAL_CLOSING_UNFINISHED => [
                'name' => 'Closing not finished',
                'name_ar' => 'إقفال لم يكتمل',
                // Whoever prepares a close: who opens a period, asks for what is missing and records it.
                'permission' => Permissions::LEGAL_PREPARE_CLOSING,
                'configurable' => true,
                'thresholds' => ['threshold_days'],
                'description' => 'A filing is due within 30 days, or fewer if you say so, and the closing it is made from still has open steps or missing information.',
                'description_ar' => 'يحين موعد تقديم إقرار خلال 30 يوماً، أو أقل إن حدّدت ذلك، وما زال في الإقفال الذي يُعَدّ منه خطوات مفتوحة أو معلومات ناقصة.',
                'push_body' => 'A closing period is not finished and its filing is due soon.',
                'push_body_ar' => 'فترة إقفال لم تكتمل وموعد تقديم إقرارها قريب.',
            ],
            self::TARGET_REACHED => [
                'name' => 'Target reached',
                'name_ar' => 'تحقق الهدف',
                'permission' => Permissions::TARGETS_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A sales target has been met.',
                'description_ar' => 'تحقق أحد أهداف المبيعات.',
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
                'description_ar' => 'هدف متأخر عن المعدل المنتظم وقد انقضى أكثر من نصف الفترة.',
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
                'description_ar' => 'بلغت ميزانية إنفاق النسبة التي طلب صاحبها التنبيه عندها. تُضبط النسبة على الميزانية نفسها، لا هنا.',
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
                'description_ar' => 'توقف وصول البيانات من أودو، ولم تعد أرقام اللوحة محدّثة.',
                'push_body' => 'Data has stopped arriving from Odoo.',
                'push_body_ar' => 'توقف وصول البيانات من أودو.',
            ],
            self::LEGAL_OFFICER => [
                'name' => 'Legal officer',
                'name_ar' => 'المسؤول القانوني',
                'permission' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'The legal officer left something for you to look at, could not finish, or tried something outside and heard nothing back.',
                'description_ar' => 'ترك لك المسؤول القانوني ما يحتاج إلى نظرك، أو لم يُكمل عمله، أو حاول إجراءً خارج المنصة ولم يصله ردّ.',
                'push_body' => 'The legal officer left something for you to look at.',
                'push_body_ar' => 'ترك لك المسؤول القانوني ما يحتاج إلى نظرك.',
                'about' => 'legal_entity',
            ],
            self::LEGAL_ADVISER_REQUEST => [
                'name' => 'Requests between you and an adviser',
                'name_ar' => 'الطلبات بينك وبين مستشار خارجي',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'An adviser from outside asked you for something that is missing or has to be done, or what you asked for as an adviser was answered.',
                'description_ar' => 'طلب منك مستشار خارجي شيئاً ناقصاً أو عملاً يُنجز، أو وصل الرد على ما طلبته أنت بصفتك مستشاراً.',
                'push_body' => 'A request between the business and an adviser needs a look.',
                'push_body_ar' => 'طلب بين المنشأة ومستشارها يحتاج إلى نظرك.',
                'about' => 'legal_entity',
            ],
            self::LEGAL_WORK_GIVEN => [
                'name' => 'Work given to you',
                'name_ar' => 'عمل أُسند إليك',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'You were given a duty, a task, a risk or a case, or were asked to step in on a duty.',
                'description_ar' => 'أُسند إليك التزام أو مهمة أو مخاطرة أو قضية، أو طُلب منك التدخل في التزام.',

                // True of the person it was given to and, when they do not answer, of those who give it out.
                'push_body' => 'Work was given out and waits to be taken on.',
                'push_body_ar' => 'أُسند عمل وينتظر من يتولاه.',
                // Not said to be about one legal entity: work on a company's books or on an official text is about none.
                'escalates_to' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
            ],
            self::LEGAL_PRODUCT_CASE => [
                'name' => 'Serious harm or a recall',
                'name_ar' => 'ضرر خطير أو استرداد منتج',
                // Whoever answers for the duties of the company, because a law can give days from it.
                'permission' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'configurable' => true,
                // Some laws count it in hours.
                'urgent' => true,
                'thresholds' => [],
                'description' => 'A report that a product seriously harmed somebody was recorded, or a recall was opened. It is sent at once, at any hour.',
                'description_ar' => 'سُجّل بلاغ بأن منتجاً ألحق بأحد ضرراً خطيراً، أو فُتحت حالة استرداد. يُرسل فوراً وفي أي ساعة.',

                // Which product, how serious and who was hurt are read on the page.
                'push_body' => 'Something about a product needs you now.',
                'push_body_ar' => 'أمر يتعلق بأحد المنتجات يحتاج إليك الآن.',
                'escalates_to' => Permissions::LEGAL_APPROVE_ACTIONS,
                'about' => 'legal_entity',
            ],
            self::LEGAL_SANCTIONS_MATCH => [
                'name' => 'A party on a sanctions list',
                'name_ar' => 'طرف وارد في قائمة عقوبات',
                // Whoever answers for the duties of the company and can take up the risk it opened.
                'permission' => Permissions::LEGAL_MANAGE_OBLIGATIONS,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'Somebody confirmed that a party the company deals with is on a sanctions list. The notice does not say who.',
                'description_ar' => 'أكد أحدهم أن طرفاً تتعامل معه الشركة وارد في قائمة عقوبات. ولا يذكر الإشعار من هو.',

                // Who it is, on which list and who confirmed it are read on the page.
                'push_body' => 'A confirmed party waits for somebody to take it up.',
                'push_body_ar' => 'طرف مؤكَّد ينتظر من يتولى أمره.',
                'escalates_to' => Permissions::LEGAL_APPROVE_ACTIONS,
                'about' => 'legal_entity',
            ],
            self::STRATEGY_REMINDER => [
                'name' => 'Reminder from the strategy adviser',
                'name_ar' => 'تذكير من مستشار الاستراتيجية',
                'permission' => Permissions::STRATEGY_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'Something in the strategic center has waited for you longer than the mandate of its strategy adviser allows. It comes once a day at most and never in the quiet hours of the company.',
                'description_ar' => 'أمر في المركز الاستراتيجي ينتظرك منذ مدة أطول مما يسمح به تفويض مستشار الاستراتيجية. يصلك مرة في اليوم على الأكثر، ولا يصل في ساعات الهدوء لدى الشركة.',
                'push_body' => 'Something in the strategic center waits for you.',
                'push_body_ar' => 'أمر في المركز الاستراتيجي ينتظرك.',
                'about' => 'legal_entity',
            ],
            self::STRATEGY_BRIEF => [
                'name' => 'Brief of the strategic center',
                'name_ar' => 'موجز المركز الاستراتيجي',
                'permission' => Permissions::STRATEGY_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'A daily, weekly, monthly, quarterly or annual brief you asked for is ready. When and which is set in the strategic center.',
                'description_ar' => 'أصبح جاهزًا موجز طلبته، يوميًا كان أو أسبوعيًا أو شهريًا أو فصليًا أو سنويًا. ويُضبط نوعه وموعده في المركز الاستراتيجي.',
                'push_body' => 'A brief is ready to read.',
                'push_body_ar' => 'أصبح أحد الموجزات جاهزًا للقراءة.',
                'about' => 'legal_entity',
            ],
            self::STRATEGY_BRIEF_CRITICAL => [
                'name' => 'Critical event of a company',
                'name_ar' => 'حدث حرج في شركة',
                'permission' => Permissions::STRATEGY_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'Something grave was found between two briefs. Where nobody answers, it goes on to whoever is named for it and then to whoever administers the center.',
                'description_ar' => 'وُجد أمر خطير بين موجزين. وإن لم يستجب أحد انتقل إلى من سُمّي لذلك، ثم إلى من يدير المركز.',
                'push_body' => 'Something needs your attention now.',
                'push_body_ar' => 'هناك ما يحتاج إلى انتباهك الآن.',
                'escalates_to' => Permissions::STRATEGY_ADMINISTER,
                'about' => 'legal_entity',
            ],
            self::STRATEGY_WATCH_CHANGE => [
                'name' => 'Change on a watchlist',
                'name_ar' => 'تغيير في قائمة متابعة',
                'permission' => Permissions::STRATEGY_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'Something a watchlist of the strategic center follows has changed, such as a price of a competitor. Each list says from which weight on it is told.',
                'description_ar' => 'تغيّر شيء تتابعه إحدى قوائم المركز الاستراتيجي، مثل سعر لدى منافس. وتحدد كل قائمة درجة الأهمية التي تستدعي الإشعار.',

                // Who is followed is nobody's business on a locked screen.
                'push_body' => 'Something on a watchlist changed.',
                'push_body_ar' => 'تغيّر شيء في إحدى قوائم المتابعة.',
                'about' => 'legal_entity',
            ],
            self::LEGAL_FILING_ANSWERED => [
                'name' => 'Answer from an authority',
                'name_ar' => 'رد من جهة رسمية',
                'permission' => Permissions::LEGAL_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'description' => 'An authority\'s system said that it accepted or rejected a filing that was sent to it from this platform, or gave an answer that somebody has to read.',
                'description_ar' => 'أفاد نظام جهة رسمية بقبول إقرار أُرسل إليها من هذه المنصة أو برفضه، أو ردّ بما يحتاج إلى من يقرؤه.',

                // Which filing and what was said are read on the page.
                'push_body' => 'An authority answered about a filing.',
                'push_body_ar' => 'ردّت جهة رسمية بشأن أحد الإقرارات.',
                'about' => 'legal_entity',
            ],
            self::LEGAL_WORK_HEALTH => [
                'name' => 'Legal work in trouble',
                'name_ar' => 'تعثّر في الأعمال القانونية',
                'permission' => Permissions::ADMIN_VIEW_ERRORS,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'A piece of legal work gave up, the work is piling up, or the budget the assistants work from is nearly gone.',
                'description_ar' => 'توقّف عمل قانوني قبل أن يكتمل، أو تتراكم الأعمال، أو أوشكت ميزانية المساعدين على النفاد.',
                'push_body' => 'Legal work on the platform needs an operator.',
                'push_body_ar' => 'الأعمال القانونية على المنصة تحتاج إلى مشغّل.',
            ],
            self::ODOO_KEY_EXPIRING => [
                'name' => 'Odoo API key expiring',
                'name_ar' => 'مفتاح أودو على وشك الانتهاء',
                'permission' => Permissions::ADMIN_MANAGE_ODOO,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'The key has 30, 14, 7 or 1 day left. When it lapses, every figure stops updating.',
                'description_ar' => 'بقي على انتهاء المفتاح 30 أو 14 أو 7 أيام أو يوم واحد. وعند انتهائه تتوقف كل الأرقام عن التحديث.',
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
                'description_ar' => 'انتهت صلاحية المفتاح ولا يُقرأ شيء من أودو.',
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
                'description_ar' => 'دخول من جهاز جديد، أو حساب مقفل، أو تغيير في من يرى ماذا.',
                'push_body' => 'Something changed in account security.',
                'push_body_ar' => 'حدث تغيير يخص أمان الحسابات.',
            ],
            self::MALWARE_SCAN => [
                'name' => 'Malware scan',
                'name_ar' => 'فحص البرمجيات الخبيثة',
                'permission' => Permissions::ADMIN_DECIDE_FILES,
                'configurable' => false,
                'thresholds' => [],
                'description' => 'Something was found in an uploaded file, or the scanner stopped answering, so that new files cannot be opened.',
                'description_ar' => 'عُثر على شيء في ملف مرفوع، أو توقّف الفاحص عن الاستجابة فلا يمكن فتح الملفات الجديدة.',
                'push_body' => 'The malware scan needs somebody to look at it.',
                'push_body_ar' => 'فحص البرمجيات الخبيثة يحتاج إلى من ينظر فيه.',
            ],
            self::RIVAL_CHANGE => [
                'name' => 'Competitor news',
                'name_ar' => 'جديد المنافسين',
                'permission' => Permissions::STRATEGY_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'A competitor changed a price, began an offer or entered a market of yours in a way that weighs. Each change is told once.',
                'description_ar' => 'غيّر منافس سعراً أو بدأ عرضاً أو دخل أحد أسواقك بما له وزن. ويُبلَّغ عن كل تغيير مرة واحدة.',
                'push_body' => 'There is news about a competitor.',
                'push_body_ar' => 'هناك جديد بشأن أحد المنافسين.',
            ],
            self::WORKFORCE_GIVEN => [
                'name' => 'Work given in the workforce center',
                'name_ar' => 'عمل مسند في مركز القوى العاملة',
                'permission' => Permissions::WORKFORCE_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'Somebody gave you a piece of work in the workforce center, or work you asked for is done.',
                'description_ar' => 'أسند إليك أحد عملاً في مركز القوى العاملة، أو أُنجز عمل طلبته.',
                'push_body' => 'There is work for you in the workforce center.',
                'push_body_ar' => 'هناك عمل يخصك في مركز القوى العاملة.',
            ],
            self::WORKFORCE_WAITS => [
                'name' => 'Work that waits for you',
                'name_ar' => 'عمل ينتظرك',
                'permission' => Permissions::WORKFORCE_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'Work you answer for needs an answer, an approval or a review, is held up, did not succeed, or is overdue. Each is told once.',
                'description_ar' => 'عمل أنت مسؤول عنه يحتاج إلى جواب أو موافقة أو مراجعة، أو توقف، أو لم ينجح، أو تجاوز موعده. ويُبلَّغ عن كل حالة مرة واحدة.',
                'push_body' => 'Work in the workforce center waits for you.',
                'push_body_ar' => 'عمل في مركز القوى العاملة ينتظرك.',
            ],
            self::WORKFORCE_TROUBLE => [
                'name' => 'Trouble in an office',
                'name_ar' => 'مشكلة في مكتب',
                'permission' => Permissions::WORKFORCE_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'Work fails or is refused again and again, waits too long, costs far more than usual, or is late beyond whoever answers for it. Each cause is told once a day, to whoever may stop or manage it.',
                'description_ar' => 'عمل يفشل أو يُرفض مرة بعد مرة، أو ينتظر طويلًا، أو يكلف أكثر بكثير من المعتاد، أو تأخر بعد إبلاغ المسؤول عنه. يُبلَّغ عن كل سبب مرة واحدة في اليوم لمن يحق له الإيقاف أو الإدارة.',
                'push_body' => 'Something in an office needs you.',
                'push_body_ar' => 'أمر في أحد المكاتب يحتاج إليك.',
            ],
            self::WORKFORCE_DAY => [
                'name' => 'The day of an office',
                'name_ar' => 'يوم المكتب',
                'permission' => Permissions::WORKFORCE_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'What was finished, what did not succeed, what is still open and what comes tomorrow, for whoever asked for it at an hour of their own.',
                'description_ar' => 'ما أُنجز وما لم ينجح وما بقي مفتوحًا وما يأتي غدًا، لمن طلب ذلك في الساعة التي اختارها.',
                'push_body' => 'The day of an office is ready to read.',
                'push_body_ar' => 'ملخص يوم المكتب جاهز للقراءة.',
            ],
            self::WORKFORCE_MESSAGE => [
                'name' => 'Messages of the workforce',
                'name_ar' => 'رسائل القوى العاملة',
                'permission' => Permissions::WORKFORCE_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'A person or an AI employee wrote to you about work of an office, or mentioned you.',
                'description_ar' => 'كتب إليك شخص أو موظف ذكاء اصطناعي عن عمل في أحد المكاتب، أو ذكرك.',
                'push_body' => 'There is a message for you in the workforce center.',
                'push_body_ar' => 'توجد رسالة لك في مركز القوى العاملة.',
            ],
            self::ENTERPRISE_SOURCE => [
                'name' => 'A source needs somebody',
                'name_ar' => 'مصدر بيانات يحتاج إلى إجراء',
                'permission' => Permissions::ENTERPRISE_CONNECT,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'The right to read an account at a provider has ended, so nothing new comes from it until somebody gives it again, or a source tells its data differently and figures wait for somebody to look. Told once, to whoever may connect accounts.',
                'description_ar' => 'انتهت صلاحية قراءة حساب لدى أحد المزوّدين، فلا يصل منه جديد إلى أن يمنحها أحد من جديد، أو تغيّر شكل بيانات أحد المصادر وتنتظر الأرقام مراجعتها. يُبلَّغ مرة واحدة لمن يحق له ربط الحسابات.',
                'push_body' => 'A connected account needs you.',
                'push_body_ar' => 'حساب مرتبط يحتاج إليك.',
            ],
            self::WORKFORCE_MEETING => [
                'name' => 'Meetings of the workforce',
                'name_ar' => 'اجتماعات القوى العاملة',
                'permission' => Permissions::WORKFORCE_VIEW,
                'configurable' => true,
                'thresholds' => [],
                'about' => 'legal_entity',
                'description' => 'You are invited to a meeting, it began, moved or was called off, or it was held without you.',
                'description_ar' => 'دُعيت إلى اجتماع، أو بدأ أو تغيّر موعده أو أُلغي، أو عُقد دون حضورك.',
                'push_body' => 'There is news about a meeting in the workforce center.',
                'push_body_ar' => 'يوجد جديد عن اجتماع في مركز القوى العاملة.',
            ],
            self::ACCOUNT_RECOVERY => [
                'name' => 'Account recovery',
                'name_ar' => 'استعادة حساب',
                // The person whose account it is hears of it whatever they may see here.
                'permission' => null,
                'configurable' => false,
                'urgent' => true,
                'thresholds' => [],
                'description' => 'Somebody who lost their phone and their recovery codes is being let back into their account. It goes to them and to whoever may recover accounts, at any hour and by every channel that is connected.',
                'description_ar' => 'إعادة شخص فقد هاتفه ورموز الاسترداد إلى حسابه. يصل إليه وإلى من يملك صلاحية استعادة الحسابات، في أي ساعة وبكل قناة موصولة.',
                // One sentence for the opening, the use and the end, because it is told by its kind
                // alone. It has to be true of each, and to say what to do for whoever never asked.
                'push_body' => 'There is news about the recovery of an account. If the account is yours and you did not ask for this, stop it from the sign-in page.',
                'push_body_ar' => 'هناك جديد بشأن استعادة أحد الحسابات. إن كان الحساب حسابك ولم تطلب استعادته فأوقفها من صفحة الدخول.',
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

    /** Those that tell of one office of the workforce, and name it. @return list<string> */
    public static function ofOffices(): array
    {
        return array_keys(array_filter(self::catalogue(), static fn (array $meta): bool => $meta['permission'] === Permissions::WORKFORCE_VIEW));
    }

    public static function permissionFor(string $type): ?string
    {
        return self::catalogue()[$type]['permission'] ?? null;
    }

    /** Who is told when nobody answers, as the permission they hold. Null when nobody is. */
    public static function escalatesTo(string $type): ?string
    {
        return self::catalogue()[$type]['escalates_to'] ?? null;
    }

    /** @return list<string> */
    public static function escalating(): array
    {
        return array_keys(array_filter(
            self::catalogue(),
            static fn (array $meta): bool => isset($meta['escalates_to']),
        ));
    }

    /** Whether it goes out at any hour and by every channel there is, whatever the person chose. */
    public static function isUrgent(string $type): bool
    {
        return (self::catalogue()[$type]['urgent'] ?? false) === true;
    }

    public static function isAboutALegalEntity(string $type): bool
    {
        return (self::catalogue()[$type]['about'] ?? null) === 'legal_entity';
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
