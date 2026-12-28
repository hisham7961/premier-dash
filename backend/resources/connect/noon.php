<?php

declare(strict_types=1);

/**
 * noon, as far as its public documentation goes: the orders a seller sends from his own store. What noon sends from its
 * stores, what comes back and what is paid out are exports without a description of their columns; they come by file.
 */
return [
    'key' => 'noon', 'version' => 1, 'names' => ['en' => 'noon', 'ar' => 'نون'], 'area' => 'commerce',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => [
        'signing_in' => 'https://noon-docs.noonpartners.dev/docs/authentication/authenticating-requests', 'orders' => 'https://noon-docs.noonpartners.dev/docs/api-reference/fbpi/fbpi-service-list-fbpi-orders', 'order' => 'https://noon-docs.noonpartners.dev/docs/api-reference/fbpi/fbpi-service-get-fbpi-order',
        'warehouses' => 'https://noon-docs.noonpartners.dev/docs/api-reference/warehouse_platform/warehouse-platform-service-list-warehouses', 'exports' => 'https://noon-docs.noonpartners.dev/docs/api-reference/impex/impex-service-create-export', 'limits' => 'https://noon-docs.noonpartners.dev/docs/overview/rate-limiting',
    ]],
    'settings' => [['key' => 'project', 'names' => ['en' => 'Project code', 'ar' => 'رمز المشروع (project_code)'], 'example' => 'PRJ12345', 'pattern' => '/^[A-Za-z0-9_-]{3,40}$/']],
    'hosts' => ['noon-api-gateway.noon.partners'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'key_id', 'names' => ['en' => 'key_id from the file', 'ar' => 'قيمة key_id من الملف']],
            ['key' => 'private_key', 'names' => ['en' => 'private_key from the file', 'ar' => 'قيمة private_key من الملف'], 'says' => ['en' => 'From BEGIN to END.', 'ar' => 'من BEGIN إلى END كاملة.']],
        ],
        'reads' => [],
        'wide' => ['en' => 'noon does not tell how far a role reaches. Give the service account the smallest one that lists orders. Nothing is written from here.', 'ar' => 'لا توضح نون حدود كل دور. امنح حساب الخدمة أصغر دور يعرض الطلبات. لا نكتب شيئاً من هنا.'],
        'assertion' => ['kind' => 'jwt_rs256', 'claims' => ['sub' => '{secret:key_id}', 'jti' => '{once}'], 'key' => 'private_key'],
        'ask' => ['host' => 'noon-api-gateway.noon.partners', 'path' => '/identity/public/v1/api/login', 'body_as' => 'json', 'body' => ['token' => '{assertion}', 'default_project_code' => '{project}']],
        'gives' => ['token' => 'cookies'],
        'as' => ['name' => 'Cookie', 'before' => ''],
        'ends' => null,
        'how' => [
            'en' => 'In noon\'s Access app choose Add Service Account, give it a name and the smallest role that may list orders, and add it to the project. A file with the ending .json is downloaded. Copy key_id, private_key and project_code from it into the fields, then keep the file in a safe place or delete it.',
            'ar' => 'في تطبيق Access لدى نون اختر Add Service Account، وأعطه اسماً وأصغر دور يعرض الطلبات، ثم أضفه إلى المشروع. سيُنزَّل ملف بامتداد ‎.json، فانسخ منه key_id وprivate_key وproject_code إلى الحقول، ثم احفظ الملف في مكان آمن أو احذفه.',
        ],
    ],
    'probe' => ['path' => '/identity/v1/whoami', 'must' => ['user_code'], 'name' => 'username'],
    'sources' => ['kind' => 'warehouse', 'is_one_everywhere' => false, 'list' => [
        'ask' => ['method' => 'POST', 'path' => '/warehouse-platform/v1/warehouses/list', 'reading' => 'It lists the stores of the seller and changes nothing: https://noon-docs.noonpartners.dev/docs/api-reference/warehouse_platform/warehouse-platform-service-list-warehouses', 'body' => ['next_token' => '{cursor}']],
        'pages' => ['kind' => 'cursor', 'next' => 'next_token'], 'rows' => 'warehouses', 'key' => 'warehouse_code', 'name' => 'display_name',
    ]],
    // 1,500 a minute for each question.
    'limits' => ['every_ms' => 100, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'status_code', 'is' => 'error_inside', 'says' => 'status_code', 'words' => ['unauthenticated' => 'authority_ended', 'permission_denied' => 'not_allowed', 'resource_exhausted' => 'too_fast', 'invalid_argument' => 'bad_question', 'not_found' => 'gone', 'internal' => 'their_fault', 'unavailable' => 'their_fault']]]],
    'datasets' => [
        'orders' => [
            'ask' => ['method' => 'POST', 'path' => '/fbpi/v1/fbpi-orders/list', 'reading' => 'It lists orders and changes nothing: https://noon-docs.noonpartners.dev/docs/api-reference/fbpi/fbpi-service-list-fbpi-orders', 'query' => ['next_token' => ''], 'body' => ['warehouse_code' => '{source}', 'created_after' => '{since}']],
            'pages' => ['kind' => 'cursor', 'next' => 'next_token', 'param' => 'next_token'], 'rows' => 'orders',
            // It can only be asked by the moment of the order, and a parcel may take weeks.
            'by' => ['kind' => 'changed', 'overlap_minutes' => 43_200, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC',
            'shape' => 'noon_order',
            'map' => [
                'key' => 'fbpi_order_nr', 'number' => 'mp_order_nr', 'placed_at' => 'order_created_at', 'state' => ['@state', 'one_of' => ['confirmed' => 'confirmed', 'processing' => 'processing', 'shipped' => 'shipped', 'delivered' => 'delivered', 'failed' => 'failed', 'cancelled' => 'cancelled']],
                'currency' => 'currency_code', 'total' => ['@total', 'money'], 'channel' => 'mp_code', 'country' => 'customer_country_code', 'delivered_at' => '@delivered_at', 'cancel_reason' => 'items[0].cancellation_reason_code',
            ],
            'with' => ['order_lines' => ['rows' => 'items', 'map' => ['key' => 'mp_item_nr', 'sku' => 'partner_sku', 'quantity' => ['is' => 1], 'total' => ['delivered_invoice_price', 'money']]]],
            'one' => ['path' => '/fbpi/v1/fbpi-order/{key}/get', 'rows' => '', 'one_row' => true],
            'gaps' => ['total' => 'What stands on the invoice for the pieces that were not taken out.', 'payment_state' => 'The customer pays noon.', 'pay_way' => 'Not told.', 'tax' => 'Not told.', 'shipping' => 'Not told.', 'customer' => 'A question of its own at noon, which is not asked.'],
        ],
    ],
    'gaps' => [
        'en' => ['Orders that noon sends from its own stores', 'Returns', 'What noon keeps and pays out: take the file from noon and give it here', 'Products, their prices and their stock: noon tells them only for a number that is already known'],
        'ar' => ['الطلبات التي تشحنها نون من مستودعاتها', 'المرتجعات', 'ما تقتطعه نون وما تحوّله: نزّل الملف من نون وأضفه هنا', 'المنتجات وأسعارها ومخزونها: لا تعطيها نون إلا لرقم معروف مسبقاً'],
    ],
    'costs' => null,
];
