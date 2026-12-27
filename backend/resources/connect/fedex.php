<?php

declare(strict_types=1);

use App\Domain\Connect\Adapters\Shapes\Parcels;

/**
 * FedEx, Track by Tracking Number. It hands out nothing by itself: it is asked about the numbers the company knows,
 * thirty at a time. Of the codes only those stand here whose meaning FedEx writes down; every other one is unknown.
 */
$track = 'https://developer.fedex.com/api/en-us/catalog/track/v1/docs.html';
$ask = static fn (string $number): array => ['method' => 'POST', 'path' => '/track/v1/trackingnumbers', 'reading' => "{$track} says that it returns tracking information for the numbers given. It books, changes and prints nothing.", 'body' => ['includeDetailedScans' => true, 'trackingInfo' => $number === '*' ? ['*' => ['trackingNumberInfo' => ['trackingNumber' => '{key}']]] : [['trackingNumberInfo' => ['trackingNumber' => $number]]]]];
$states = Parcels::alsoBack([
    'OC' => 'made', 'PU' => 'picked_up', 'DO' => 'picked_up', 'IP' => 'picked_up', 'PX' => 'picked_up',
    'IT' => 'in_transit', 'AF' => 'in_transit', 'AR' => 'in_transit', 'DP' => 'in_transit', 'TR' => 'in_transit', 'PM' => 'in_transit', 'MD' => 'in_transit', 'CH' => 'in_transit', 'HP' => 'in_transit',
    'CC' => 'in_transit', 'CP' => 'in_transit', 'CD' => 'in_transit', 'EA' => 'in_transit', 'DD' => 'in_transit', 'DY' => 'in_transit', 'AE' => 'in_transit', 'AO' => 'in_transit',
    'OD' => 'out_for_delivery', 'DL' => 'delivered', 'DE' => 'failed', 'CA' => 'cancelled', 'RS' => 'returning', 'SE' => 'unknown',
]);

return [
    'key' => 'fedex', 'version' => 1, 'names' => ['en' => 'FedEx', 'ar' => 'فيديكس'], 'area' => 'logistics',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['parcels' => $track, 'signing_in' => 'https://developer.fedex.com/api/en-us/catalog/authorization/v1/docs.html', 'limits' => 'https://developer.fedex.com/api/en-us/guides/ratelimits.html', 'codes' => 'https://developer.fedex.com/api/en-us/guides/api-reference.html']],
    'settings' => [
        ['key' => 'name', 'names' => ['en' => 'Name of the account', 'ar' => 'اسم الحساب'], 'example' => 'invented-company', 'pattern' => '/^[A-Za-z0-9_-]{1,60}$/', 'says' => ['en' => 'A short name of your own: FedEx tells none.', 'ar' => 'اسم قصير تختاره أنت، لأن فيديكس لا تذكر اسمًا.']],
        ['key' => 'parcel', 'names' => ['en' => 'Number of one of your parcels', 'ar' => 'رقم إحدى شحناتك'], 'example' => '000000000101', 'pattern' => '/^[0-9]{12,22}$/', 'says' => ['en' => 'The connection is tried with a question about it. Any parcel sent in the last weeks will do.', 'ar' => 'يُجرَّب الاتصال بالسؤال عنها. تصلح أي شحنة أُرسلت في الأسابيع الأخيرة.']],
    ],
    'hosts' => ['apis.fedex.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [['key' => 'client_id', 'names' => ['en' => 'API key', 'ar' => 'مفتاح الواجهة (API Key)']], ['key' => 'client_secret', 'names' => ['en' => 'Secret key', 'ar' => 'المفتاح السري (Secret Key)']]],
        'ask' => ['path' => '/oauth/token', 'body' => ['grant_type' => 'client_credentials', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'reads' => ['track'],
        'how' => [
            'en' => 'On developer.fedex.com create an organization, then a project only for this platform. Choose "Track API" alone: not Ship, not Pickup, not Rate. Whoever holds the keys of a project can do everything the project was given. Move the project to production, copy the API key and the secret key from its overview, and enter them here.',
            'ar' => 'في developer.fedex.com أنشئ مؤسسة ثم مشروعًا لهذه المنصة وحدها. اختر «Track API» فقط، لا Ship ولا Pickup ولا Rate، فمن يحمل مفاتيح المشروع يستطيع كل ما أُعطي للمشروع. انقل المشروع إلى الإنتاج، ثم انسخ API key وSecret key من صفحته وأدخلهما هنا.',
        ],
    ],
    'probe' => [...$ask('{parcel}'), 'must' => ['output.completeTrackResults']],
    'sources' => ['kind' => 'carrier', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'name'], 'name' => ['setting' => 'name']]],
    'limits' => ['every_ms' => 500, 'a_day' => 100_000, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'errors[0].code', 'is' => 'error_inside', 'says' => 'errors[0].code', 'words' => ['NOT.AUTHORIZED.ERROR' => 'authority_ended', 'FORBIDDEN.ERROR' => 'not_allowed', 'INTERNAL.SERVER.ERROR' => 'their_fault', 'SERVICE.UNAVAILABLE.ERROR' => 'their_fault']]]],
    'datasets' => ['parcels' => [
        'ask' => $ask('*'), 'pages' => ['kind' => 'none'], 'rows' => 'output.completeTrackResults', 'shape' => 'fedex',
        'by' => ['kind' => 'numbers', 'at_once' => 30, 'carriers' => ['fedex', 'fedex express', 'fedex ground', 'federal express'], 'like' => '/^[0-9]{12}([0-9]{3}|[0-9]{8}|[0-9]{10})?$/'],
        'days' => ['back' => 90], 'every_minutes' => ['least' => 60, 'usual' => 240],
        'map' => [
            'key' => 'trackingNumber', 'carrier' => ['is' => 'fedex', 'says' => 'Everything FedEx answers about is its own.'], 'service' => '@service', 'direction' => ['is' => 'out', 'says' => 'FedEx does not say whether the customer sends it.'],
            'state' => ['@now', 'one_of' => $states], 'said_state' => '@now', 'made_at' => '@made', 'picked_at' => '@picked', 'promised_on' => '@promised', 'first_try_at' => '@first_try', 'delivered_at' => '@delivered', 'closed_at' => '@closed', 'tries' => '@tries', 'failure' => '@failure',
            'from_country' => '@from.countryCode', 'from_city' => '@from.city', 'country' => '@to.countryCode', 'city' => '@to.city', 'weight_grams' => '@grams',
        ],
        'with' => ['parcel_events' => ['rows' => '@events', 'map' => ['key' => ['nth'], 'at' => 'at', 'state' => ['word', 'one_of' => $states], 'code' => 'word', 'country' => 'country', 'city' => 'city']]],
        'one' => [...$ask('{key}'), 'rows' => 'output.completeTrackResults'],
        'gaps' => [
            'order_key' => 'FedEx knows a reference the sender wrote, and not the order.', 'direction' => 'A parcel the customer sends back looks like any other.', 'state' => 'A code FedEx does not describe is unknown. Handed over after the parcel was sent back means back at the sender.',
            'made_at' => 'The first thing that happened to it. FedEx keeps it for ninety days after it was handed over.', 'pieces' => 'FedEx tells the pieces of the whole shipment, and each piece has a number of its own.', 'charged_grams' => 'The weight that is charged stands on the invoice.', 'price' => 'Tracking tells no price.',
            'cod_amount' => 'Tracking tells no amount that was collected.',
        ],
    ]],
    'gaps' => [
        'en' => ['What a parcel cost, and the weight it was charged for: that stands on the invoice', 'What was collected at the door', 'Numbers FedEx has given out twice are left out, because it cannot be told which one is yours', 'Stamps of a direct injection (FAD) are not answered here'],
        'ar' => ['كلفة الشحنة والوزن المحاسَب عليه: يردان في الفاتورة', 'المبلغ المحصَّل عند التسليم', 'الأرقام التي أصدرتها فيديكس مرتين تُترك، إذ لا يُعرف أيها لك', 'شحنات الحقن المباشر (FAD) لا يُجاب عنها هنا'],
    ],
    'costs' => null,
];
