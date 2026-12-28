<?php

declare(strict_types=1);

/**
 * DHL, Shipment Tracking - Unified: one interface for all houses of DHL, which is asked about one number at a time and
 * very slowly. The house is asked for by its name, because a question without it can bring another parcel.
 */
$help = 'https://support-developer.dhl.com/support/solutions/articles';
$ask = static fn (string $number): array => ['path' => '/track/shipments', 'query' => ['trackingNumber' => $number, 'service' => '{service}', 'language' => 'en'], 'nothing' => 404];
$states = ['pre-transit' => 'made', 'transit' => 'in_transit', 'delivered' => 'delivered', 'failure' => 'failed', 'unknown' => 'unknown', 'delivered:where-it-came-from' => 'unknown'];

return [
    'key' => 'dhl', 'version' => 1, 'names' => ['en' => 'DHL', 'ar' => 'دي إتش إل'], 'area' => 'logistics',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => [
        'codes' => "{$help}/47001197243", 'one_number' => "{$help}/47001197242", 'service' => "{$help}/47001248615", 'address' => "{$help}/47001209322", 'key' => "{$help}/47001224413", 'answer' => 'https://github.com/netresearch/dhl-sdk-api-unified-tracking',
    ]],
    'settings' => [
        ['key' => 'service', 'names' => ['en' => 'House of DHL', 'ar' => 'قسم دي إتش إل'], 'example' => 'express', 'pattern' => '/^[a-z][a-z-]{1,30}$/', 'says' => ['en' => 'As DHL writes it, such as express or parcel-de. Without it DHL can answer with another parcel.', 'ar' => 'كما تكتبه DHL، مثل express أو parcel-de. من دونه قد تجيب DHL عن شحنة أخرى.']],
        ['key' => 'name', 'names' => ['en' => 'Name of the account', 'ar' => 'اسم الحساب'], 'example' => 'invented-company', 'pattern' => '/^[A-Za-z0-9_-]{1,60}$/', 'says' => ['en' => 'A short name of your own: DHL tells none.', 'ar' => 'اسم قصير تختاره أنت، لأن DHL لا تذكر اسماً.']],
        ['key' => 'parcel', 'names' => ['en' => 'Number of one of your parcels', 'ar' => 'رقم إحدى شحناتك'], 'example' => '0000000101', 'pattern' => '/^[A-Z0-9]{8,39}$/', 'says' => ['en' => 'The connection is tried with a question about it.', 'ar' => 'يُجرَّب الاتصال بالسؤال عنها.']],
    ],
    'hosts' => ['api-eu.dhl.com'],
    'auth' => [
        'kind' => 'bearer', 'secrets' => [['key' => 'token', 'names' => ['en' => 'API key', 'ar' => 'مفتاح الواجهة (API Key)']]],
        'as' => ['name' => 'DHL-API-Key', 'before' => ''], 'reads' => ['track'], 'ends' => null,
        'how' => [
            'en' => 'On developer.dhl.com sign in, create an app only for this platform and add to it "Shipment Tracking - Unified" and nothing else: the key of an app opens everything the app was given. Once DHL has approved it, open the app and choose "Show key". A new key may ask 250 times a day, once in five seconds; for more parcels ask DHL on the same page to raise it.',
            'ar' => 'سجّل الدخول إلى developer.dhl.com وأنشئ تطبيقاً لهذه المنصة وحدها، وأضف إليه «Shipment Tracking - Unified» فقط، لأن مفتاح التطبيق يفتح كل ما أُعطي له. بعد موافقة DHL افتح التطبيق واختر «Show key». يسمح المفتاح الجديد بـ250 سؤالاً في اليوم وسؤال كل خمس ثوانٍ، ولعدد أكبر من الشحنات اطلب من DHL رفع الحد من الصفحة نفسها.',
        ],
    ],
    'probe' => $ask('{parcel}') + ['must' => ['shipments']],
    'sources' => ['kind' => 'carrier', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'name'], 'name' => ['setting' => 'name']]],
    'limits' => ['every_ms' => 5_000, 'a_day' => 250, 'again_after' => 'Retry-After'],
    'errors' => ['status' => []],
    'datasets' => ['parcels' => [
        'ask' => $ask('{key}'), 'pages' => ['kind' => 'none'], 'rows' => 'shipments', 'shape' => 'dhl',
        'by' => ['kind' => 'numbers', 'carriers' => ['dhl', 'dhl {service}', 'dhl_{service}', 'dhl-{service}'], 'like' => '/^[A-Z0-9]{8,39}$/'],
        'days' => ['back' => 60], 'every_minutes' => ['least' => 360, 'usual' => 1440],
        'map' => [
            'key' => 'id', 'carrier' => ['is' => 'dhl', 'says' => 'Everything DHL answers about is its own.'], 'service' => 'service', 'direction' => ['is' => 'out', 'says' => 'DHL does not say whether the customer sends it.'],
            'state' => ['@now', 'one_of' => $states], 'said_state' => '@now', 'made_at' => '@made', 'picked_at' => '@picked', 'promised_on' => '@promised', 'delivered_at' => '@delivered', 'closed_at' => '@closed',
            'from_country' => 'origin.address.countryCode', 'from_city' => 'origin.address.addressLocality', 'country' => 'destination.address.countryCode', 'city' => 'destination.address.addressLocality', 'weight_grams' => '@grams', 'pieces' => 'details.totalNumberOfPieces',
        ],
        'with' => ['parcel_events' => ['rows' => '@events', 'map' => ['key' => ['nth'], 'at' => 'at', 'state' => ['word', 'one_of' => $states], 'code' => 'word', 'country' => 'country', 'city' => 'city']]],
        'one' => [...$ask('{key}'), 'rows' => 'shipments'],
        'gaps' => [
            'state' => 'DHL has five words. "Failure" is every reason why it was not handed over, a parcel sent back among them, and there is no word for the way back. What was handed over in the country it came from, and was to go to another, is unknown.',
            'made_at' => 'The first thing that happened to it. Some houses write the hour of the place without saying so: it is read by the clock of its country, and left out where the country has several.',
            'tries' => 'A failure is not always a try at the door, so no tries are counted.', 'direction' => 'A parcel the customer sends back looks like any other.', 'order_key' => 'DHL knows a reference the sender wrote, and not the order.',
            'charged_grams' => 'The weight that is charged stands on the invoice.', 'price' => 'Tracking tells no price.', 'cod_amount' => 'Tracking tells no amount that was collected.',
        ],
    ]],
    'gaps' => [
        'en' => ['What a parcel cost, and the weight it was charged for: that stands on the invoice', 'What was collected at the door', 'Whether a parcel went back to the sender: DHL has no word for it', 'More than 250 parcels a day, until DHL raises the limit of the key'],
        'ar' => ['كلفة الشحنة والوزن المحاسَب عليه: يردان في الفاتورة', 'المبلغ المحصَّل عند التسليم', 'هل عادت الشحنة إلى المرسل: لا توجد لدى DHL كلمة لذلك', 'أكثر من 250 شحنة في اليوم إلى أن ترفع DHL حد المفتاح'],
    ],
    'costs' => null,
];
