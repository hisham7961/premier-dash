<?php

declare(strict_types=1);

/**
 * A company's own drivers, or a delivery company without a connector: its system answers in the shape of docs/v7/data/OWN_SUPPLY.md. When cash was
 * collected, when it was handed over and how much of it are three things, and each has its place.
 */
$same = static fn (string ...$words): array => array_combine($words, $words);
$pages = ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next', 'more' => 'more'];
$ask = static fn (string $what): array => ['ask' => ['path' => "/premier/v1/{$what}", 'query' => ['since' => '{since}', 'cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 100], 'pages' => $pages, 'rows' => $what];
$changed = ['by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60]];

return [
    'key' => 'own_logistics', 'version' => 1, 'names' => ['en' => "Parcels of one's own or of another delivery company", 'ar' => 'توصيل خاص بك أو شركة توصيل أخرى'], 'area' => 'own',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['contract' => 'https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_SUPPLY.md']],
    'settings' => [['key' => 'server', 'is' => 'host', 'names' => ['en' => 'Name of the server', 'ar' => 'اسم الخادم'], 'says' => ['en' => 'Without https:// and without what follows the name.', 'ar' => 'من دون https:// ومن دون ما يلي الاسم.'], 'example' => 'delivery.my-company.example']],
    'hosts' => ['{own:server}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة'], 'says' => ['en' => 'Made by whoever looks after the system, long and random, and good for these questions only.', 'ar' => 'ينشئه المسؤول عن النظام، طويلًا وعشوائيًا، ولا يصلح إلا لهذه الأسئلة.']]],
        'reads' => ['premier.read'], 'ends' => null,
        'how' => [
            'en' => 'Give whoever looks after the delivery system the page "Parcels, stock and supplies of one\'s own" (docs/v7/data/OWN_SUPPLY.md). It says which questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.',
            'ar' => 'سلّم المسؤول عن نظام التوصيل صفحة «Parcels, stock and supplies of one\'s own» (docs/v7/data/OWN_SUPPLY.md)، ففيها الأسئلة التي يجب الإجابة عنها مع مثال لكل إجابة. بعدها أدخل هنا اسم الخادم والمفتاح الذي أنشأه.',
        ],
    ],
    'probe' => ['path' => '/premier/v1/carrier', 'must' => ['carrier.id', 'carrier.currency', 'carrier.zone'], 'name' => 'carrier.name'],
    'sources' => ['kind' => 'carrier', 'is_one_everywhere' => false, 'one' => ['key' => 'carrier.id', 'name' => 'carrier.name', 'currency' => 'carrier.currency', 'zone' => 'carrier.zone']],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['key' => 'authority_ended', 'not_allowed' => 'not_allowed', 'slower' => 'too_fast', 'question' => 'bad_question', 'later' => 'their_fault']]]],
    'datasets' => [
        'parcels' => [
            ...$ask('parcels'), ...$changed,
            'map' => [
                'key' => 'number', 'seen_at' => 'changed_at', 'order_key' => 'order', 'order_number' => 'order_number', 'carrier' => 'carrier', 'service' => 'service', 'direction' => ['direction', 'one_of' => $same('out', 'back')], 'state' => ['state', 'one_of' => $same('made', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'failed', 'returning', 'returned', 'lost', 'cancelled')], 'said_state' => 'state',
                'made_at' => 'made_at', 'picked_at' => 'picked_at', 'promised_on' => 'promised_on', 'first_try_at' => 'first_try_at', 'delivered_at' => 'delivered_at', 'closed_at' => 'closed_at', 'tries' => 'tries', 'failure' => 'failure', 'from_country' => 'from_country', 'from_city' => 'from_city', 'country' => 'country', 'city' => 'city', 'zone' => 'zone', 'weight_grams' => 'weight_grams', 'charged_grams' => 'charged_grams', 'pieces' => 'pieces',
                'price' => ['price', 'money'], 'currency' => 'currency', 'price_parts' => ['map_of' => 'price_parts'], 'cod_amount' => ['cod_amount', 'money', 'of' => 'cod_currency'], 'cod_currency' => 'cod_currency', 'cod_collected_at' => 'cod_collected_at', 'cod_payout_key' => 'cod_payout', 'return_of' => 'return_of',
            ],
            'with' => ['parcel_events' => ['rows' => 'events', 'map' => ['key' => ['nth'], 'at' => 'at', 'state' => ['state', 'one_of' => $same('made', 'picked_up', 'in_transit', 'out_for_delivery', 'delivered', 'failed', 'returning', 'returned', 'lost', 'cancelled')], 'code' => 'code', 'country' => 'country', 'city' => 'city']]],
            'one' => ['path' => '/premier/v1/parcels/{key}', 'rows' => 'parcel', 'one_row' => true],
            'gaps' => [],
        ],
        'payouts' => [
            ...$ask('payouts'), ...$changed,
            'map' => ['key' => 'id', 'seen_at' => 'changed_at', 'state' => ['state', 'one_of' => $same('planned', 'on_the_way', 'paid', 'failed', 'held', 'cancelled')], 'made_on' => 'made_on', 'expected_on' => 'expected_on', 'arrived_on' => 'arrived_on', 'amount' => ['amount', 'money'], 'currency' => 'currency', 'covers_from' => 'covers_from', 'covers_to' => 'covers_to', 'reference' => 'reference'],
            'with' => ['payout_items' => ['rows' => 'items', 'map' => ['key' => ['nth'], 'kind' => ['kind', 'one_of' => $same('cod', 'fee', 'shipping', 'adjustment', 'tax', 'other')], 'for_kind' => ['is' => 'parcel', 'says' => 'Every line names the parcel it is about.'], 'for_key' => 'parcel', 'amount' => ['amount', 'money'], 'fee' => ['fee', 'money'], 'net' => ['net', 'money'], 'currency' => 'currency', 'on_day' => 'on_day']]],
            'gaps' => [],
        ],
    ],
    'gaps' => ['en' => ['Whatever the system does not answer: a place left out is shown as not told'], 'ar' => ['ما لا يجيب عنه النظام: يظهر الحقل المتروك على أنه غير مذكور']],
    'costs' => null,
];
