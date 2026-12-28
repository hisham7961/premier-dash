<?php

declare(strict_types=1);

/** Google Search Console: what was typed into the search and which page it led to, by day. */
return [
    'key' => 'search_console', 'version' => 1, 'names' => ['en' => 'Google Search Console', 'ar' => 'جوجل سيرش كونسول'], 'area' => 'marketing',
    'api' => ['version' => 'v3', 'read_on' => '2026-12-26', 'documents' => ['days' => 'https://developers.google.com/webmaster-tools/v1/searchanalytics/query', 'sites' => 'https://developers.google.com/webmaster-tools/v1/sites/list', 'roles' => 'https://support.google.com/webmasters/answer/7687615', 'token' => 'https://developers.google.com/identity/protocols/oauth2/service-account']],
    'settings' => [],
    'hosts' => ['www.googleapis.com', 'oauth2.googleapis.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'email', 'names' => ['en' => 'client_email of the service account', 'ar' => 'client_email لحساب الخدمة']],
            ['key' => 'private_key', 'names' => ['en' => 'private_key of the service account', 'ar' => 'private_key لحساب الخدمة']],
        ],
        'reads' => ['https://www.googleapis.com/auth/webmasters.readonly'], 'refuses' => ['https://www.googleapis.com/auth/webmasters'],
        'assertion' => ['kind' => 'jwt_rs256', 'claims' => ['iss' => '{secret:email}', 'scope' => 'https://www.googleapis.com/auth/webmasters.readonly', 'aud' => 'https://oauth2.googleapis.com/token'], 'key' => 'private_key'],
        'ask' => ['host' => 'oauth2.googleapis.com', 'path' => '/token', 'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => '{assertion}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'ends' => null,
        'how' => [
            'en' => 'In the Google Cloud console make a project and enable the Google Search Console API in it. Make a service account there and a key for it as JSON. In Search Console open Settings, Users and permissions, add the address of the service account and choose Restricted. Copy client_email and private_key from the JSON file into the fields, then keep the file in a safe place or delete it.',
            'ar' => 'أنشئ مشروعاً في Google Cloud وفعّل فيه Google Search Console API. أنشئ فيه حساب خدمة ومفتاحاً له بصيغة JSON. في Search Console افتح الإعدادات ثم المستخدمون والأذونات، وأضف عنوان حساب الخدمة واختر الإذن المقيّد. انسخ client_email وprivate_key من ملف JSON إلى الحقول، ثم احفظ الملف في مكان آمن أو احذفه.',
        ],
    ],
    'probe' => ['path' => '/webmasters/v3/sites', 'must' => ['siteEntry'], 'name' => 'siteEntry[0].siteUrl'],
    'sources' => ['kind' => 'web_property', 'is_one_everywhere' => true, 'list' => [
        'ask' => ['path' => '/webmasters/v3/sites'], 'must' => ['siteEntry'], 'rows' => 'siteEntry', 'key' => 'siteUrl', 'name' => 'siteUrl', 'zone' => ['is' => 'America/Los_Angeles'],
    ]],
    'limits' => ['every_ms' => 200, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.code', 'words' => [
        401 => 'authority_ended', 403 => 'not_allowed', 429 => 'too_fast', 400 => 'bad_question', 404 => 'gone', 500 => 'their_fault', 503 => 'their_fault',
    ]]]],
    'datasets' => [
        'search_days' => [
            'ask' => [
                'method' => 'POST', 'path' => '/webmasters/v3/sites/{source}/searchAnalytics/query', 'reading' => 'It asks for numbers of the search and changes nothing: https://developers.google.com/webmaster-tools/v1/searchanalytics/query',
                'body' => ['startDate' => '{since}', 'endDate' => '{until}', 'dimensions' => ['date', 'page', 'query'], 'type' => 'web', 'rowLimit' => '{size}', 'startRow' => '{offset}'], 'size' => 25_000,
            ],
            'pages' => ['kind' => 'offset'], 'must' => ['responseAggregationType'], 'rows' => 'rows', 'rows_may_miss' => true, 'shape' => 'search_console',
            // Few days at a time: Google tells the best rows of what is asked for and not every one.
            'by' => ['kind' => 'day', 'overlap_days' => 5], 'days' => ['back' => 480, 'at_once' => 7], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'America/Los_Angeles',
            'map' => ['key' => ['join' => ['keys[0]', '@address', 'keys[2]']], 'on_day' => 'keys[0]', 'page' => '@page', 'query' => 'keys[2]', 'shown' => 'impressions', 'clicks' => 'clicks', 'position' => 'position'],
            'gaps' => [
                'page' => 'Without what stands behind the question mark: it names clicks and people. Addresses that differ only there are rows of their own with the same page.',
                'query' => 'Google leaves out what only few people typed, to protect them, so sums are lower than in Search Console.', 'country' => 'Not asked for: with it Google would leave out still more of the words.', 'device' => 'As with the country.',
                'position' => 'An average for that day, page and word. Averages are not to be added.',
            ],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['A day is that of California, not that of the company.', 'What only few people typed is left out by Google.', 'Only the usual web results: no pictures, news or Discover.'],
        'ar' => ['اليوم هنا بتوقيت كاليفورنيا لا بتوقيت الشركة.', 'تُسقط جوجل ما كتبه عدد قليل من الأشخاص.', 'نتائج الويب المعتادة فقط، دون الصور والأخبار وDiscover.'],
    ],
];
