<?php

declare(strict_types=1);

/** Google Play: how often an app was installed, taken off and updated each day by country, and how often it crashed by version, from the files Google writes by month. */
$help = 'https://support.google.com/googleplay/android-developer/answer';
$csv = static fn (string $what, string $by): array => [
    'path' => "/{bucket}/stats/{$what}/{$what}_{package}_{day}_{$by}.csv", 'answer' => 'csv', 'table' => ['encoding' => 'utf-16'], 'told_as' => ['application/octet-stream', 'application/vnd.ms-excel'],
    // A month in which nothing was counted has no file.
    'nothing' => 404,
];
$map = ['on_day' => ['Date', 'day'], 'measure' => '@measure', 'value' => '@value', 'unit' => '@unit', 'project_key' => '"Package Name"', 'platform' => ['is' => 'android']];

return [
    'key' => 'google_play', 'version' => 1, 'names' => ['en' => 'Google Play', 'ar' => 'جوجل بلاي'],
    'area' => 'technology',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-27', 'documents' => ['reports' => "{$help}/6135870", 'earnings' => "{$help}/2482017", 'files' => 'https://docs.cloud.google.com/storage/docs/request-endpoints']],
    'settings' => [
        ['key' => 'bucket', 'names' => ['en' => 'Cloud Storage bucket', 'ar' => 'حاوية Cloud Storage'], 'example' => 'pubsite_prod_rev_00000000000000000001', 'pattern' => '/^pubsite_prod(?:_rev)?_[0-9]{8,40}$/', 'says' => ['en' => 'On the page Download reports, Copy Cloud Storage URI. Only the part that begins with pubsite_prod.', 'ar' => 'في صفحة Download reports اختر Copy Cloud Storage URI. الجزء الذي يبدأ بـ pubsite_prod فقط.']],
        ['key' => 'package', 'names' => ['en' => 'Package name of the app', 'ar' => 'اسم حزمة التطبيق'], 'example' => 'example.invented.till', 'pattern' => '/^[A-Za-z][A-Za-z0-9_]*(?:\.[A-Za-z][A-Za-z0-9_]*){1,8}$/', 'says' => ['en' => 'Each app is connected by itself.', 'ar' => 'يُربط كل تطبيق وحده.']],
    ],
    'hosts' => ['storage.googleapis.com', 'oauth2.googleapis.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'email', 'names' => ['en' => 'client_email of the service account', 'ar' => 'client_email لحساب الخدمة']],
            ['key' => 'private_key', 'names' => ['en' => 'private_key of the service account', 'ar' => 'private_key لحساب الخدمة']],
        ],
        'reads' => ['https://www.googleapis.com/auth/devstorage.read_only'], 'refuses' => ['https://www.googleapis.com/auth/devstorage.read_write', 'https://www.googleapis.com/auth/devstorage.full_control', 'https://www.googleapis.com/auth/androidpublisher'],
        'assertion' => ['kind' => 'jwt_rs256', 'claims' => ['iss' => '{secret:email}', 'scope' => 'https://www.googleapis.com/auth/devstorage.read_only', 'aud' => 'https://oauth2.googleapis.com/token'], 'key' => 'private_key'],
        'ask' => ['host' => 'oauth2.googleapis.com', 'path' => '/token', 'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => '{assertion}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'how' => [
            'en' => 'In the Google Cloud console make a service account without any role and a key for it as JSON. In the Play Console open Users and permissions, invite the address of the service account, and give it only View app information and download bulk reports, for the whole account. Copy client_email and private_key here. Do not give it financial data, reviews or releases. It costs nothing.',
            'ar' => 'في لوحة Google Cloud أنشئ حساب خدمة بلا أي دور ومفتاحاً له بصيغة JSON. في Play Console افتح Users and permissions وادعُ عنوان حساب الخدمة وامنحه فقط View app information and download bulk reports للحساب كله. انسخ client_email وprivate_key إلى هنا. لا تمنحه البيانات المالية ولا المراجعات ولا الإصدارات. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/storage/v1/b/{bucket}/o', 'query' => ['prefix' => 'stats/installs/installs_{package}_', 'maxResults' => '1', 'fields' => 'kind,items(name)'], 'must' => ['items[0].name']],
    'sources' => ['kind' => 'app', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'package'], 'name' => ['setting' => 'package'], 'zone' => ['is' => 'America/Los_Angeles']]],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error.code', 'is' => 'error_inside', 'says' => 'error.errors[0].reason', 'words' => ['authError' => 'authority_ended', 'forbidden' => 'not_allowed', 'rateLimitExceeded' => 'too_fast', 'userRateLimitExceeded' => 'too_fast', 'notFound' => 'gone', 'backendError' => 'their_fault']]]],
    'datasets' => [
        'usage_days' => [
            'ask' => $csv('installs', 'country'), 'pages' => ['kind' => 'none'], 'rows' => '', 'must' => ['Date', 'Package Name', 'Country', 'Daily Device Installs'],
            // The file of a month grows by a day each day and can still change after the month.
            'by' => ['kind' => 'day', 'as' => 'Ym', 'overlap_days' => 10], 'days' => ['back' => 730, 'at_once' => 'month'], 'every_minutes' => ['least' => 720, 'usual' => 1_440], 'zone' => 'America/Los_Angeles', 'shape' => 'google_play',
            'map' => ['key' => ['join' => ['Date', '@what', '@measure']], 'country' => 'Country'] + $map,
            'parts' => ['crashes' => ['ask' => $csv('crashes', 'app_version'), 'must' => ['Date', 'Package Name', 'App Version Code', 'Daily Crashes'], 'shape' => 'google_play', 'map' => ['key' => ['join' => ['Date', '@what', '@measure']], 'plan_key' => '"App Version Code"'] + $map]],
            'gaps' => ['plan_key' => 'For crashes it is the number of the version of the app.', 'value' => 'Devices are counted and not people. Google leaves out countries and versions with very few.', 'limit' => 'Nothing of the kind is told.'],
        ],
    ],
    'gaps' => [
        'en' => ['Google writes these files some days late, and a day is a day in Pacific Time.', 'Sales and the commission of Google stand in packed files whose names cannot be foretold. Bring the earnings report in as a file.', 'Reviews and whatever names a buyer or an order are never read.'],
        'ar' => ['تكتب جوجل هذه الملفات متأخرة بضعة أيام، واليوم هو اليوم بتوقيت المحيط الهادئ.', 'المبيعات وعمولة جوجل في ملفات مضغوطة لا يمكن معرفة أسمائها مسبقاً. استورد تقرير الأرباح ملفاً.', 'لا تُقرأ أبداً المراجعات ولا ما يذكر مشترياً أو طلباً.'],
    ],
    'costs' => null,
];
