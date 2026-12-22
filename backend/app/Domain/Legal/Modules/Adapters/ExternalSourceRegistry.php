<?php

declare(strict_types=1);

namespace App\Domain\Legal\Modules\Adapters;

use App\Domain\Legal\Modules\ComplianceModuleRegistry;

/**
 * One adapter per external compliance source, every one of them unconfigured.
 *
 * The honest blocked state is the point, not a leftover: the official lists, registers, networks
 * and offices need credentials or products this installation does not have. A module written
 * against a refusal from its first line cannot print "no matches" off a screening that never ran.
 * Whoever connects a real feed replaces its entry here and changes nothing above it.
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
     * Read by the module surface so a screen can say it once and plainly.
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
                'No official sanctions list is connected. The official lists come through a '
                    .'credentialed or paid feed. Until one is connected, or a list is uploaded here, '
                    .'nothing is compared.',
                'لا توجد قائمة عقوبات رسمية متصلة. تصل القوائم الرسمية عبر تغذية معتمدة أو مدفوعة، '
                    .'وإلى أن تُربط إحداها أو تُرفع قائمة هنا لا تجري أي مقارنة.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_CORPORATE_REGISTER,
                'No commercial or beneficial-ownership register is connected. Checking against one '
                    .'needs a government service, so what is recorded here was checked by a person '
                    .'and not by a register.',
                'لا يوجد سجل تجاري أو سجل مستفيدين حقيقيين متصل. يتطلب التحقق منه خدمة حكومية، '
                    .'لذا فإن ما يُسجَّل هنا تحقق منه شخص وليس سجلاً رسمياً.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_EINVOICING_NETWORK,
                'No e-invoicing network is connected. Invoices can be checked for missing details '
                    .'here, but none is cleared or reported to a tax authority from here.',
                'لا توجد شبكة فوترة إلكترونية متصلة. يمكن هنا فحص الفواتير بحثاً عن البيانات الناقصة، '
                    .'لكن لا تُعتمد أي فاتورة لدى جهة ضريبية ولا يُبلَّغ عنها من هنا.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_INSURER_RECORDS,
                'No insurer is connected. Policies are the ones somebody recorded here, and nobody '
                    .'has confirmed them with the insurer.',
                'لا توجد شركة تأمين متصلة. الوثائق هي ما سجّله أحدهم هنا، ولم تؤكدها شركة التأمين.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_PAYROLL_SYSTEM,
                'No payroll or HR system is connected, and employees and pay are not read from Odoo. '
                    .'What is here is what somebody recorded by hand.',
                'لا يوجد نظام رواتب أو موارد بشرية متصل، ولا تُقرأ بيانات الموظفين والرواتب من أودو. '
                    .'الموجود هنا هو ما سُجِّل يدوياً.',
            ),
            new UnconfiguredSource(
                ComplianceModuleRegistry::SOURCE_IP_OFFICE,
                'No intellectual-property office is connected. Rights are recorded and their renewals '
                    .'are reminded here. Registering or renewing one is done with the office itself.',
                'لا يوجد مكتب ملكية فكرية متصل. تُسجَّل هنا الحقوق ويجري التذكير بمواعيد تجديدها، '
                    .'أما التسجيل أو التجديد فيتم لدى المكتب نفسه.',
            ),
        ];

        $keyed = [];

        foreach ($sources as $source) {
            $keyed[$source->key()] = $source;
        }

        return $keyed;
    }
}
