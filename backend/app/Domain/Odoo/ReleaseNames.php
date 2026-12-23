<?php

declare(strict_types=1);

namespace App\Domain\Odoo;

/**
 * What one fact is called in each release of Odoo, and which release does not have it.
 *
 * Read in Odoo's published source, release by release, and held by nothing else: no server of an older
 * release was asked. The registry says what is wanted. This says under which names it may stand, and the
 * field map of the account decides which of them is asked for, so a database that differs from its
 * release is still read as it is.
 *
 * A fact that stands under no name is unknown. Nothing is stored in its place, and `without` is what the
 * account's page says about it before anybody relies on a figure.
 */
final class ReleaseNames
{
    /** The releases whose source was read, oldest first. 20.1 is the one Odoo calls saas~20.1. */
    public const RELEASES = ['14.0', '15.0', '16.0', '17.0', '18.0', '19.0', '20.0', '20.1'];

    /** A model that was renamed: the name it has now, then the older one and the last release that uses it. */
    private const MODELS = [
        'stock.lot' => ['stock.production.lot' => '15.0'],
    ];

    /**
     * Every name a model may have, the present one first.
     *
     * @return list<string>
     */
    public static function namesOf(string $model): array
    {
        return [$model, ...array_keys(self::MODELS[$model] ?? [])];
    }

    /** The name the registry knows a model by, whichever of its names is given. */
    public static function registeredAs(string $model): string
    {
        foreach (self::MODELS as $now => $older) {
            if (isset($older[$model])) {
                return $now;
            }
        }

        return $model;
    }

    /**
     * Whether a field this database lacks is one it says under another name.
     *
     * A name may be made of several fields, and half of it says nothing.
     *
     * @param  array<string, mixed>  $fields  as `fields_get` answered
     */
    public static function saidOtherwise(string $model, string $field, array $fields): bool
    {
        foreach (self::facts() as $fact) {
            if ($fact['model'] !== $model || $fact['of_model'] || ! in_array($field, array_merge(...array_column($fact['names'], 'names')), true)) {
                continue;
            }

            foreach ($fact['names'] as $name) {
                if (! in_array($field, $name['names'], true) && array_diff($name['names'], array_keys($fields)) === []) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * What a fact is called in one release, or null where that release does not have it.
     *
     * @param  array<string, mixed>  $fact  one of {@see self::facts()}
     * @return list<string>|null
     */
    public static function in(string $release, array $fact): ?array
    {
        $at = array_search($release, self::RELEASES, true);

        foreach ($fact['names'] as $name) {
            if ($at !== false && $at >= array_search($name['from'], self::RELEASES, true)
                && ($name['to'] === null || $at <= array_search($name['to'], self::RELEASES, true))) {
                return $name['names'];
            }
        }

        return null;
    }

    /**
     * The release whose names count for a server that says it is this one, or null where none was read.
     *
     * A release in between, such as 17.4, has the names of the next one for what was renamed on the way
     * and those of the last one for the rest, so nothing is said about it from here.
     */
    public static function readFor(?string $series): ?string
    {
        return in_array($series, self::RELEASES, true) ? $series : null;
    }

    /**
     * Every fact that has more than one name, or that a release does not have.
     *
     * `note` is what is different where the older name is read. `without` is what is not said where
     * there is no name at all. Where `of_model` is true, the names are those of the model and not of a
     * field.
     *
     * @return list<array{
     *     key: string, model: string, of_model: bool, what: array{0: string, 1: string},
     *     names: non-empty-list<array{names: non-empty-list<string>, from: string, to: ?string}>,
     *     note: array{0: string, 1: string}|null, without: array{0: string, 1: string}|null,
     * }>
     */
    public static function facts(): array
    {
        return [
            self::fact('account_kind', 'account.account', ['The kind of each account', 'نوع كل حساب'], [
                [['user_type_id', 'internal_type', 'internal_group'], '14.0', '15.0'],
                [['account_type'], '16.0', null],
            ], note: [
                'It is read from the account types of these releases. An account of a type your company made itself keeps its group and is shown as not classified.',
                'يُقرأ من أنواع الحسابات في هذه الإصدارات. والحساب الذي نوعه من وضع شركتك يبقى في مجموعته ويظهر غير مصنَّف.',
            ]),
            self::fact('account_companies', 'account.account', ['The companies that use an account', 'الشركات التي تستعمل الحساب'], [
                [['company_id'], '14.0', '17.0'],
                [['company_ids'], '18.0', null],
            ]),
            self::fact('account_in_use', 'account.account', ['Whether an account is still in use', 'هل ما زال الحساب مستعملاً'], [
                [['deprecated'], '14.0', '18.0'],
                [['active'], '19.0', null],
            ]),
            self::fact('tax_group_company', 'account.tax.group', ['The company a tax group belongs to', 'الشركة التي تتبعها مجموعة الضرائب'], [
                [['company_id'], '17.0', null],
            ], without: [
                'Up to Odoo 16 a tax group belongs to every company of the account, so it is kept once and names no company.',
                'حتى أودو 16 تتبع مجموعة الضرائب كل شركات الحساب، فتُحفظ مرة واحدة ولا تُنسب إلى شركة.',
            ]),
            self::fact('tax_label', 'account.tax', ['The name of a tax on an invoice', 'اسم الضريبة على الفاتورة'], [
                [['description'], '14.0', '16.0'],
                [['invoice_label'], '17.0', null],
            ]),
            self::fact('lots', 'stock.lot', ['Batches and serial numbers of products', 'دفعات المنتجات وأرقامها التسلسلية'], [
                [['stock.production.lot'], '14.0', '15.0'],
                [['stock.lot'], '16.0', null],
            ], ofModel: true),
            self::fact('moved_quantity', 'stock.move', ['The quantity a stock movement moved', 'الكمية التي نقلتها حركة المخزون'], [
                [['quantity_done'], '14.0', '16.0'],
                [['quantity'], '17.0', null],
            ]),
            self::fact('movement_unit', 'stock.move', ['The unit of a stock movement', 'وحدة حركة المخزون'], [
                [['product_uom'], '14.0', '19.0'],
                [['uom_id'], '20.0', null],
            ]),
            self::fact('sale_unit', 'sale.order.line', ['The unit of a line on a sales order', 'وحدة بند أمر البيع'], [
                [['product_uom'], '14.0', '18.0'],
                [['product_uom_id'], '19.0', null],
            ]),
            self::fact('purchase_unit', 'purchase.order.line', ['The unit of a line on a purchase order', 'وحدة بند أمر الشراء'], [
                [['product_uom'], '14.0', '18.0'],
                [['product_uom_id'], '19.0', '19.0'],
                [['uom_id'], '20.0', null],
            ]),
            self::fact('unit_ratio', 'uom.uom', ['How units convert into each other', 'كيف تتحول وحدات القياس بعضها إلى بعض'], [
                [['category_id', 'factor_inv', 'uom_type'], '14.0', '18.0'],
                [['relative_uom_id', 'relative_factor', 'parent_path'], '19.0', null],
            ]),
            self::fact('own_rate', 'res.currency.rate', ['The exchange rate against the company’s own currency', 'سعر الصرف مقابل عملة الشركة نفسها'], [
                [['company_rate'], '15.0', null],
            ], without: [
                'Odoo 14 gives a rate only against its base currency. It is turned into one against the company’s own currency from the rates of that same day.',
                'يعطي أودو 14 السعر مقابل عملته الأساسية فقط، فيُحوَّل إلى سعر مقابل عملة الشركة من أسعار اليوم نفسه.',
            ]),
            self::fact('invoice_line', 'account.move.line', ['Whether a line is on the invoice or only records its cost', 'هل البند من الفاتورة أم يسجّل تكلفتها فقط'], [
                [['exclude_from_invoice_tab'], '14.0', '15.0'],
                [['display_type'], '16.0', null],
            ]),
            self::fact('entry_kind', 'account.move.line', ['The kind of entry a posting belongs to', 'نوع القيد الذي يتبعه البند'], [
                [['move_type'], '16.0', null],
            ], without: [
                'Up to Odoo 15 the posting does not say it. It is taken from the entry itself.',
                'حتى أودو 15 لا يذكره البند، فيؤخذ من القيد نفسه.',
            ]),
            self::fact('down_payment', 'account.move.line', ['Which invoice lines are down payments', 'أي بنود الفاتورة دفعات مقدمة'], [
                [['is_downpayment'], '16.0', null],
            ], without: [
                'Up to Odoo 15 an invoice line does not say it, so quantities that may count a down payment are marked as estimates.',
                'حتى أودو 15 لا يذكر بند الفاتورة ذلك، فتوسم الكميات التي قد تحسب دفعة مقدمة بأنها تقديرية.',
            ]),
            self::fact('bank_order', 'account.bank.statement.line', ['The order in which the bank recorded its lines', 'الترتيب الذي سجّل به البنك سطوره'], [
                [['internal_index'], '16.0', null],
            ], without: [
                'Up to Odoo 15 a line does not say it, so the balance at the bank is not compared with the books, and no statement with the one before it. Lines that nobody matched are still found.',
                'حتى أودو 15 لا يذكره السطر، فلا يُقارَن الرصيد لدى البنك بالدفاتر، ولا يُقارَن كشف بالكشف الذي قبله. أما السطور التي لم يطابقها أحد فتُذكر.',
            ]),
            self::fact('internal_transfer', 'account.payment', ['Which payments only move money between the company’s own accounts', 'أي المدفوعات تنقل المال بين حسابات الشركة نفسها فقط'], [
                [['is_internal_transfer'], '14.0', '17.0'],
                [['paired_internal_transfer_payment_id'], '18.0', null],
            ]),
            self::fact('payment_reference', 'account.payment', ['The reference of a payment', 'مرجع الدفعة'], [
                [['ref'], '14.0', '17.0'],
                [['memo'], '18.0', null],
            ]),
            self::fact('delivered', 'sale.order', ['How far an order has been delivered', 'مقدار ما سُلِّم من الأمر'], [
                [['delivery_status'], '16.0', null],
            ], without: [
                'Up to Odoo 15 the order does not say it, so it is shown as not known. The deliveries themselves are read.',
                'حتى أودو 15 لا يذكره الأمر، فيظهر غير معروف. أما التسليمات نفسها فتُقرأ.',
            ]),
            self::fact('received', 'purchase.order', ['How much of a purchase order has arrived', 'مقدار ما وصل من أمر الشراء'], [
                [['receipt_status'], '16.0', null],
            ], without: [
                'Up to Odoo 15 the order does not say it, so it is shown as not known. The receipts themselves are read.',
                'حتى أودو 15 لا يذكره الأمر، فيظهر غير معروف. أما الاستلامات نفسها فتُقرأ.',
            ]),
            self::fact('purchase_discount', 'purchase.order.line', ['The discount on a line of a purchase order', 'الخصم على بند أمر الشراء'], [
                [['discount'], '17.0', null],
            ], without: [
                'Up to Odoo 16 a purchase order has no field for it. The price on the line is the one that was agreed.',
                'حتى أودو 16 لا حقل له في أمر الشراء، والسعر في البند هو السعر المتفق عليه.',
            ]),
            self::fact('place_warehouse', 'stock.location', ['The warehouse a storage place belongs to', 'المستودع الذي يتبعه موقع التخزين'], [
                [['warehouse_id'], '15.0', null],
            ], without: [
                'Odoo 14 does not say it. It is found from the place each warehouse begins at.',
                'لا يذكره أودو 14، فيُعرف من الموقع الذي يبدأ عنده كل مستودع.',
            ]),
            self::fact('registration_abroad', 'account.fiscal.position', ['A tax number in another country', 'الرقم الضريبي في بلد آخر'], [
                [['foreign_vat'], '15.0', null],
            ], without: [
                'Odoo 14 has no field for it. It can be recorded in the legal centre.',
                'لا حقل له في أودو 14، ويمكن تسجيله في المركز القانوني.',
            ]),
            self::fact('mobile', 'res.partner', ['A mobile number beside the telephone number', 'رقم جوال إلى جانب رقم الهاتف'], [
                [['mobile'], '14.0', '18.0'],
            ], without: [
                'From Odoo 19 on a contact has one telephone number only.',
                'منذ أودو 19 لجهة الاتصال رقم هاتف واحد فقط.',
            ]),
        ];
    }

    /**
     * @param  array{0: string, 1: string}  $what
     * @param  non-empty-list<array{0: non-empty-list<string>, 1: string, 2: ?string}>  $names
     * @param  array{0: string, 1: string}|null  $note
     * @param  array{0: string, 1: string}|null  $without
     * @return array<string, mixed>
     */
    private static function fact(string $key, string $model, array $what, array $names, ?array $note = null, ?array $without = null, bool $ofModel = false): array
    {
        return [
            'key' => $key,
            'model' => $model,
            'of_model' => $ofModel,
            'what' => $what,
            'names' => array_map(static fn (array $name): array => ['names' => $name[0], 'from' => $name[1], 'to' => $name[2]], $names),
            'note' => $note,
            'without' => $without,
        ];
    }
}
