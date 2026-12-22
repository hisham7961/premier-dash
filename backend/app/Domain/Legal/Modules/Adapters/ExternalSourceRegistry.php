<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Adapters;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;

/**
 * One adapter per external compliance source, every one of them unconfigured — R24.5.
 *
 * ## Why the registry exists before any real adapter does
 *
 * Because the honest blocked state is the deliverable, not the leftover. §24's external
 * prerequisites cannot be satisfied in this repository at all: the official lists need a
 * credentialed feed, the registers need a government API, the clearance networks need an
 * authority's platform, and the insurance and payroll sources are third-party products. What a
 * container *can* hold is the seam — a typed adapter per source, a default driver that refuses by
 * name, and a module layer that was written against a refusal from the first line rather than
 * retro-fitted to one.
 *
 * The alternative is the sequence this rule exists to prevent: a module built against an imagined
 * response shape, shipped with a list that renders empty, and an owner reading "no sanctions
 * matches" off a screening that never ran.
 *
 * ## Resolution, not configuration
 *
 * {@see self::for()} answers for any of the six declared sources and refuses an undeclared key
 * outright. A later session that wires a real feed replaces the entry here and changes nothing
 * above it, because every caller already handles {@see SourceOutcome::BLOCKED}.
 */
final class ExternalSourceRegistry
{
    /** @var array<string, ExternalSource>|null */
    private static ?array $sources = null;

    /**
     * Every declared source and the driver currently bound to it.
     *
     * @return array<string, ExternalSource>
     */
    public static function all(): array
    {
        return self::$sources ??= self::declare();
    }

    /** The adapter for one source. */
    public static function for(string $source): ExternalSource
    {
        $adapter = self::all()[$source] ?? null;

        if ($adapter === null) {
            throw new \InvalidArgumentException(
                'No compliance source is declared under the key "'.$source.'". Declare it in '
                .'ComplianceModuleRegistry and bind a driver here, in that order.',
            );
        }

        return $adapter;
    }

    /**
     * Whether any source at all can be reached from this installation.
     *
     * Read by the module surface so a screen can state, once and plainly, that every external
     * compliance source is blocked — rather than letting a reader discover it one empty panel at
     * a time.
     */
    public static function anyConfigured(): bool
    {
        foreach (self::all() as $source) {
            if ($source->isConfigured()) {
                return true;
            }
        }

        return false;
    }

    /** @return array<string, ExternalSource> */
    private static function declare(): array
    {
        $sources = [
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_SANCTIONS_LISTS,
                'No official sanctions or watch list is configured. The UN, OFAC, EU and national '
                    .'lists need a credentialed or paid feed, and a screening run may not be '
                    .'produced without the real list it claims to have searched.',
                'لا توجد أي قائمة عقوبات أو مراقبة رسمية مُهيَّأة. فقوائم الأمم المتحدة وأوفاك '
                    .'والاتحاد الأوروبي والقوائم الوطنية تحتاج تغذية معتمدة أو مدفوعة، ولا يجوز '
                    .'إنتاج عملية فحص دون القائمة الحقيقية التي تدّعي البحث فيها.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_CORPORATE_REGISTER,
                'No commercial or beneficial-ownership register is configured. Verification against '
                    .'an official register needs a government API, and §24 forbids simulating an '
                    .'official verification outcome in its absence.',
                'لا يوجد سجل تجاري أو سجل مستفيدين نهائيين مُهيَّأ. فالتحقق مقابل سجل رسمي يحتاج '
                    .'واجهة حكومية، ويمنع البند ٢٤ محاكاة نتيجة تحقق رسمي في غيابها.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_EINVOICING_NETWORK,
                'No e-invoicing clearance or reporting network is configured. Submitting an invoice '
                    .'to a tax authority is an act outside this platform, which §35 forbids '
                    .'performing automatically, and the Odoo mirror is read-only in any case.',
                'لا توجد شبكة تخليص أو إبلاغ للفوترة الإلكترونية مُهيَّأة. فإرسال فاتورة إلى جهة '
                    .'ضريبية إجراء خارج هذه المنصة يمنع البند ٣٥ تنفيذه تلقائياً، ومرآة أودو '
                    .'للقراءة فقط على أي حال.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_INSURER_RECORDS,
                'No insurer record source is configured. Policy and cover data is a third-party or '
                    .'paid product, and a cover requirement nobody has researched reads as unknown '
                    .'rather than as satisfied.',
                'لا يوجد مصدر لسجلات شركات التأمين مُهيَّأ. فبيانات الوثائق والتغطية منتج طرف ثالث '
                    .'أو مدفوع، ومتطلب التغطية غير المبحوث يُقرأ مجهولاً لا مستوفى.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_PAYROLL_SYSTEM,
                'No payroll or HR source is configured. No hr.* model is mirrored from Odoo, so '
                    .'employee, contract and payroll data is not held locally and cannot be derived '
                    .'from what is.',
                'لا يوجد مصدر رواتب أو موارد بشرية مُهيَّأ. فلا يُنعكس أي نموذج hr.* من أودو، '
                    .'وبيانات الموظفين والعقود والرواتب غير محفوظة محلياً ولا يمكن اشتقاقها مما هو '
                    .'محفوظ.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_IP_OFFICE,
                'No intellectual-property office is configured. Filing or renewing a trademark or '
                    .'patent is an external official action that §35 forbids performing '
                    .'automatically; an IP module records and reminds, it never files.',
                'لا يوجد مكتب ملكية فكرية مُهيَّأ. فتسجيل أو تجديد علامة تجارية أو براءة إجراء '
                    .'رسمي خارجي يمنع البند ٣٥ تنفيذه تلقائياً؛ ووحدة الملكية الفكرية تسجّل '
                    .'وتُذكّر ولا تُقدّم أبداً.',
            ),
        ];

        $keyed = [];

        foreach ($sources as $source) {
            $keyed[$source->key()] = $source;
        }

        return $keyed;
    }
}
