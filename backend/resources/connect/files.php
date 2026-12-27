<?php

declare(strict_types=1);

/*
| The kinds of table that come with the platform, for what many bring by hand. Each is a shape that is only waiting for
| the names of the columns:
|
|   dataset     what its lines are
|   source      the kind of source it is brought to
|   key         the field of `headings.php` whose names number the whole of it, `line` where each line has its own number,
|               `together` where the day, the campaign and the like number it together (`Shape::NATURAL`)
|   asks        what a person says where no column does
|   fixed       what is the same for every line
|   columns     field => example, in the order of the template. A list of fields first in `needs` has to be there
|   children    one or more rows each line brings: dataset, `fixed`, and `columns` as field => [names in both languages, example, more]
|               where `more` holds `words` (theirs => ours), `or` (columns that say it on a line that leaves the first empty),
|               `plus` (a column whose amount was taken off this one), `minus` (it is written without the sign it has) and
|               `again` (the column says another field of the line too)
|   about       of a child: what `for_key` names, where its column is one of these. Otherwise it is what `fixed` says
|   sums        an amount of the whole that is what a field of its lines comes to, where no column says it; `of` takes those
|               of one kind alone
|
| The names of the columns of a child stand here, because `amount` alone does not say whether it is a fee or freight.
| Everything in the examples is invented.
*/

// What stands in a report of payments. The number of the payment comes first: that of an order can be given in two shops.
$payments = ['payment id', 'payment_id', 'charge id', 'رقم الدفعة', 'معرف الدفعة'];
$named = array_fill_keys($payments, 'charge');
$orders = ['order number', 'order id', 'order no', 'order reference', 'merchant reference', 'reference id', 'رقم الطلب'];
$reserved = ['reserved amount', 'المبلغ المحجوز'];
$currency = [['currency', 'العملة'], 'SAR'];
$onDay = [['sale/refund date', 'transaction date', 'payment date', 'date', 'تاريخ العملية'], '2027-01-29'];

return [
    'bank' => [
        'dataset' => 'movements', 'source' => 'bank_account', 'key' => 'line', 'fixed' => ['state' => 'booked', 'kind' => 'unknown'],
        'columns' => ['booked_on' => '2027-01-31', 'value_on' => '2027-01-31', 'about' => 'Transfer from an invented shop', 'reference' => 'INV-1001', 'amount' => '125.50', 'currency' => 'KWD', 'balance_after' => '1125.50', 'state' => 'booked'],
        'needs' => ['booked_on', 'amount'],
    ],
    'supplier_prices' => [
        'dataset' => 'listings', 'source' => 'table', 'fixed' => ['state' => 'live'],
        'columns' => ['product_key' => 'ABC-1', 'sku' => 'ABC-1', 'barcode' => '6290000000017', 'name' => 'Invented lamp', 'brand' => 'Invented', 'category' => 'Lamps', 'price' => '12.40', 'currency' => 'USD', 'stock' => '300'],
        'needs' => ['product_key', 'price'],
    ],
    'landed_costs' => [
        'dataset' => 'freights', 'source' => 'table', 'key' => 'shipment', 'asks' => ['key', 'booked_on'], 'fixed' => ['mode' => 'unknown', 'state' => 'unknown'],
        'columns' => ['booked_on' => '2027-01-10', 'mode' => 'sea', 'carrier' => 'Invented Lines', 'origin' => 'Shenzhen', 'destination' => 'Shuwaikh', 'incoterm' => 'FOB', 'arrived_on' => '2027-02-18', 'weight_kg' => '820', 'volume_m3' => '4.2'],
        'needs' => [],
        'children' => [
            ['dataset' => 'freight_lines', 'columns' => ['sku' => [['sku', 'item code', 'رمز المنتج', 'كود الصنف'], 'ABC-1'], 'quantity' => [['quantity', 'qty', 'الكمية'], '300'], 'unit_price' => [['unit price', 'fob price', 'price', 'سعر الوحدة'], '12.40'], 'purchase_number' => [['po number', 'purchase order', 'رقم أمر الشراء'], 'PO-77']]],
            ['dataset' => 'freight_costs', 'fixed' => ['kind' => 'freight', 'by' => 'weight'], 'columns' => ['amount' => [['freight', 'freight cost', 'shipping cost', 'أجرة النقل', 'الشحن'], '640']]],
            ['dataset' => 'freight_costs', 'fixed' => ['kind' => 'insurance', 'by' => 'value'], 'columns' => ['amount' => [['insurance', 'التأمين'], '45']]],
            ['dataset' => 'freight_costs', 'fixed' => ['kind' => 'duty', 'by' => 'value'], 'columns' => ['amount' => [['duty', 'customs duty', 'customs', 'الرسوم الجمركية', 'الجمارك'], '186']]],
            ['dataset' => 'freight_costs', 'fixed' => ['kind' => 'clearance'], 'columns' => ['amount' => [['clearance', 'customs clearance', 'التخليص', 'التخليص الجمركي'], '90']]],
            ['dataset' => 'freight_costs', 'fixed' => ['kind' => 'inland'], 'columns' => ['amount' => [['inland', 'local transport', 'trucking', 'النقل الداخلي'], '60']]],
            ['dataset' => 'freight_costs', 'fixed' => ['kind' => 'tax'], 'columns' => ['amount' => [['vat', 'import vat', 'ضريبة الاستيراد', 'ضريبة القيمة المضافة'], '195']]],
            ['dataset' => 'freight_costs', 'fixed' => ['kind' => 'other'], 'columns' => ['amount' => [['other costs', 'other', 'تكاليف أخرى'], '15']]],
        ],
    ],
    'carrier_parcels' => [
        'dataset' => 'parcels', 'source' => 'carrier', 'key' => 'parcel', 'fixed' => ['direction' => 'out', 'state' => 'unknown'],
        'columns' => [
            'made_at' => '2027-01-28 09:00', 'order_number' => '1001', 'state' => 'delivered', 'picked_at' => '2027-01-28 17:00', 'delivered_at' => '2027-01-29 19:30', 'promised_on' => '2027-01-30', 'country' => 'KW', 'city' => 'Salmiya', 'zone' => 'KW-3',
            'tries' => '1', 'pieces' => '1', 'weight_grams' => '850', 'price' => '1.25', 'currency' => 'KWD', 'cod_amount' => '18.50', 'cod_currency' => 'KWD', 'cod_collected_at' => '2027-01-29 19:30', 'carrier' => 'invented-express', 'failure' => '',
        ],
        'needs' => ['made_at'],
    ],
    'stock_count' => [
        'dataset' => 'stock', 'source' => 'warehouse', 'asks' => ['on_day'], 'fixed' => ['place_kind' => 'own'],
        'columns' => [
            'on_day' => '2027-01-31', 'place_key' => 'A', 'product_key' => 'ABC-1', 'sku' => 'ABC-1', 'barcode' => '6290000000017', 'lot' => 'L-9', 'expires_on' => '2027-12-31', 'unit' => 'piece', 'on_hand' => '40', 'free' => '34', 'reserved' => '4', 'damaged' => '2', 'coming' => '100', 'unit_value' => '2.15', 'currency' => 'KWD',
        ],
        'needs' => ['sku', 'on_hand'],
    ],
    'shop_orders' => [
        'dataset' => 'orders', 'source' => 'store', 'key' => 'order_number', 'fixed' => ['state' => 'unknown'],
        'columns' => [
            'placed_at' => '2027-01-28 09:00', 'number' => '1001', 'state' => 'delivered', 'payment_state' => 'paid', 'pay_way' => 'cod', 'country' => 'KW', 'city' => 'Salmiya', 'customer' => 'customer-77', 'coupon' => '', 'currency' => 'KWD',
            'goods' => '18.50', 'reduction' => '1.50', 'shipping' => '1.25', 'tax' => '0.00', 'total' => '18.25',
        ],
        'needs' => ['placed_at', 'total'],
        'children' => [
            ['dataset' => 'order_lines', 'columns' => [
                'sku' => [['sku', 'item code', 'رمز المنتج', 'كود الصنف'], 'ABC-1'], 'name' => [['product name', 'item', 'product', 'اسم المنتج', 'الصنف'], 'Invented lamp'], 'quantity' => [['quantity', 'qty', 'الكمية'], '1'],
                'unit_price' => [['unit price', 'item price', 'price', 'سعر الوحدة'], '18.50'], 'total' => [['line total', 'إجمالي السطر'], '18.50'],
            ]],
        ],
    ],
    'purchase_orders' => [
        'dataset' => 'supplies', 'source' => 'table', 'key' => 'supply', 'asks' => ['ordered_on'], 'fixed' => ['state' => 'unknown'],
        'columns' => ['ordered_on' => '2027-01-05', 'supplier_name' => 'Invented maker', 'state' => 'ordered', 'promised_on' => '2027-01-25', 'received_on' => '', 'currency' => 'USD', 'terms_days' => '30'],
        'needs' => [], 'sums' => ['total' => 'supply_lines.total'],
        'children' => [
            ['dataset' => 'supply_lines', 'columns' => [
                'sku' => [['sku', 'item code', 'رمز المنتج', 'كود الصنف'], 'ABC-1'], 'name' => [['product name', 'item', 'product', 'اسم المنتج', 'الصنف'], 'Invented lamp'], 'quantity' => [['ordered quantity', 'quantity', 'qty', 'الكمية المطلوبة', 'الكمية'], '300'],
                'received' => [['received quantity', 'received', 'الكمية المستلمة', 'المستلم'], '290'], 'refused' => [['refused quantity', 'rejected', 'refused', 'الكمية المرفوضة', 'المرفوض'], '10'], 'unit_price' => [['unit price', 'unit cost', 'price', 'سعر الوحدة'], '3.40'], 'total' => [['line total', 'amount', 'total', 'إجمالي السطر', 'الإجمالي'], '1020.00'],
            ]],
        ],
    ],
    'cod_statement' => [
        'dataset' => 'payouts', 'source' => 'carrier', 'key' => 'payout', 'asks' => ['key', 'made_on'], 'fixed' => ['state' => 'paid'],
        'columns' => ['made_on' => '2027-01-31', 'currency' => 'KWD', 'state' => 'paid'], 'needs' => [], 'sums' => ['amount' => 'payout_items.net'],
        'children' => [
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'cod', 'for_kind' => 'parcel'], 'columns' => [
                'for_key' => [['awb', 'tracking number', 'tracking no', 'waybill', 'shipment number', 'parcel', 'رقم الشحنة', 'رقم البوليصة'], 'AWB-5001'], 'amount' => [['cod', 'cod amount', 'collected amount', 'cash collected', 'amount', 'مبلغ التحصيل', 'المبلغ المحصل', 'المبلغ'], '18.50'],
                'fee' => [['delivery fee', 'fee', 'fees', 'charges', 'رسوم التوصيل', 'أجرة التوصيل', 'الرسوم'], '1.25'], 'net' => [['net', 'net amount', 'net payable', 'الصافي', 'صافي المبلغ'], '17.25'], 'on_day' => [['delivery date', 'delivered on', 'collection date', 'تاريخ التسليم', 'تاريخ التحصيل'], '2027-01-28'],
            ]],
        ],
    ],
    'gateway_settlement' => [
        'dataset' => 'payouts', 'source' => 'payment_account', 'key' => 'payout', 'asks' => ['key', 'made_on'], 'fixed' => ['state' => 'paid'],
        'columns' => ['made_on' => '2027-01-31', 'currency' => 'SAR'], 'needs' => [], 'sums' => ['amount' => 'payout_items.net', 'held_back' => ['sum' => 'payout_items.amount', 'of' => 'reserve', 'minus' => true]],
        'children' => [
            ['dataset' => 'payout_items', 'fixed' => ['for_kind' => 'order'], 'about' => $named, 'columns' => [
                // Below the payments stand the lines of the whole payout. They name themselves in the column of the product or of the store.
                'kind' => [['type', 'transaction type', 'operation', 'نوع العملية', 'النوع'], 'sale', ['or' => ['product type', 'store', 'merchant name'], 'words' => [
                    'sale' => 'charge', 'sales' => 'charge', 'payment' => 'charge', 'capture' => 'charge', 'بيع' => 'charge', 'دفعة' => 'charge', 'refund' => 'refund', 'partial refund' => 'refund', 'استرداد' => 'refund', 'chargeback' => 'dispute', 'chargeback reversed' => 'dispute',
                    'correction' => 'adjustment', 'payout fee' => 'fee', 'released reserved amount' => 'release', 'direct transfer' => 'other', 'capital principle' => 'other', 'capital fee' => 'other', 'capital advance' => 'other', 'other charges' => 'other',
                ]]],
                'for_key' => [[...$payments, ...$orders], 'pay-1001'],
                'order_number' => [$orders, '1001'],
                'amount' => [['order amount', 'transaction amount', 'gross amount', 'gross', 'amount', 'قيمة العملية', 'المبلغ'], '200.00', ['or' => ['transferred amount', 'net amount', 'net', 'net payable', 'الصافي', 'صافي المبلغ']]],
                'fee' => [['total deduction', 'total fees', 'total fee', 'fees', 'fee', 'commission', 'الرسوم', 'إجمالي الرسوم'], '7.35'],
                'net' => [['transferred amount', 'net amount', 'net', 'net payable', 'الصافي', 'صافي المبلغ'], '173.38', ['plus' => $reserved]],
                'currency' => $currency, 'on_day' => $onDay,
            ]],
            // What is kept of a payment for later is a line of its own, so that the payment comes to what it brought.
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'reserve', 'for_kind' => 'order'], 'about' => $named, 'columns' => [
                'for_key' => [[...$payments, ...$orders], 'pay-1001'], 'order_number' => [$orders, '1001'], 'amount' => [$reserved, '19.27', ['minus' => true]], 'net' => [$reserved, '19.27', ['minus' => true, 'again' => true]],
                'currency' => $currency, 'on_day' => $onDay,
            ]],
        ],
    ],
    'marketplace_settlement' => [
        'dataset' => 'payouts', 'source' => 'marketplace', 'key' => 'payout', 'asks' => ['key', 'made_on'], 'fixed' => ['state' => 'paid'],
        'columns' => ['made_on' => '2027-01-31', 'covers_from' => '2027-01-01', 'covers_to' => '2027-01-31', 'currency' => 'AED', 'state' => 'paid'], 'needs' => [], 'sums' => ['amount' => 'payout_items.amount'],
        'children' => [
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'charge', 'for_kind' => 'order'], 'columns' => ['for_key' => [['order number', 'order id', 'order no', 'رقم الطلب'], '1001'], 'amount' => [['sales', 'item price', 'gross sales', 'product sales', 'المبيعات', 'قيمة المبيعات'], '200.00']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'refund', 'for_kind' => 'order'], 'columns' => ['for_key' => [['order number', 'order id', 'order no', 'رقم الطلب'], '1001'], 'amount' => [['refunds', 'refund', 'المبالغ المردودة', 'المرتجعات'], '0']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'commission', 'for_kind' => 'order'], 'columns' => ['for_key' => [['order number', 'order id', 'order no', 'رقم الطلب'], '1001'], 'amount' => [['commission', 'referral fee', 'selling fee', 'العمولة'], '-30.00']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'fulfilment', 'for_kind' => 'order'], 'columns' => ['for_key' => [['order number', 'order id', 'order no', 'رقم الطلب'], '1001'], 'amount' => [['fulfilment fee', 'fulfillment fee', 'رسوم التجهيز'], '-12.00']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'shipping', 'for_kind' => 'order'], 'columns' => ['for_key' => [['order number', 'order id', 'order no', 'رقم الطلب'], '1001'], 'amount' => [['shipping', 'shipping fee', 'رسوم الشحن'], '-8.00']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'advertising'], 'columns' => ['amount' => [['advertising', 'ads', 'sponsored', 'الإعلانات'], '0']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'storage'], 'columns' => ['amount' => [['storage', 'storage fee', 'رسوم التخزين'], '0']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'tax', 'for_kind' => 'order'], 'columns' => ['for_key' => [['order number', 'order id', 'order no', 'رقم الطلب'], '1001'], 'amount' => [['tax', 'vat', 'vat on fees', 'الضريبة'], '-2.50']]],
            ['dataset' => 'payout_items', 'fixed' => ['kind' => 'other'], 'columns' => ['amount' => [['other', 'adjustment', 'adjustments', 'أخرى', 'تعديلات'], '0']]],
        ],
    ],
    'ad_report' => [
        'dataset' => 'ad_days', 'source' => 'ad_account', 'key' => 'together', 'fixed' => [],
        'columns' => ['on_day' => '2027-01-31', 'campaign_key' => 'Invented campaign', 'set_key' => '', 'ad_key' => '', 'country' => 'KW', 'device' => 'mobile', 'currency' => 'KWD', 'spend' => '12.50', 'shown' => '4100', 'clicks' => '96', 'link_clicks' => '80', 'views' => '900'],
        'needs' => ['on_day', 'campaign_key'],
        'children' => [
            ['dataset' => 'ad_claims', 'fixed' => ['action' => 'purchase'], 'columns' => [
                'number' => [['purchases', 'orders', 'conversions', 'complete payment', '14 day total orders (#)', '7 day total orders (#)', 'المشتريات', 'عمليات الشراء', 'الطلبات', 'التحويلات'], '3'],
                'value' => [['purchase value', 'conversion value', 'sales', 'revenue', '14 day total sales', '7 day total sales', 'قيمة المشتريات', 'قيمة التحويلات', 'المبيعات'], '41.25'],
            ]],
        ],
    ],
    'web_report' => [
        'dataset' => 'web_days', 'source' => 'web_property', 'fixed' => [],
        'columns' => ['on_day' => '2027-01-31', 'source' => 'google', 'medium' => 'cpc', 'campaign' => 'Invented campaign', 'channel' => 'Paid Search', 'country' => 'KW', 'device' => 'mobile', 'visits' => '120', 'people' => '101', 'new_people' => '60', 'carts' => '21', 'checkouts' => '11', 'purchases' => '5', 'value' => '88.25', 'currency' => 'KWD'],
        'needs' => ['on_day', 'visits'],
    ],
    'cloud_invoice' => [
        'dataset' => 'cost_lines', 'source' => 'system', 'fixed' => ['category' => 'other', 'kind' => 'usage'],
        'columns' => ['on_day' => '2027-01-01', 'to_day' => '2027-01-31', 'service' => 'Invented servers', 'project_key' => 'shop', 'resource_key' => 'srv-1', 'region' => 'eu-1', 'category' => 'compute', 'used' => '744', 'unit' => 'hours', 'amount' => '58.20', 'currency' => 'EUR', 'bill' => 'R-2027-01'],
        'needs' => ['on_day', 'service', 'amount'],
    ],
    'subscribers' => [
        'dataset' => 'subscriptions', 'source' => 'system', 'key' => 'line', 'fixed' => ['state' => 'unknown'],
        'columns' => ['customer' => 'customer-77', 'plan_key' => 'pro', 'state' => 'active', 'started_at' => '2026-11-01', 'ends_at' => '2027-11-01', 'ended_at' => '', 'seats' => '5', 'price' => '49.00', 'currency' => 'USD', 'every' => 'month', 'project_key' => 'invented-app'],
        'needs' => ['started_at'],
    ],
    'trial_balance' => [
        'dataset' => 'ledger_balances', 'source' => 'system', 'asks' => ['on_day'], 'fixed' => [],
        'columns' => ['on_day' => '2027-01-31', 'account_code' => '4000', 'account_name' => 'Sales', 'account_kind' => 'income', 'debit' => '0', 'credit' => '12500.00', 'currency' => 'KWD'],
        'needs' => ['account_code', 'debit', 'credit'],
    ],
    'postings' => [
        'dataset' => 'ledger_entries', 'source' => 'system', 'key' => 'entry', 'fixed' => ['state' => 'posted'],
        'columns' => ['on_day' => '2027-01-31', 'number' => 'JV-14', 'about' => 'Sales of the day', 'state' => 'posted'], 'needs' => ['on_day'],
        'children' => [
            ['dataset' => 'ledger_lines', 'fixed' => [], 'columns' => [
                'account_code' => [['account code', 'account', 'code', 'gl code', 'رمز الحساب', 'رقم الحساب', 'الحساب'], '4000'], 'account_name' => [['account name', 'اسم الحساب'], 'Sales'], 'account_kind' => [['account type', 'نوع الحساب'], 'income'],
                'debit' => [['debit', 'debit amount', 'مدين'], '0'], 'credit' => [['credit', 'credit amount', 'دائن'], '420.00'],
            ]],
        ],
    ],
];
