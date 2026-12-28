<?php

declare(strict_types=1);

/** An invented system of one's own: a price list by address, a table with a semicolon and a comma before the fraction, at a host the owner names and somebody approves. */
return [
    'key' => 'shape_prices', 'version' => 1, 'names' => ['en' => 'Invented price list', 'ar' => 'قائمة أسعار مُختلقة'],
    'area' => 'own',
    'api' => ['read_on' => '2026-12-26', 'documents' => ['list' => 'https://docs.shape-prices.example/']],
    'settings' => [['key' => 'address', 'is' => 'host', 'names' => ['en' => 'Name of the server', 'ar' => 'اسم الخادم'], 'example' => 'prices.my-company.example']],
    'hosts' => ['{own:address}'],
    'auth' => [
        'kind' => 'basic',
        'secrets' => [['key' => 'user', 'names' => ['en' => 'User', 'ar' => 'المستخدم']], ['key' => 'password', 'names' => ['en' => 'Password', 'ar' => 'كلمة المرور']]],
        'reads' => [], 'how' => ['en' => 'Whoever runs the server gives a user that only reads.', 'ar' => 'يعطيك من يدير الخادم مستخدماً للقراءة فقط.'],
    ],
    'probe' => ['path' => '/state.json', 'must' => ['list'], 'name' => 'list'],
    'sources' => ['kind' => 'system', 'one' => ['key' => 'list', 'name' => 'list', 'currency' => 'currency']],
    'limits' => ['every_ms' => 0],
    'datasets' => [
        'listings' => [
            'ask' => ['path' => '/prices.csv', 'answer' => 'csv', 'table' => ['separator' => ';', 'decimal' => ',', 'thousands' => '.']],
            'pages' => ['kind' => 'none'], 'rows' => '', 'must' => ['Item', 'Price'], 'by' => ['kind' => 'none'], 'whole' => true,
            'map' => ['key' => 'Item', 'product_key' => 'Item', 'sku' => 'Item', 'name' => 'Name', 'state' => ['On sale', 'one_of' => ['yes' => 'live', 'no' => 'hidden']], 'price' => ['Price', 'money'], 'currency' => ['source'], 'stock' => 'In stock'],
        ],
    ],
    'costs' => null,
];
