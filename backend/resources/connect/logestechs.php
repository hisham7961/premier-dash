<?php

declare(strict_types=1);

use App\Domain\Connect\Adapters\Shapes\Parcels;

/**
 * LogesTechs, the system many delivery companies of the region work with. One package is asked about at a time, and only
 * the history of its states is described. A state whose meaning its name does not settle is unknown.
 */
$docs = 'https://docs.logestechs.com';
$history = static fn (string $of): array => ['path' => '/api/secure/integration/packages/status/history', 'query' => ['barcode' => $of], 'rows' => '', 'nothing' => [403, 404]];
$are = static fn (string $state, string ...$words): array => array_fill_keys($words, $state);
$states = Parcels::alsoBack([
    ...$are('made', 'DRAFT', 'CREATED', 'PENDING_CUSTOMER_CARE_APPROVAL', 'APPROVED_BY_CUSTOMER_CARE_AND_WAITING_FOR_DISPATCHER', 'ACCEPTED_BY_DRIVER_AND_PENDING_PICKUP', 'DRIVER_ARRIVED_AT_PICKUP'),
    ...$are('in_transit', 'SCANNED_BY_DRIVER_AND_IN_CAR', 'SCANNED_BY_HANDLER_AND_UNLOADED', 'MOVED_TO_SHELF_AND_OUT_OF_HANDLER_CUSTODY', 'EXPORTED_TO_HUB', 'RECEIVED_IN_HUB', 'IN_HUB', 'EXPORTED_TO_THIRD_PARTY', 'WITH_PARTNER', 'TRANSFERRED_OUT', 'RECEIVED_AT_DEPARTURE_STATION',
        'IN_TRANSIT', 'IN_TRANSIT_TO_CUSTOMER', 'CUSTOMS_CLEARANCE_STARTED', 'CUSTOMS_CLEARANCE_FINISHED', 'DELAYED', 'LATE_DELIVERY', 'POSTPONED_DELIVERY'),
    'OUT_FOR_DELIVERY' => 'out_for_delivery', ...$are('delivered', 'DELIVERED_TO_RECIPIENT', 'DELIVERED', 'DELIVERED_AND_COMPLETED'), 'FAILED' => 'failed', 'RETURNED_BY_RECIPIENT' => 'returning',
    ...$are('returned', 'RETURNED_TO_SENDER', 'DELIVERED_TO_SENDER'), 'LOST' => 'lost', ...$are('cancelled', 'CANCELLED', 'DELETED'),
    ...$are('unknown', 'ASSIGNED_TO_DRIVER_AND_PENDING_APPROVAL', 'REJECTED_BY_DRIVER_AND_PENDING_MANGEMENT', 'OPENED_ISSUE_AND_WAITING_FOR_MANAGEMENT', 'COMPLETED', 'RESOLVED_FAILURE', 'UNRESOLVED_FAILURE', 'PARTIALLY_DELIVERED', 'SWAPPED', 'BROUGHT', 'DAMAGED', 'EXPORTED', 'IN_PROGRESS', 'IN_PROGRESS_TO_HUB'),
]);

return [
    'key' => 'logestechs', 'version' => 1, 'names' => ['en' => 'LogesTechs', 'ar' => 'لوجستكس'], 'area' => 'logistics',
    'api' => ['version' => 'v5', 'read_on' => '2026-12-26', 'documents' => ['parcels' => $docs, 'signing_in' => $docs]],
    'settings' => [
        ['key' => 'carrier', 'names' => ['en' => 'Name of the delivery company', 'ar' => 'اسم شركة التوصيل'], 'example' => 'invented-express', 'pattern' => '/^[A-Za-z0-9 _-]{2,60}$/', 'says' => ['en' => 'As it stands beside the parcels in your shop or your files. Only parcels with this name are asked about.', 'ar' => 'كما يظهر بجانب الشحنات في متجرك أو ملفاتك. لا يُسأل إلا عن الشحنات التي تحمل هذا الاسم.']],
    ],
    'hosts' => ['apisv5.logestechs.com'],
    'auth' => [
        'kind' => 'bearer', 'secrets' => [['key' => 'token', 'names' => ['en' => 'API key', 'ar' => 'مفتاح الواجهة (API Key)']]],
        'as' => ['name' => 'X-API-Key', 'before' => ''], 'reads' => ['packages'], 'ends' => null,
        'wide' => [
            'en' => 'LogesTechs has no key that only reads: whoever holds it could also make and cancel packages. The platform asks only for the states of packages and has no way to send anything. If you do not want to give this key, bring in the parcels and the cash statements as files.',
            'ar' => 'لا توفّر LogesTechs مفتاحًا للقراءة فقط: من يحمله يستطيع أيضًا إنشاء الشحنات وإلغاءها. المنصة تسأل عن حالات الشحنات فقط ولا تملك طريقة لإرسال أي شيء. إن لم ترغب في إعطاء المفتاح، فأدخل الشحنات وكشوف التحصيل كملفات.',
        ],
        'how' => [
            'en' => 'In the portal of your delivery company, which runs on LogesTechs, open your profile, API Keys, and make a key with the usage "API Integration", only for this platform. Where that page is missing, ask the delivery company: its administrator makes one under Partners, API Integrations.',
            'ar' => 'في بوابة شركة التوصيل العاملة على LogesTechs افتح ملفك ثم API Keys وأنشئ مفتاحًا باستخدام «API Integration» لهذه المنصة وحدها. إن لم تظهر الصفحة، فاطلبه من شركة التوصيل، إذ ينشئه مديرها من Partners ثم API Integrations.',
        ],
    ],
    'probe' => ['path' => '/api/secure/integration/packages/statuses', 'must' => ['[0].key']],
    'sources' => ['kind' => 'carrier', 'one' => ['key' => ['setting' => 'carrier'], 'name' => ['setting' => 'carrier']]],
    'limits' => ['every_ms' => 1_000, 'again_after' => 'Retry-After'],
    'errors' => ['status' => []],
    'datasets' => ['parcels' => [
        'ask' => array_diff_key($history('{key}'), ['rows' => 1]), 'pages' => ['kind' => 'none'], 'rows' => '', 'must' => ['[0].packageTrackingStatus', '[0].createdDate'], 'shape' => 'logestechs',
        'by' => ['kind' => 'numbers', 'carriers' => ['{carrier}', 'logestechs'], 'like' => '/^[A-Za-z0-9-]{4,40}$/', 'together' => true],
        'days' => ['back' => 90], 'every_minutes' => ['least' => 60, 'usual' => 240],
        'map' => [
            'key' => '@number', 'carrier' => ['is' => 'logestechs', 'says' => 'The system the delivery company works with. Its own name is that of the source.'], 'direction' => ['is' => 'out', 'says' => 'LogesTechs does not say it here.'],
            'state' => ['@now', 'one_of' => $states], 'said_state' => '@now', 'made_at' => '@made', 'picked_at' => '@picked', 'first_try_at' => '@first_try', 'delivered_at' => '@delivered', 'closed_at' => '@closed', 'tries' => '@tries', 'failure' => '@failure',
        ],
        'with' => ['parcel_events' => ['rows' => '@events', 'map' => ['key' => ['nth'], 'at' => 'at', 'state' => ['word', 'one_of' => $states], 'code' => 'word']]],
        'one' => $history('{key}'),
        'gaps' => [
            'state' => 'The names of the states are described, their meaning is not. One whose name does not settle it is unknown.', 'made_at' => 'The first state it had.', 'cod_amount' => 'The answer that carries it is not described.', 'weight_grams' => 'The answer that carries it is not described.',
            'country' => 'No place is told.', 'price' => 'No price is told.', 'order_key' => 'The question answers with the states only.', 'cod_collected_at' => 'Its states tell when the cash reached the accountant, and not when it was taken at the door or paid to you.',
        ],
    ]],
    'gaps' => [
        'en' => ['The amount to collect, the weight and the place of a package: its answer for them is not described', 'What the delivery company pays out: bring its cash statement as a file', 'Its messages about a change are not taken in: they carry no number of their own, and are sent only once'],
        'ar' => ['المبلغ المطلوب تحصيله والوزن والمكان: الإجابة التي تحملها غير موصوفة', 'ما تحوّله شركة التوصيل: أدخل كشف التحصيل كملف', 'لا تُستقبل رسائلها عن التغييرات، إذ لا تحمل رقمًا خاصًا بها ولا تُرسل إلا مرة واحدة'],
    ],
    'costs' => null,
];
