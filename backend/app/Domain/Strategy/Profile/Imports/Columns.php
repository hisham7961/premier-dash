<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Profile\Imports;

/** What each kind of table may say, column by column, and the names those columns go by in both languages. */
final class Columns
{
    /** @var array<string, array<string, list<string>>> */
    private const NAMES = [
        'offers' => [
            'name' => ['name', 'product', 'product name', 'service', 'offer', 'الاسم', 'اسم المنتج', 'المنتج', 'الخدمة'],
            'name_ar' => ['name_ar', 'arabic name', 'name (arabic)', 'الاسم بالعربية', 'الاسم العربي'],
            'kind' => ['kind', 'type', 'النوع'],
            'brand' => ['brand', 'العلامة', 'العلامة التجارية', 'الماركة'],
            'family' => ['family', 'range', 'line', 'العائلة', 'المجموعة'],
            'category' => ['category', 'الفئة', 'التصنيف'],
            'sku' => ['sku', 'code', 'item code', 'reference', 'رمز المنتج', 'الرمز', 'كود المنتج'],
            'gtin' => ['gtin', 'barcode', 'ean', 'upc', 'الباركود', 'الرمز الشريطي'],
            'unit' => ['unit', 'uom', 'الوحدة'],
            'pack' => ['pack', 'size', 'pack size', 'العبوة', 'الحجم'],
            'price' => ['price', 'list price', 'السعر', 'سعر البيع'],
            'currency' => ['currency', 'العملة'],
            'country' => ['country', 'market', 'الدولة', 'البلد', 'السوق'],
            'address' => ['address', 'url', 'link', 'page', 'الرابط', 'الصفحة'],
        ],
        'assets' => [
            'address' => ['address', 'url', 'link', 'account', 'page', 'الرابط', 'العنوان', 'الحساب'],
            'kind' => ['kind', 'type', 'network', 'platform', 'النوع', 'المنصة'],
            'name' => ['name', 'word', 'الاسم', 'الكلمة'],
            'name_ar' => ['name_ar', 'arabic name', 'الاسم بالعربية', 'الاسم العربي'],
            'brand' => ['brand', 'العلامة', 'العلامة التجارية', 'الماركة'],
            'country' => ['country', 'market', 'الدولة', 'البلد', 'السوق'],
            'language' => ['language', 'اللغة'],
            'role' => ['role', 'owner', 'الصفة'],
        ],
        'statements' => [
            'section' => ['section', 'about', 'القسم', 'الموضوع'],
            'key' => ['key', 'statement', 'البيان'],
            'kind' => ['kind', 'type', 'النوع'],
            'name' => ['name', 'الاسم'],
            'name_ar' => ['name_ar', 'arabic name', 'الاسم بالعربية', 'الاسم العربي'],
            'text' => ['text', 'value', 'description', 'النص', 'القيمة', 'الوصف'],
            'country' => ['country', 'market', 'الدولة', 'البلد', 'السوق'],
            'amount' => ['amount', 'المبلغ'],
            'currency' => ['currency', 'العملة'],
        ],
    ];

    private const NEEDED = ['offers' => ['name'], 'assets' => [], 'statements' => ['section']];

    /** @return array<string, list<string>> column => the names it goes by */
    public static function named(string $kind): array
    {
        return self::NAMES[$kind];
    }

    /** @return list<string> */
    public static function of(string $kind): array
    {
        return array_keys(self::NAMES[$kind]);
    }

    /**
     * @param  array<string, int>  $mapping
     * @return list<string> what is missing before anything can be read
     */
    public static function missing(string $kind, array $mapping): array
    {
        $missing = array_values(array_diff(self::NEEDED[$kind], array_keys($mapping)));

        return $kind === 'assets' && ! isset($mapping['address']) && ! isset($mapping['name']) ? ['address'] : $missing;
    }
}
