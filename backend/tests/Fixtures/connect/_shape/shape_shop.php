<?php

declare(strict_types=1);

/** An invented shop: a word in a header, pages by a link, amounts as text and in a currency with three places. */
return [
    'key' => 'shape_shop', 'version' => 1, 'names' => ['en' => 'Invented shop', 'ar' => 'متجر مُختلق'],
    'area' => 'commerce',
    'api' => ['version' => '2', 'read_on' => '2026-12-26', 'documents' => ['orders' => 'https://docs.shape-shop.example/orders']],
    'settings' => [['key' => 'shop', 'names' => ['en' => 'Name of the shop', 'ar' => 'اسم المتجر'], 'example' => 'my-shop', 'pattern' => '/^[a-z0-9][a-z0-9-]{1,40}$/']],
    'hosts' => ['{shop}.shape-shop.example', 'files.shape-shop.example'],
    'auth' => [
        'kind' => 'header', 'name' => 'X-Shop-Token',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Access token', 'ar' => 'رمز الوصول'], 'says' => ['en' => 'Begins with shp_.', 'ar' => 'يبدأ بـ shp_.']]],
        'reads' => ['read_orders', 'read_products'], 'refuses' => ['write_*'],
        'granted' => ['path' => '/api/v2/rights.json', 'rows' => 'rights', 'field' => 'name'],
        'how' => ['en' => 'Settings, Apps, a private app with the two rights that read.', 'ar' => 'الإعدادات، التطبيقات، تطبيق خاص بصلاحيتي القراءة فقط.'],
    ],
    'probe' => ['path' => '/api/v2/shop.json', 'must' => ['shop.id'], 'name' => 'shop.name'],
    'sources' => ['kind' => 'store', 'one' => ['key' => 'shop.id', 'name' => 'shop.name', 'currency' => 'shop.currency', 'zone' => 'shop.zone', 'is_tax_inside' => 'shop.tax_inside']],
    'limits' => ['every_ms' => 0, 'left' => ['header' => 'X-Shop-Calls', 'as' => 'used/of'], 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'errors', 'is' => 'error_inside', 'says' => 'errors.code', 'words' => ['token_revoked' => 'authority_ended']]], 'status' => [402 => 'not_allowed']],
    'datasets' => [
        'orders' => [
            'ask' => ['path' => '/api/v2/orders.json', 'query' => ['status' => 'any', 'limit' => '{size}', 'updated_at_min' => '{since}'], 'size' => 2],
            'pages' => ['kind' => 'link', 'words' => ['page_info']],
            'rows' => 'orders',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'],
            'days' => ['back' => 60],
            'every_minutes' => ['least' => 10, 'usual' => 60],
            'map' => [
                'key' => 'id', 'seen_at' => 'updated_at', 'number' => 'name', 'placed_at' => 'created_at',
                'state' => ['state', 'one_of' => ['open' => 'placed', 'packed' => 'processing', 'sent' => 'shipped', 'done' => 'completed', 'cancelled' => 'cancelled']],
                'said_state' => 'state',
                'payment_state' => ['paid', 'one_of' => ['paid' => 'paid', 'pending' => 'unpaid', 'refunded' => 'refunded'], 'else' => 'unknown'],
                'currency' => 'currency', 'total' => ['total', 'money'], 'tax' => ['tax', 'money'], 'goods' => ['sum_of' => ['goods.food', 'goods.other'], 'money'], 'reduction' => ['reduction', 'money', 'minus'],
                'customer' => ['customer.email', 'person:customer'], 'country' => 'ship_to.country', 'city' => 'ship_to.city', 'is_test' => 'test', 'refs' => ['map_of' => 'refs'],
            ],
            'keep_if' => ['test' => [false]],
            'with' => ['order_lines' => ['rows' => 'lines', 'map' => ['key' => 'id', 'sku' => 'sku', 'name' => 'title', 'quantity' => 'quantity', 'unit_price' => ['price_minor', 'money:minor'], 'total' => ['total', 'money']]]],
            'one' => ['path' => '/api/v2/orders/{key}.json', 'rows' => 'order'],
            'gaps' => ['coupon' => 'The shop gives no code of a coupon with an order.'],
        ],
        'returns' => [
            'ask' => ['path' => '/api/v2/returns.json', 'query' => ['page' => '{page}', 'limit' => '{size}'], 'size' => 2],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'meta.total'],
            'rows' => 'orders[*].returns', 'must' => ['meta'],
            'by' => ['kind' => 'none'],
            'whole' => true,
            'map' => ['key' => 'id', 'order_key' => '^.id', 'kind' => ['is' => 'refund'], 'stage' => ['stage', 'one_of' => ['open' => 'asked', 'paid' => 'refunded']], 'made_at' => ['at', 'moment:unix'], 'currency' => '$.meta.currency', 'amount' => ['amount', 'money:minor']],
        ],
    ],
    'messages' => [
        'signed' => ['kind' => 'hmac_sha256', 'header' => 'X-Shop-Signature', 'over' => 'body', 'as' => 'base64', 'moment' => null, 'within_minutes' => 5],
        'once' => 'X-Shop-Message', 'kind' => 'X-Shop-Topic', 'means' => ['orders/updated' => ['orders', 'id']], 'takes' => false,
        'how' => ['en' => 'Settings, Messages: enter the address shown here.', 'ar' => 'الإعدادات، الرسائل: أدخل العنوان الظاهر هنا.'],
    ],
    'gaps' => ['en' => ['Cost of goods'], 'ar' => ['تكلفة البضاعة']],
    'costs' => null,
];
