<?php

declare(strict_types=1);

/**
 * Magento and Adobe Commerce on a server of the owner's own choice. Only the fields named here are asked for: neither a
 * name nor a street of a customer ever leaves the store.
 */
$list = static fn (string $path, string $fields, array $where, ?string $by = null): array => ['path' => "/rest/V1/{$path}", 'query' => [
    ...array_merge(...array_map(static fn (int $at, array $one): array => [
        "searchCriteria[filter_groups][{$at}][filters][0][field]" => $one[0], "searchCriteria[filter_groups][{$at}][filters][0][condition_type]" => $one[1], "searchCriteria[filter_groups][{$at}][filters][0][value]" => $one[2],
    ], array_keys($where), $where)),
    ...$by === null ? [] : ['searchCriteria[sortOrders][0][field]' => $by, 'searchCriteria[sortOrders][0][direction]' => 'ASC'],
    'searchCriteria[currentPage]' => '{page}', 'searchCriteria[pageSize]' => '{size}', 'fields' => "items[{$fields}],total_count",
], 'size' => 100];
$pages = ['kind' => 'number', 'param' => 'searchCriteria[currentPage]', 'from' => 1, 'of' => 'total_count', 'of_is' => 'rows'];
$inOrder = $pages + ['sorted_by' => 'updated_at'];
$changed = ['by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'Y-m-d H:i:s'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60], 'zone' => 'UTC'];
$order = 'entity_id,increment_id,state,status,store_id,created_at,updated_at,order_currency_code,subtotal,discount_amount,shipping_amount,tax_amount,grand_total,total_paid,total_refunded,coupon_code,customer_email,payment[method],extension_attributes[shipping_assignments[shipping[address[country_id,city]]]],items[item_id,parent_item_id,product_id,sku,name,price,qty_ordered,qty_refunded,row_total,discount_amount,tax_amount]';

return [
    'key' => 'magento', 'version' => 1, 'names' => ['en' => 'Magento / Adobe Commerce', 'ar' => 'ماجنتو / أدوبي كومرس'], 'area' => 'commerce',
    'api' => ['version' => 'V1', 'read_on' => '2026-12-26', 'documents' => [
        'signing_in' => 'https://developer.adobe.com/commerce/webapi/get-started/authentication/gs-authentication-token', 'searching' => 'https://developer.adobe.com/commerce/webapi/rest/use-rest/performing-searches/',
        'fields' => 'https://developer.adobe.com/commerce/webapi/rest/use-rest/retrieve-filtered-responses/', 'integration' => 'https://experienceleague.adobe.com/en/docs/commerce-admin/systems/integrations',
        'orders' => 'https://github.com/magento/magento2/blob/2.4-develop/app/code/Magento/Sales/Api/Data/OrderInterface.php', 'rights' => 'https://github.com/magento/magento2/blob/2.4-develop/app/code/Magento/Sales/etc/webapi.xml', 'stock' => 'https://github.com/magento/inventory/blob/develop/InventoryApi/etc/webapi.xml',
    ]],
    'settings' => [['key' => 'store', 'is' => 'host', 'names' => ['en' => "Name of the store's server", 'ar' => 'اسم خادم المتجر'], 'says' => ['en' => 'Without https:// and without what follows the name.', 'ar' => 'من دون https:// ومن دون ما يلي الاسم.'], 'example' => 'shop.my-company.example']],
    'hosts' => ['{own:store}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Access Token of the integration', 'ar' => 'رمز الوصول (Access Token) للتكامل']]],
        'reads' => [],
        'wide' => ['en' => 'In Magento the right to see products or discounts is also the right to change them. The other rights only read. Nothing is written from here.', 'ar' => 'في ماجنتو، صلاحية عرض المنتجات أو الخصومات هي نفسها صلاحية تعديلها، أما بقية الصلاحيات فللقراءة فقط. لا نكتب شيئاً من هنا.'],
        'ends' => null,
        'how' => [
            'en' => 'In the admin of the store open System, Integrations and add one. Under API choose Custom and tick only: Sales, Operations, Orders, View; Credit Memos; Catalog, Products; Stores, Settings; and, where wanted, Marketing, Cart Price Rules and Inventory, Sources. Save, activate, and copy the Access Token. From version 2.4.4 on, Stores, Configuration, Services, OAuth has to allow the access token to be used alone.',
            'ar' => 'في لوحة إدارة المتجر افتح System ثم Integrations وأضف تكاملاً جديداً. في تبويب API اختر Custom وحدد فقط: عرض الطلبات ضمن Sales، وCredit Memos، وProducts ضمن Catalog، وSettings ضمن Stores، ومعها إن رغبت Cart Price Rules ضمن Marketing وSources ضمن Inventory. احفظ ثم فعّل التكامل وانسخ Access Token. ابتداءً من الإصدار 2.4.4 يجب السماح باستخدام الرمز وحده من Stores ثم Configuration ثم Services ثم OAuth.',
        ],
    ],
    'probe' => ['path' => '/rest/V1/orders', 'query' => ['searchCriteria[pageSize]' => '1', 'fields' => 'total_count'], 'must' => ['total_count']],
    // Each store view keeps its own language, clock and orders.
    'sources' => ['kind' => 'store', 'is_one_everywhere' => false, 'list' => ['ask' => ['path' => '/rest/V1/store/storeConfigs', 'query' => ['fields' => 'id,code,base_currency_code,timezone']], 'rows' => '', 'key' => 'id', 'name' => 'code', 'currency' => 'base_currency_code', 'zone' => 'timezone']],
    'limits' => ['every_ms' => 700, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => [],
    'datasets' => [
        'orders' => [
            'ask' => $list('orders', $order, [['updated_at', 'gteq', '{since}'], ['store_id', 'eq', '{source}']], 'updated_at'), 'pages' => $inOrder, 'rows' => 'items', ...$changed,
            'shape' => 'magento_order',
            'map' => [
                'key' => 'entity_id', 'seen_at' => 'updated_at', 'number' => 'increment_id', 'placed_at' => 'created_at',
                'state' => ['state', 'one_of' => ['new' => 'placed', 'pending_payment' => 'placed', 'payment_review' => 'placed', 'holded' => 'confirmed', 'processing' => 'processing', 'complete' => 'completed', 'closed' => 'returned', 'canceled' => 'cancelled'], 'else' => 'unknown'],
                'said_state' => 'status', 'payment_state' => ['@paid', 'one_of' => ['unpaid' => 'unpaid', 'partly_paid' => 'partly_paid', 'paid' => 'paid', 'partly_refunded' => 'partly_refunded', 'refunded' => 'refunded'], 'else' => 'unknown'],
                'pay_way' => ['payment.method', 'one_of' => ['cashondelivery' => 'cod', 'banktransfer' => 'bank', 'checkmo' => 'other', 'purchaseorder' => 'later', 'free' => 'other'], 'else' => 'unknown'],
                'currency' => 'order_currency_code', 'goods' => ['subtotal', 'money'], 'reduction' => ['sum_of' => ['-discount_amount'], 'money'], 'shipping' => ['shipping_amount', 'money'], 'tax' => ['tax_amount', 'money'], 'total' => ['grand_total', 'money'], 'is_tax_inside' => ['is' => false],
                'coupon' => 'coupon_code', 'country' => 'extension_attributes.shipping_assignments[0].shipping.address.country_id', 'city' => 'extension_attributes.shipping_assignments[0].shipping.address.city', 'customer' => ['customer_email', 'person:customer'],
            ],
            'with' => ['order_lines' => ['rows' => 'items', 'map' => [
                'key' => 'item_id', 'product_key' => 'product_id', 'sku' => 'sku', 'name' => 'name', 'quantity' => 'qty_ordered', 'returned_quantity' => 'qty_refunded', 'unit_price' => ['price', 'money'],
                'reduction' => ['discount_amount', 'money'], 'tax' => ['tax_amount', 'money'], 'total' => ['sum_of' => ['row_total', '-discount_amount'], 'money'],
            ]]],
            'one' => ['path' => '/rest/V1/orders/{key}', 'query' => ['fields' => $order], 'rows' => '', 'one_row' => true],
            'gaps' => ['pay_way' => 'The name an extension gave its way to pay; only those that come with Magento are known.', 'payment_state' => 'From the sums written down in the store: an invoice made by hand counts as paid.', 'delivered_at' => 'Magento does not know when a parcel arrived.'],
        ],
        'returns' => [
            'ask' => $list('creditmemos', 'entity_id,order_id,store_id,state,created_at,updated_at,order_currency_code,grand_total,shipping_amount,adjustment_negative,items[entity_id,order_item_id,sku,qty,row_total]', [['updated_at', 'gteq', '{since}'], ['store_id', 'eq', '{source}']], 'updated_at'), 'pages' => $inOrder, 'rows' => 'items', ...$changed,
            'shape' => 'magento_order',
            'map' => [
                'key' => 'entity_id', 'seen_at' => 'updated_at', 'order_key' => 'order_id', 'kind' => ['is' => 'refund'], 'stage' => ['state', 'one_of' => ['1' => 'approved', '2' => 'refunded', '3' => 'refused'], 'else' => 'unknown'],
                'currency' => 'order_currency_code', 'amount' => ['grand_total', 'money'], 'shipping_back' => ['shipping_amount', 'money'], 'fee' => ['adjustment_negative', 'money'], 'made_at' => 'created_at',
            ],
            'with' => ['return_lines' => ['rows' => 'items', 'map' => ['key' => 'entity_id', 'line_key' => 'order_item_id', 'sku' => 'sku', 'quantity' => 'qty', 'amount' => ['row_total', 'money']]]],
            'gaps' => ['stage' => 'Written down in the store. Whether the payment company paid it back is told by that company.', 'reason' => 'Not told.'],
        ],
        'listings' => [
            'ask' => $list('products', 'id,sku,name,price,status,visibility,type_id,weight,created_at,updated_at', [['store_id', 'eq', '{source}']]), 'pages' => $pages, 'rows' => 'items', 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 360, 'usual' => 1440], 'zone' => 'UTC',
            'then' => ['stock' => ['path' => '/rest/V1/inventory/source-items', 'query' => ['searchCriteria[filter_groups][0][filters][0][field]' => 'sku', 'searchCriteria[filter_groups][0][filters][0][condition_type]' => 'eq', 'searchCriteria[filter_groups][0][filters][0][value]' => '{key}', 'fields' => 'items[quantity]'], 'rows' => 'items', 'only_if' => 'sku']],
            'map' => [
                'key' => 'sku', 'seen_at' => 'updated_at', 'product_key' => 'id', 'sku' => 'sku', 'name' => 'name', 'state' => ['status', 'one_of' => ['1' => 'live', '2' => 'hidden'], 'else' => 'unknown'], 'price' => ['price', 'money'], 'currency' => ['source'],
                'stock' => ['sum_of' => ['@stock[*].quantity'], 'decimal'],
            ],
            'gaps' => ['price' => 'The usual one: a special price of a span of days and the prices of groups of customers are not read.', 'stock' => 'What lies in all stores together, with what is already sold and not yet sent.'],
        ],
        'promotions' => [
            'ask' => $list('salesRules/search', 'rule_id,name,is_active,from_date,to_date,simple_action,discount_amount,times_used,uses_per_coupon,simple_free_shipping', []), 'pages' => $pages, 'rows' => 'items', 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 1440],
            'map' => [
                'key' => 'rule_id', 'name' => 'name', 'kind' => ['simple_action', 'one_of' => ['by_percent' => 'percent', 'by_fixed' => 'amount', 'cart_fixed' => 'amount', 'buy_x_get_y' => 'bundle'], 'else' => 'other'], 'value' => 'discount_amount', 'currency' => ['source'],
                'starts_at' => ['from_date', 'moment:Y-m-d'], 'ends_at' => ['to_date', 'moment:Y-m-d'], 'used' => 'times_used', 'state' => ['is_active', 'one_of' => ['true' => 'running', 'false' => 'off']],
            ],
            'gaps' => ['code' => 'One rule may have thousands of codes, and they are not read. The code that was used stands on the order.', 'ends_at' => 'The beginning of the last day, which still counts.', 'state' => 'Whether it is switched on; its days stand beside it.'],
        ],
    ],
    'gaps' => [
        'en' => ['What the payment company keeps and pays out: connect that company', 'The parts of a set: the set is one line', 'Special prices, prices of groups and the codes of a discount', 'Test orders: Magento does not mark them'],
        'ar' => ['ما تقتطعه شركة الدفع وما تحوّله: اربط تلك الشركة', 'مكونات المجموعة: تظهر المجموعة بنداً واحداً', 'الأسعار الخاصة وأسعار مجموعات العملاء ورموز الخصم', 'الطلبات التجريبية: لا تميّزها ماجنتو'],
    ],
    'costs' => null,
];
