<?php

declare(strict_types=1);

/**
 * A shop or a system of one's own that has no connector: whoever looks after it answers four questions in the shape of
 * docs/v7/data/OWN_SHOP.md, and nothing here has to be written. It is also the worked example for the builder: everything
 * in it is data that the builder could have written.
 */
$same = static fn (string ...$words): array => array_combine($words, $words);
$ask = static fn (string $what): array => [
    'ask' => ['path' => "/premier/v1/{$what}", 'query' => ['since' => '{since}', 'cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 100],
    'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next', 'more' => 'more'], 'rows' => $what,
];
$changed = ['by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60]];

return [
    'key' => 'own_shop', 'version' => 1, 'names' => ['en' => "A shop or interface of one's own", 'ar' => 'متجر أو واجهة خاصة بك'], 'area' => 'own',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['contract' => 'https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_SHOP.md']],
    'settings' => [['key' => 'shop', 'is' => 'host', 'names' => ['en' => "Name of the shop's server", 'ar' => 'اسم خادم المتجر'], 'says' => ['en' => 'Without https:// and without what follows the name.', 'ar' => 'من دون https:// ومن دون ما يلي الاسم.'], 'example' => 'shop.my-company.example']],
    'hosts' => ['{own:shop}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة'], 'says' => ['en' => 'Made by whoever looks after the shop, long and random, and good for these questions only.', 'ar' => 'ينشئه المسؤول عن المتجر، طويلاً وعشوائياً، ولا يصلح إلا لهذه الأسئلة.']]],
        'reads' => ['premier.read'],
        'ends' => null,
        'how' => [
            'en' => 'Give whoever looks after the shop the page "A shop of one\'s own"; it comes with the platform. It says which four questions the shop has to answer and shows an answer to each. Then enter the name of the server and the key made for it here.',
            'ar' => 'سلّم المسؤول عن المتجر صفحة «A shop of one\'s own» المرفقة مع المنصة، ففيها الأسئلة الأربعة التي يجب أن يجيب عنها المتجر مع مثال لكل إجابة. بعدها أدخل هنا اسم الخادم والمفتاح الذي أنشأه.',
        ],
    ],
    'probe' => ['path' => '/premier/v1/shop', 'must' => ['shop.id', 'shop.currency', 'shop.zone'], 'name' => 'shop.name'],
    'sources' => ['kind' => 'store', 'is_one_everywhere' => false, 'one' => ['key' => 'shop.id', 'name' => 'shop.name', 'currency' => 'shop.currency', 'zone' => 'shop.zone', 'is_tax_inside' => 'shop.is_tax_inside']],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['key' => 'authority_ended', 'not_allowed' => 'not_allowed', 'slower' => 'too_fast', 'question' => 'bad_question', 'later' => 'their_fault']]]],
    'datasets' => [
        'orders' => [
            ...$ask('orders'), ...$changed,
            'map' => [
                'key' => 'id', 'seen_at' => 'changed_at', 'number' => 'number', 'placed_at' => 'placed_at', 'state' => ['state', 'one_of' => $same('placed', 'confirmed', 'processing', 'shipped', 'delivered', 'completed', 'cancelled', 'returned', 'failed')],
                'payment_state' => ['payment_state', 'one_of' => $same('unpaid', 'authorised', 'paid', 'partly_paid', 'refunded', 'partly_refunded', 'failed')], 'pay_way' => ['pay_way', 'one_of' => $same('card', 'cod', 'bank', 'wallet', 'later', 'other')],
                'currency' => 'currency', 'goods' => ['goods', 'money'], 'reduction' => ['reduction', 'money'], 'shipping' => ['shipping', 'money'], 'other_charges' => ['other_charges', 'money'], 'tax' => ['tax', 'money'], 'total' => ['total', 'money'], 'is_tax_inside' => 'is_tax_inside',
                'coupon' => 'coupon', 'channel' => 'channel', 'country' => 'country', 'city' => 'city', 'customer' => ['customer', 'person:customer'], 'is_test' => 'is_test', 'shipped_at' => 'shipped_at', 'delivered_at' => 'delivered_at', 'cancel_reason' => ['cancel_reason', 'one_of' => $same('customer', 'no_stock', 'no_payment', 'address', 'other'), 'else' => 'other'],
            ],
            'with' => ['order_lines' => ['rows' => 'lines', 'map' => [
                'key' => 'id', 'product_key' => 'product', 'variant_key' => 'variant', 'sku' => 'sku', 'barcode' => 'barcode', 'name' => 'name', 'quantity' => 'quantity', 'returned_quantity' => 'returned', 'unit_price' => ['price', 'money'], 'reduction' => ['reduction', 'money'], 'tax' => ['tax', 'money'], 'total' => ['total', 'money'], 'is_gift' => 'is_gift',
            ]]],
            'one' => ['path' => '/premier/v1/orders/{key}', 'rows' => 'order', 'one_row' => true],
            'gaps' => [],
        ],
        'returns' => [
            ...$ask('returns'), ...$changed,
            'map' => [
                'key' => 'id', 'seen_at' => 'changed_at', 'order_key' => 'order', 'kind' => ['kind', 'one_of' => $same('return', 'refund', 'cancellation', 'exchange')], 'stage' => ['stage', 'one_of' => $same('asked', 'approved', 'received', 'refunded', 'refused')], 'reason' => ['reason', 'one_of' => $same('size', 'damaged', 'wrong', 'not_as_described', 'late', 'changed_mind', 'other'), 'else' => 'other'],
                'currency' => 'currency', 'amount' => ['amount', 'money'], 'shipping_back' => ['shipping_back', 'money'], 'fee' => ['fee', 'money'], 'made_at' => 'made_at', 'closed_at' => 'closed_at',
            ],
            'with' => ['return_lines' => ['rows' => 'lines', 'map' => ['key' => 'id', 'line_key' => 'line', 'sku' => 'sku', 'quantity' => 'quantity', 'amount' => ['amount', 'money']]]],
            'gaps' => [],
        ],
        'listings' => [
            'ask' => ['path' => '/premier/v1/listings', 'query' => ['cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 100], 'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next', 'more' => 'more'], 'rows' => 'listings',
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720],
            'map' => [
                'key' => 'id', 'product_key' => 'product', 'variant_key' => 'variant', 'sku' => 'sku', 'barcode' => 'barcode', 'name' => 'name', 'brand' => 'brand', 'category' => 'category', 'state' => ['state', 'one_of' => $same('live', 'draft', 'hidden', 'ended')],
                'price' => ['price', 'money'], 'was_price' => ['was_price', 'money'], 'currency' => 'currency', 'stock' => 'stock',
            ],
            'gaps' => [],
        ],
    ],
    'messages' => [
        'signed' => ['kind' => 'hmac_sha256', 'header' => 'X-Shop-Signature', 'over' => 't.body', 'as' => 'hex', 'moment' => 'X-Shop-Moment', 'within_minutes' => 5], 'once' => 'X-Shop-Message', 'kind' => 'X-Shop-Topic', 'means' => ['order.changed' => ['orders', 'id']], 'takes' => false,
        'how' => ['en' => 'Where the shop can send one, it posts a short message to the address shown here when an order changes, signed with the secret shown here.', 'ar' => 'إن كان المتجر قادراً على ذلك، يرسل رسالة قصيرة إلى العنوان الظاهر هنا عند تغيّر أي طلب، موقّعة بالسر الظاهر هنا.'],
    ],
    'gaps' => ['en' => ['What the shop does not answer: a place left out is shown as not told'], 'ar' => ['ما لا يجيب عنه المتجر: يظهر الحقل المتروك على أنه غير مذكور']],
    'costs' => null,
];
