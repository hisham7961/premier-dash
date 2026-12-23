<?php

declare(strict_types=1);

namespace App\Domain\Legal\Rules;

use App\Domain\Legal\ActivityNames;
use App\Domain\Legal\LegalFactKey;
use App\Domain\Legal\Packs\FormsOfCompany;
use App\Domain\Legal\Simulation\SuppositionName;
use App\Domain\Legal\Tax\SaleAttribute;

/**
 * What a value kept as a code is called, where the code is one of this platform's own lists.
 *
 * A rule compares `goods` and `import_export`. A person reads "Goods" and "Import and export", in
 * their own language. A code a curator made up has no name here and is shown as they wrote it.
 */
final class CodedValue
{
    private const GOODS = ['en' => 'goods', 'ar' => 'سلع'];

    private const A_SERVICE = ['en' => 'a service', 'ar' => 'خدمة'];

    /** By the field of a record or of a sale that holds the code. */
    private const NAMES = [
        RecordAttribute::SUPPLY_KIND => [
            'goods' => self::GOODS,
            'service' => self::A_SERVICE,
            'electronically_supplied' => ['en' => 'supplied online', 'ar' => 'خدمة إلكترونية'],
        ],
        SaleAttribute::PRODUCT_KIND => [
            SaleAttribute::KIND_GOODS => self::GOODS,
            SaleAttribute::KIND_SERVICE => self::A_SERVICE,
            SaleAttribute::KIND_COMBINATION => ['en' => 'several products sold as one', 'ar' => 'عدة منتجات تُباع كمنتج واحد'],
        ],
        RecordAttribute::DATA_CATEGORY => [
            'personal' => ['en' => 'personal data', 'ar' => 'بيانات شخصية'],
            'sensitive_personal' => ['en' => 'sensitive personal data', 'ar' => 'بيانات شخصية حساسة'],
            'not_personal' => ['en' => 'not personal', 'ar' => 'بيانات غير شخصية'],
        ],
        RecordAttribute::PRESENCE_KIND => [
            'office' => ['en' => 'an office', 'ar' => 'مكتب'],
            'warehouse' => ['en' => 'a warehouse', 'ar' => 'مستودع'],
            'factory' => ['en' => 'a factory', 'ar' => 'مصنع'],
            'retail_outlet' => ['en' => 'a shop', 'ar' => 'متجر'],
            'project_site' => ['en' => 'a project site', 'ar' => 'موقع مشروع'],
            'personnel' => ['en' => 'people working there', 'ar' => 'عاملون هناك'],
            'agent' => ['en' => 'an agent', 'ar' => 'وكيل'],
            'server' => ['en' => 'a server', 'ar' => 'خادم'],
            'branch' => ['en' => 'a branch', 'ar' => 'فرع'],
            'establishment' => ['en' => 'a place of business', 'ar' => 'مقر عمل'],
            'representative_office' => ['en' => 'a representative office', 'ar' => 'مكتب تمثيل'],
        ],
        RecordAttribute::PAYMENT_KIND => [
            'dividend' => ['en' => 'a dividend', 'ar' => 'توزيع أرباح'],
            'interest' => ['en' => 'interest', 'ar' => 'فائدة'],
            'royalty' => ['en' => 'a royalty', 'ar' => 'إتاوة'],
            'service_fee' => ['en' => 'a service fee', 'ar' => 'أتعاب خدمة'],
        ],
        RecordAttribute::PRODUCT_ROLE => [
            'manufacturer' => ['en' => 'manufacturer', 'ar' => 'المصنّع'],
            'importer' => ['en' => 'importer', 'ar' => 'المستورد'],
            'distributor' => ['en' => 'distributor', 'ar' => 'الموزّع'],
            'authorised_representative' => ['en' => 'authorised representative', 'ar' => 'الممثل المعتمد'],
        ],
    ];

    /**
     * @param  array<string, mixed>  $spec  the declaration of what is read
     * @return array{en: string, ar: string}|null null where it is no code of ours
     */
    public static function named(string $value, array $spec, string $input = ''): ?array
    {
        $isAnActivity = in_array($spec['fact_key'] ?? null, [LegalFactKey::LICENSED_ACTIVITY, LegalFactKey::ACTUAL_ACTIVITY], true)
            || in_array($input, [SuppositionName::ACTIVITY_CODE, SuppositionName::ACTIVITY_CODES], true);

        return match (true) {
            $isAnActivity => app(ActivityNames::class)->of([$value])[$value],
            ($spec['entity_key'] ?? null) === EntityAttribute::LEGAL_FORM => FormsOfCompany::nameOf($value),
            default => self::NAMES[(string) ($spec['record_key'] ?? $spec['sale_key'] ?? '')][$value] ?? null,
        };
    }

    /**
     * Every value an input may hold, where the rule or the record behind it closes the list.
     *
     * @param  array<string, mixed>  $spec
     * @return list<string>
     */
    public static function closedList(array $spec): array
    {
        return array_values(is_array($spec['values'] ?? null)
            ? $spec['values']
            : RecordAttribute::catalogue()[(string) ($spec['record_key'] ?? '')]['values'] ?? []);
    }
}
