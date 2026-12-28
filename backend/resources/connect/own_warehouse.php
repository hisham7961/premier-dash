<?php

declare(strict_types=1);

/**
 * A warehouse system without a connector: whoever looks after it answers in the shape of docs/v7/data/OWN_SUPPLY.md what lies where, and what is
 * on its way.
 */
$same = static fn (string ...$words): array => array_combine($words, $words);
$pages = ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next', 'more' => 'more'];
$ask = static fn (string $what): array => ['ask' => ['path' => "/premier/v1/{$what}", 'query' => ['since' => '{since}', 'cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 100], 'pages' => $pages, 'rows' => $what];
$changed = ['by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60]];

return [
    'key' => 'own_warehouse', 'version' => 1, 'names' => ['en' => 'A warehouse system', 'ar' => 'نظام مستودع'], 'area' => 'own',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['contract' => 'https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_SUPPLY.md']],
    'settings' => [['key' => 'server', 'is' => 'host', 'names' => ['en' => 'Name of the server', 'ar' => 'اسم الخادم'], 'says' => ['en' => 'Without https:// and without what follows the name.', 'ar' => 'من دون https:// ومن دون ما يلي الاسم.'], 'example' => 'warehouse.my-company.example']],
    'hosts' => ['{own:server}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة'], 'says' => ['en' => 'Made by whoever looks after the system, long and random, and good for these questions only.', 'ar' => 'ينشئه المسؤول عن النظام، طويلاً وعشوائياً، ولا يصلح إلا لهذه الأسئلة.']]],
        'reads' => ['premier.read'], 'ends' => null,
        'how' => [
            'en' => 'Give whoever looks after the warehouse system the page "Parcels, stock and supplies of one\'s own" (docs/v7/data/OWN_SUPPLY.md). It says which questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.',
            'ar' => 'سلّم المسؤول عن نظام المستودع صفحة «Parcels, stock and supplies of one\'s own» (docs/v7/data/OWN_SUPPLY.md)، ففيها الأسئلة التي يجب الإجابة عنها مع مثال لكل إجابة. بعدها أدخل هنا اسم الخادم والمفتاح الذي أنشأه.',
        ],
    ],
    'probe' => ['path' => '/premier/v1/warehouse', 'must' => ['warehouse.id', 'warehouse.currency', 'warehouse.zone'], 'name' => 'warehouse.name'],
    'sources' => ['kind' => 'warehouse', 'is_one_everywhere' => false, 'one' => ['key' => 'warehouse.id', 'name' => 'warehouse.name', 'currency' => 'warehouse.currency', 'zone' => 'warehouse.zone']],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['key' => 'authority_ended', 'not_allowed' => 'not_allowed', 'slower' => 'too_fast', 'question' => 'bad_question', 'later' => 'their_fault']]]],
    'datasets' => [
        'stock' => [
            'ask' => ['path' => '/premier/v1/stock', 'query' => ['cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 100], 'pages' => $pages, 'rows' => 'stock', 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 1440],
            // One row for each day, so that what lay there yesterday stays.
            'map' => [
                'key' => ['join' => ['@read_on', 'id']], 'on_day' => '@read_on', 'place_key' => 'place', 'place_name' => 'place_name', 'place_kind' => ['place_kind', 'one_of' => $same('own', 'carrier', 'marketplace', 'shop', 'on_the_way')], 'product_key' => 'product',
                'sku' => 'sku', 'barcode' => 'barcode', 'lot' => 'lot', 'expires_on' => 'expires_on', 'unit' => 'unit', 'on_hand' => 'on_hand', 'free' => 'free', 'reserved' => 'reserved', 'damaged' => 'damaged', 'coming' => 'coming', 'unit_value' => ['unit_value', 'money'], 'currency' => 'currency',
            ],
            'gaps' => [],
        ],
        'freights' => [
            ...$ask('freights'), ...$changed,
            'map' => [
                'key' => 'id', 'seen_at' => 'changed_at', 'mode' => ['mode', 'one_of' => $same('air', 'sea', 'road', 'courier')], 'carrier' => 'carrier', 'origin' => 'origin', 'destination' => 'destination', 'incoterm' => 'incoterm', 'state' => ['state', 'one_of' => $same('planned', 'on_the_way', 'arrived', 'cleared', 'received', 'cancelled')],
                'booked_on' => 'booked_on', 'expected_out' => 'expected_out', 'left_on' => 'left_on', 'expected_in' => 'expected_in', 'arrived_on' => 'arrived_on', 'cleared_on' => 'cleared_on', 'received_on' => 'received_on', 'weight_kg' => 'weight_kg', 'volume_m3' => 'volume_m3', 'declaration' => ['declaration', 'last:4'],
            ],
            'with' => [
                'freight_lines' => ['rows' => 'lines', 'map' => ['key' => 'id', 'supply_key' => 'supply', 'purchase_number' => 'purchase_number', 'sku' => 'sku', 'quantity' => 'quantity', 'received' => 'received', 'unit_price' => ['unit_price', 'money'], 'currency' => 'currency', 'weight_kg' => 'weight_kg', 'volume_m3' => 'volume_m3']],
                'freight_costs' => ['rows' => 'costs', 'map' => ['key' => 'id', 'kind' => ['kind', 'one_of' => $same('freight', 'insurance', 'duty', 'clearance', 'handling', 'inland', 'storage', 'inspection', 'tax', 'other')], 'amount' => ['amount', 'money'], 'currency' => 'currency', 'is_recoverable' => 'is_recoverable', 'is_in_stock_value' => 'is_in_stock_value', 'by' => ['by', 'one_of' => $same('quantity', 'value', 'weight', 'volume', 'named')]]],
            ],
            'gaps' => ['declaration' => 'Only its last four signs are kept.'],
        ],
    ],
    'gaps' => ['en' => ['Whatever the system does not answer: a place left out is shown as not told'], 'ar' => ['ما لا يجيب عنه النظام: يظهر الحقل المتروك على أنه غير مذكور']],
    'costs' => null,
];
