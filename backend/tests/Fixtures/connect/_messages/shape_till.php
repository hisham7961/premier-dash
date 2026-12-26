<?php

declare(strict_types=1);

/** The invented shop again, whose messages carry the whole order: signed together with their moment, several signatures in one header, a secret the provider makes. */
$shop = require dirname(__DIR__).'/_shape/shape_shop.php';

return [
    ...$shop,
    'key' => 'shape_till', 'names' => ['en' => 'Invented till', 'ar' => 'نقطة بيع مُختلقة'],
    'messages' => [
        'signed' => ['kind' => 'hmac_sha256', 'header' => 'Till-Signature', 'parts' => ['moment' => 't', 'mark' => 'v1'], 'over' => 't.body', 'as' => 'hex', 'within_minutes' => 5],
        'once' => 'id', 'kind' => 'type', 'means' => ['order.changed' => ['orders', 'data.order.id', 'data.order']], 'source' => 'store', 'takes' => true, 'secrets' => 'theirs',
        'how' => ['en' => 'Settings, Messages: enter the address and bring the secret back here.', 'ar' => 'الإعدادات، الرسائل: أدخل العنوان وأحضر السر إلى هنا.'],
    ],
];
