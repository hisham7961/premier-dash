<?php

declare(strict_types=1);

/**
 * UPS, Track. A number of UPS has a form nobody else uses, so one an order names is known to be its own. What its codes
 * mean stands behind a sign-in, all but two of them, and is not guessed.
 */
$at = 'https://github.com/UPS-API/api-documentation/blob/main';
$ask = static fn (string $number): array => ['path' => "/api/track/v1/details/{$number}", 'query' => ['locale' => 'en_US'], 'headers' => ['transId' => '{once}', 'transactionSrc' => 'reading'], 'nothing' => 404];
$states = ['OT' => 'out_for_delivery', 'FS' => 'delivered', 'FS:where-it-came-from' => 'unknown'];

return [
    'key' => 'ups', 'version' => 1, 'names' => ['en' => 'UPS', 'ar' => 'يو بي إس'], 'area' => 'logistics',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['parcels' => "{$at}/Tracking.yaml", 'signing_in' => "{$at}/OAuthClientCredentials.yaml"]],
    'settings' => [
        ['key' => 'name', 'names' => ['en' => 'Name of the account', 'ar' => 'اسم الحساب'], 'example' => 'invented-company', 'pattern' => '/^[A-Za-z0-9_-]{1,60}$/', 'says' => ['en' => 'A short name of your own: UPS tells none.', 'ar' => 'اسم قصير تختاره أنت، لأن UPS لا تذكر اسماً.']],
        ['key' => 'parcel', 'names' => ['en' => 'Number of one of your parcels', 'ar' => 'رقم إحدى شحناتك'], 'example' => '1Z0000000000000101', 'pattern' => '/^1Z[0-9A-Z]{16}$/', 'says' => ['en' => 'The connection is tried with a question about it.', 'ar' => 'يُجرَّب الاتصال بالسؤال عنها.']],
    ],
    'hosts' => ['onlinetools.ups.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [['key' => 'client_id', 'names' => ['en' => 'Client ID', 'ar' => 'معرّف التطبيق']], ['key' => 'client_secret', 'names' => ['en' => 'Client secret', 'ar' => 'سر التطبيق']]],
        'ask' => ['path' => '/security/v1/oauth/token', 'basic' => ['client_id', 'client_secret'], 'body' => ['grant_type' => 'client_credentials']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'reads' => ['track'],
        'how' => [
            'en' => 'On developer.ups.com, signed in with the profile that holds the shipper number, open Apps and add an app only for this platform. Choose the product "Tracking" and nothing else: not Shipping, not Pickup, not Rating. Then enter its client ID and client secret here.',
            'ar' => 'في developer.ups.com، بالملف الذي يحمل رقم الشاحن، افتح Apps وأضف تطبيقاً لهذه المنصة وحدها. اختر المنتج «Tracking» فقط، لا Shipping ولا Pickup ولا Rating. ثم أدخل هنا Client ID وClient secret.',
        ],
    ],
    'probe' => $ask('{parcel}') + ['must' => ['trackResponse.shipment']],
    'sources' => ['kind' => 'carrier', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'name'], 'name' => ['setting' => 'name']]],
    'limits' => ['every_ms' => 1_000, 'again_after' => 'Retry-After'],
    'errors' => ['status' => []],
    'datasets' => ['parcels' => [
        'ask' => $ask('{key}'), 'pages' => ['kind' => 'none'], 'rows' => 'trackResponse.shipment[*].package', 'rows_may_miss' => true, 'must' => ['trackResponse.shipment'], 'shape' => 'ups',
        'by' => ['kind' => 'numbers', 'carriers' => ['ups', 'united parcel service'], 'like' => '/^1Z[0-9A-Z]{16}$/', 'proves' => true],
        'days' => ['back' => 120], 'every_minutes' => ['least' => 120, 'usual' => 360],
        'map' => [
            'key' => 'trackingNumber', 'carrier' => ['is' => 'ups', 'says' => 'Everything UPS answers about is its own.'], 'service' => 'service.code', 'direction' => ['is' => 'out', 'says' => 'UPS does not say whether the customer sends it.'],
            'state' => ['@now', 'one_of' => $states], 'said_state' => '@now', 'made_at' => '@made', 'promised_on' => '@promised', 'delivered_at' => '@delivered', 'closed_at' => '@closed',
            'from_country' => '@from.countryCode', 'from_city' => '@from.city', 'country' => '@to.countryCode', 'city' => '@to.city', 'weight_grams' => '@grams', 'cod_amount' => ['@cash.amount', 'money', 'of' => 'cod_currency'], 'cod_currency' => '@cash.currency',
        ],
        'with' => ['parcel_events' => ['rows' => '@events', 'map' => ['key' => ['nth'], 'at' => 'at', 'state' => ['word', 'one_of' => $states], 'code' => 'word', 'country' => 'country', 'city' => 'city']]],
        'one' => [...$ask('{key}'), 'rows' => 'trackResponse.shipment[*].package'],
        'gaps' => [
            'state' => 'UPS shows its list of codes only to whoever has signed in. "Out for delivery" and "delivered" stand in the open and are read, everything else is unknown. What was handed over in the country it came from, and was to go to another, is unknown too.',
            'made_at' => 'The first thing that happened to it. UPS keeps it for 120 days.', 'picked_at' => 'The code for it does not stand in the open.', 'tries' => 'The code for it does not stand in the open.', 'pieces' => 'UPS tells the pieces of the whole shipment, and each piece has a number of its own.',
            'cod_collected_at' => 'UPS says whether the cash was paid, and not when.', 'direction' => 'A parcel the customer sends back looks like any other.', 'order_key' => 'UPS knows a reference the sender wrote, and not the order.', 'charged_grams' => 'The weight that is charged stands on the invoice.', 'price' => 'Tracking tells no price.',
        ],
    ]],
    'gaps' => [
        'en' => ['Where an open parcel stands, but for "out for delivery": the list of codes is shown to customers only. Whoever has signed in at developer.ups.com can bring it', 'What a parcel cost, and the weight it was charged for: that stands on the invoice', 'When the cash of a parcel was collected or paid out'],
        'ar' => ['حالة الشحنة المفتوحة ما عدا «خرجت للتسليم»: قائمة الرموز تظهر للعملاء فقط، ويمكن لمن سجّل الدخول إلى developer.ups.com إحضارها', 'كلفة الشحنة والوزن المحاسَب عليه: يردان في الفاتورة', 'متى حُصِّل مبلغ الشحنة أو حُوِّل'],
    ],
    'costs' => null,
];
