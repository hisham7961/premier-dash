<?php

declare(strict_types=1);

/** App Store Connect: what was downloaded and bought each day by app and country, and what the owner gets for it, from the daily sales report. */
$api = 'https://developer.apple.com/documentation/appstoreconnectapi';
$help = 'https://developer.apple.com/help/app-store-connect/reference';

return [
    'key' => 'app_store_connect', 'version' => 1, 'names' => ['en' => 'App Store Connect', 'ar' => 'آب ستور كونكت'],
    'area' => 'technology',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-27', 'documents' => [
        'report' => "{$api}/get-v1-salesreports", 'columns' => "{$help}/reporting/summary-sales-report", 'types' => "{$help}/reporting/product-type-identifiers", 'when' => "{$help}/reporting/sales-and-trends-reports-availability",
        'keys' => "{$api}/creating-api-keys-for-app-store-connect-api", 'token' => "{$api}/generating-tokens-for-api-requests", 'roles' => "{$help}/account-management/role-permissions", 'limits' => "{$api}/identifying-rate-limits",
    ]],
    'settings' => [['key' => 'vendor', 'names' => ['en' => 'Vendor number', 'ar' => 'رقم المورّد'], 'example' => '80000001', 'pattern' => '/^\d{6,12}$/', 'says' => ['en' => 'Under Payments and Financial Reports, at the top left.', 'ar' => 'ضمن Payments and Financial Reports أعلى الصفحة.']]],
    'hosts' => ['api.appstoreconnect.apple.com'],
    'auth' => [
        'kind' => 'signed', 'by' => 'jwt_es256',
        'secrets' => [
            ['key' => 'issuer', 'names' => ['en' => 'Issuer ID', 'ar' => 'معرّف المُصدر']],
            ['key' => 'key_id', 'names' => ['en' => 'Key ID', 'ar' => 'معرّف المفتاح']],
            ['key' => 'private_key', 'names' => ['en' => 'Private key (the .p8 file)', 'ar' => 'المفتاح الخاص (ملف ‎.p8)'], 'says' => ['en' => 'Paste the whole content of the file. Apple lets it be downloaded once.', 'ar' => 'الصق محتوى الملف كاملاً. تسمح أبل بتنزيله مرة واحدة.']],
        ],
        'with' => ['iss' => '{secret:issuer}', 'aud' => 'appstoreconnect-v1', 'kid' => '{secret:key_id}', 'key' => 'private_key', 'lasts' => 600],
        'reads' => ['Sales'], 'refuses' => ['Admin', 'Finance', 'App Manager', 'Developer', 'Marketing', 'Customer Support'],
        'how' => [
            'en' => 'The Account Holder or an Admin opens App Store Connect, Users and Access, Integrations, App Store Connect API, and generates a team key with the role Sales and no other: a key of one person cannot read sales reports. Copy the issuer ID above the list and the key ID, and download the private key. It costs nothing beside the membership.',
            'ar' => 'يفتح صاحب الحساب أو مشرف App Store Connect ثم Users and Access ثم Integrations ثم App Store Connect API وينشئ مفتاح فريق بدور Sales وحده، فمفتاح الشخص الواحد لا يقرأ تقارير المبيعات. انسخ معرّف المُصدر أعلى القائمة ومعرّف المفتاح ونزّل المفتاح الخاص. لا رسوم عدا العضوية.',
        ],
    ],
    'probe' => ['path' => '/v1/apps', 'query' => ['limit' => '1', 'fields[apps]' => 'name'], 'must' => ['data']],
    'sources' => ['kind' => 'app', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'vendor'], 'name' => ['setting' => 'vendor'], 'zone' => ['is' => 'America/Los_Angeles']]],
    // 3,500 an hour, told in a header of several words.
    'limits' => ['every_ms' => 1_100, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'errors[0].code', 'is' => 'error_inside', 'says' => 'errors[0].code', 'words' => ['NOT_AUTHORIZED' => 'authority_ended', 'FORBIDDEN_ERROR' => 'not_allowed', 'RATE_LIMIT_EXCEEDED' => 'too_fast', 'PARAMETER_ERROR.INVALID' => 'bad_question', 'NOT_FOUND' => 'gone', 'UNEXPECTED_ERROR' => 'their_fault']]]],
    'datasets' => [
        'usage_days' => [
            'ask' => [
                'path' => '/v1/salesReports', 'query' => ['filter[frequency]' => 'DAILY', 'filter[reportDate]' => '{day}', 'filter[reportSubType]' => 'SUMMARY', 'filter[reportType]' => 'SALES', 'filter[vendorNumber]' => '{vendor}', 'filter[version]' => '1_0'],
                // A day without a sale, or one whose report is not there yet, is told as 404. The last days are asked again.
                'answer' => 'csv', 'table' => ['separator' => "\t"], 'packed' => 'gzip', 'told_as' => ['application/a-gzip'], 'nothing' => 404,
            ],
            'pages' => ['kind' => 'none'], 'rows' => '', 'must' => ['Units', 'Begin Date', 'Developer Proceeds'],
            'by' => ['kind' => 'day', 'overlap_days' => 5], 'whole' => true, 'days' => ['back' => 360, 'at_once' => 1], 'every_minutes' => ['least' => 720, 'usual' => 1_440], 'zone' => 'America/Los_Angeles', 'shape' => 'app_store_connect',
            'map' => [
                'key' => ['join' => ['"Begin Date"', '@what', '@measure']], 'on_day' => ['"Begin Date"', 'day:m/d/Y'], 'measure' => '@measure', 'value' => '@value', 'unit' => '@unit',
                'project_key' => '@app', 'platform' => 'Device', 'country' => '"Country Code"',
            ],
            'gaps' => [
                'value' => 'Proceeds are what the owner gets after Apple\'s commission and the taxes Apple pays, before the month is settled, in the currency Apple tells for the line. Refunds stand as units taken back and as proceeds below nought. A line without a unit and with an amount, as Apple writes a refund of a part, is laid aside and counted as such: Apple does not say what the amount is for.',
                'plan_key' => 'The product bought inside an app is not kept apart from its app.', 'limit' => 'Nothing of the kind is told.',
            ],
        ],
    ],
    'gaps' => [
        'en' => ['A report stands from about 8 in the morning Pacific Time on the next day, and a day is a day there, not here.', 'Apple does not tell its commission by day. It stands neither here nor apart from the taxes.', 'Reports are kept for one year. Reviews, names of buyers and numbers of subscribers are never read.', 'A refund of a part of a price is not among the proceeds: Apple writes it as a line of no unit, and it is laid aside. The payout holds it.', 'What was paid out is settled by month and comes with the bank or as a file.'],
        'ar' => ['يظهر التقرير نحو الثامنة صباحاً بتوقيت المحيط الهادئ من اليوم التالي، واليوم هو اليوم هناك لا هنا.', 'لا تذكر أبل عمولتها بحسب اليوم، ولا تفصلها هنا عن الضرائب.', 'تُحفظ التقارير سنة واحدة. لا تُقرأ أبداً المراجعات ولا أسماء المشترين ولا أرقام المشتركين.', 'ردّ جزء من السعر لا يدخل في العائدات: تكتبه أبل في سطر بلا وحدات فيُنحّى جانباً، وتجده في الدفعة المحوّلة.', 'ما دُفع يُسوّى شهرياً ويأتي مع البنك أو ملفاً.'],
    ],
    'costs' => null,
];
