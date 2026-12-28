<?php

declare(strict_types=1);

/**
 * WooCommerce, on the server of its owner. Its interface is the same everywhere and its host is not: it is asked only
 * once a second person approved the name. All amounts of an order are without tax but its `total`.
 */
return [
    'key' => 'woocommerce', 'version' => 1, 'names' => ['en' => 'WooCommerce', 'ar' => 'ووكومرس'], 'area' => 'commerce',
    'api' => ['version' => 'wc/v3', 'read_on' => '2026-12-26', 'documents' => [
        'authentication' => 'https://developer.woocommerce.com/docs/apis/rest-api/authentication/', 'orders' => 'https://developer.woocommerce.com/docs/apis/rest-api/v3/orders/', 'refunds' => 'https://developer.woocommerce.com/docs/apis/rest-api/v3/refunds/',
        'products' => 'https://developer.woocommerce.com/docs/apis/rest-api/v3/products/', 'coupons' => 'https://developer.woocommerce.com/docs/apis/rest-api/v3/coupons/', 'store' => 'https://developer.woocommerce.com/docs/apis/rest-api/v3/system-status/', 'webhooks' => 'https://developer.woocommerce.com/docs/apis/rest-api/v3/webhooks/',
    ]],
    'settings' => [['key' => 'store', 'is' => 'host', 'names' => ['en' => 'Name of the store\'s server', 'ar' => 'اسم خادم المتجر'], 'says' => ['en' => 'Without https:// and without what follows the name.', 'ar' => 'من دون https:// ومن دون ما يلي الاسم.'], 'example' => 'shop.my-company.example']],
    'hosts' => ['{own:store}'],
    'auth' => [
        'kind' => 'basic',
        'secrets' => [
            ['key' => 'consumer_key', 'names' => ['en' => 'Consumer key', 'ar' => 'مفتاح العميل (Consumer key)']],
            ['key' => 'consumer_secret', 'names' => ['en' => 'Consumer secret', 'ar' => 'سر العميل (Consumer secret)']],
        ],
        'reads' => ['read'],
        'ends' => null,
        'how' => [
            'en' => 'In WordPress open WooCommerce, Settings, Advanced, REST API and add a key. Choose as its user somebody who may manage the store, and "Read" as its permission: WooCommerce does not tell us how far a key reaches, so nothing else may be chosen. Copy the consumer key and the consumer secret. The store must answer under https at the root of its server.',
            'ar' => 'في ووردبريس افتح WooCommerce ثم الإعدادات ثم متقدم ثم REST API وأضف مفتاحاً. اختر له مستخدماً يملك إدارة المتجر، واجعل الصلاحية «قراءة» فقط، فووكومرس لا يخبرنا بمدى صلاحية المفتاح. انسخ مفتاح العميل وسره. يجب أن يعمل المتجر عبر https وعلى جذر الخادم مباشرة.',
        ],
    ],
    'probe' => ['path' => '/wp-json/wc/v3/data/currencies/current', 'must' => ['code'], 'name' => 'code'],
    'sources' => ['kind' => 'store', 'is_one_everywhere' => true, 'one' => ['ask' => ['path' => '/wp-json/wc/v3/system_status', 'query' => ['_fields' => 'environment,settings']], 'key' => 'environment.site_url', 'name' => 'environment.site_url', 'currency' => 'settings.currency']],
    // Nothing is told of a limit; it is somebody's own server.
    'limits' => ['every_ms' => 700, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'code', 'is' => 'error_inside', 'says' => 'code', 'words' => ['woocommerce_rest_cannot_view' => 'not_allowed', 'woocommerce_rest_authentication_error' => 'authority_ended', 'rest_forbidden' => 'not_allowed', 'rest_no_route' => 'gone', 'rest_invalid_param' => 'bad_question', 'woocommerce_rest_shop_order_invalid_id' => 'gone']]]],
    'datasets' => [
        'orders' => [
            'ask' => ['path' => '/wp-json/wc/v3/orders', 'query' => ['modified_after' => '{since}', 'dates_are_gmt' => 'true', 'orderby' => 'modified', 'order' => 'asc', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 50],
            'pages' => ['kind' => 'number', 'from' => 1, 'sorted_by' => 'date_modified_gmt'], 'rows' => '',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'Y-m-d\TH:i:s'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60], 'zone' => 'UTC',
            'shape' => 'woocommerce_order',
            'map' => [
                'key' => 'id', 'seen_at' => 'date_modified_gmt', 'number' => 'number', 'placed_at' => 'date_created_gmt',
                'state' => ['status', 'one_of' => ['pending' => 'placed', 'on-hold' => 'placed', 'processing' => 'processing', 'completed' => 'completed', 'cancelled' => 'cancelled', 'refunded' => 'returned', 'failed' => 'failed', 'trash' => 'cancelled']], 'said_state' => 'status',
                'payment_state' => ['@paid', 'one_of' => ['paid' => 'paid', 'unpaid' => 'unpaid', 'refunded' => 'refunded', 'partly_refunded' => 'partly_refunded', 'failed' => 'failed']],
                'pay_way' => ['payment_method', 'one_of' => ['cod' => 'cod', 'bacs' => 'bank', 'cheque' => 'other', 'stripe' => 'card', 'woocommerce_payments' => 'card', 'ppcp-gateway' => 'wallet', 'paypal' => 'wallet'], 'else' => 'unknown'],
                'currency' => 'currency', 'total' => ['total', 'money'], 'goods' => ['sum_of' => ['line_items[*].subtotal'], 'money'], 'reduction' => ['discount_total', 'money'], 'shipping' => ['shipping_total', 'money'], 'other_charges' => ['sum_of' => ['fee_lines[*].total'], 'money'],
                'tax' => ['total_tax', 'money'], 'is_tax_inside' => ['is' => false], 'coupon' => 'coupon_lines[0].code', 'channel' => 'created_via', 'country' => ['first_of' => ['shipping.country', 'billing.country']], 'city' => ['first_of' => ['shipping.city', 'billing.city']], 'customer' => ['billing.email', 'person:customer'],
                'came_source' => 'meta_data[key=_wc_order_attribution_utm_source].value', 'came_medium' => 'meta_data[key=_wc_order_attribution_utm_medium].value', 'came_campaign' => 'meta_data[key=_wc_order_attribution_utm_campaign].value',
            ],
            'with' => ['order_lines' => ['rows' => 'line_items', 'map' => [
                'key' => 'id', 'product_key' => 'product_id', 'variant_key' => 'variation_id', 'sku' => 'sku', 'name' => 'name', 'quantity' => 'quantity', 'unit_price' => ['@piece', 'money'],
                'reduction' => ['sum_of' => ['subtotal', '-total'], 'money'], 'tax' => ['total_tax', 'money'], 'total' => ['total', 'money'],
            ]]],
            'one' => ['path' => '/wp-json/wc/v3/orders/{key}', 'rows' => '', 'one_row' => true],
            'gaps' => ['is_tax_inside' => 'WooCommerce tells every amount but the total without tax, however the store enters its prices.', 'variant_key' => 'A nought where the product has no variants.', 'pay_way' => 'An extension names its way as it likes. A name nobody knows is unknown.', 'is_test' => 'An order made while a payment company is in its test mode looks like any other.', 'came_source' => 'Only where the store keeps where an order came from.'],
        ],
        'returns' => [
            'ask' => ['path' => '/wp-json/wc/v3/refunds', 'query' => ['after' => '{since}', 'order' => 'asc', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 50],
            // Here the store reads a moment by its own clock, which may be fourteen hours away, and sorts by it.
            'pages' => ['kind' => 'number', 'from' => 1, 'sorted_by' => 'date_created'], 'rows' => '',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 1440, 'as' => 'Y-m-d\TH:i:s'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 180], 'zone' => 'UTC',
            'map' => ['key' => 'id', 'order_key' => 'parent_id', 'kind' => ['is' => 'refund'], 'stage' => ['is' => 'refunded'], 'currency' => ['source'], 'amount' => ['amount', 'money'], 'made_at' => 'date_created_gmt'],
            'with' => ['return_lines' => ['rows' => 'line_items', 'map' => ['key' => 'id', 'sku' => 'sku', 'quantity' => ['quantity', 'minus'], 'amount' => ['total', 'money', 'minus']]]],
            'gaps' => ['reason' => 'A note in free words, which is not taken.', 'currency' => 'That of the store: a refund does not say its own.', 'stage' => 'Written down in the store. Whether the payment company paid it back is told by that company.'],
        ],
        'listings' => [
            'ask' => ['path' => '/wp-json/wc/v3/products', 'query' => ['status' => 'any', 'orderby' => 'id', 'order' => 'asc', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 100],
            'pages' => ['kind' => 'number', 'from' => 1], 'rows' => '',
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'seen_at' => 'date_modified_gmt', 'product_key' => 'id', 'sku' => 'sku', 'barcode' => 'global_unique_id', 'name' => 'name', 'brand' => 'brands[0].name', 'category' => 'categories[0].name',
                'state' => ['status', 'one_of' => ['publish' => 'live', 'draft' => 'draft', 'pending' => 'draft', 'private' => 'hidden', 'future' => 'draft', 'trash' => 'ended']], 'price' => ['price', 'money'], 'was_price' => ['regular_price', 'money'], 'currency' => ['source'], 'stock' => 'stock_quantity',
            ],
            'gaps' => ['variant_key' => 'A product with variants is one row, with the lowest price of them.', 'stock' => 'Empty where the store does not count it.', 'is_tax_inside' => 'A setting of the store that is not read.'],
        ],
        'promotions' => [
            'ask' => ['path' => '/wp-json/wc/v3/coupons', 'query' => ['orderby' => 'id', 'order' => 'asc', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 100],
            'pages' => ['kind' => 'number', 'from' => 1], 'rows' => '',
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 1440], 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'seen_at' => 'date_modified_gmt', 'code' => 'code', 'kind' => ['discount_type', 'one_of' => ['percent' => 'percent', 'fixed_cart' => 'amount', 'fixed_product' => 'amount'], 'else' => 'other'], 'value' => 'amount', 'currency' => ['source'],
                'starts_at' => 'date_created_gmt', 'ends_at' => 'date_expires_gmt', 'least_spend' => ['minimum_amount', 'money'], 'used' => 'usage_count', 'limit' => 'usage_limit',
            ],
            'gaps' => ['state' => 'A coupon has none; it holds until its end or its limit.', 'starts_at' => 'The moment it was made: WooCommerce knows no later beginning.', 'kind' => 'A coupon that also gives free shipping is told by its amount.'],
        ],
    ],
    'messages' => [
        'signed' => ['kind' => 'hmac_sha256', 'header' => 'X-WC-Webhook-Signature', 'over' => 'body', 'as' => 'base64', 'moment' => null, 'within_minutes' => 5],
        'once' => 'X-WC-Webhook-Delivery-ID', 'kind' => 'X-WC-Webhook-Topic', 'means' => ['order.created' => ['orders', 'id'], 'order.updated' => ['orders', 'id']], 'takes' => false,
        'how' => ['en' => 'In WooCommerce, Settings, Advanced, Webhooks add one for "Order created" and one for "Order updated", with the address and the secret shown here.', 'ar' => 'في WooCommerce ثم الإعدادات ثم متقدم ثم Webhooks أضف واحداً لحدث إنشاء الطلب وآخر لحدث تحديثه، بالعنوان والسر الظاهرين هنا.'],
    ],
    'gaps' => [
        'en' => ['What payment companies pay out: ask them', 'Variants of a product', 'What goods cost', 'Whether an order was a test'],
        'ar' => ['ما تحوّله شركات الدفع: يُعرف منها', 'خيارات المنتج الواحد', 'تكلفة البضاعة', 'هل كان الطلب تجريبياً'],
    ],
    'costs' => null,
];
