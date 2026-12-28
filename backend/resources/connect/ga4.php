<?php

declare(strict_types=1);

/** Google Analytics 4: visits by day and where they came from. No single visitor is asked for. */
$dimensions = ['date', 'sessionSource', 'sessionMedium', 'sessionCampaignName', 'sessionDefaultChannelGroup', 'countryId', 'deviceCategory'];
$metrics = ['sessions', 'totalUsers', 'newUsers', 'itemViewEvents', 'addToCarts', 'checkouts', 'ecommercePurchases', 'purchaseRevenue'];
$named = static fn (string $name): array => ['name' => $name];
$of = static fn (string $name): string => 'dimensionValues['.array_search($name, $dimensions, true).'].value';
$much = static fn (string $name): string => 'metricValues['.array_search($name, $metrics, true).'].value';

return [
    'key' => 'ga4', 'version' => 1, 'names' => ['en' => 'Google Analytics 4', 'ar' => 'تحليلات جوجل 4'], 'area' => 'marketing',
    'api' => ['version' => 'v1beta', 'read_on' => '2026-12-26', 'documents' => [
        'report' => 'https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport', 'answer' => 'https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/RunReportResponse', 'names' => 'https://developers.google.com/analytics/devguides/reporting/data/v1/api-schema',
        'limits' => 'https://developers.google.com/analytics/devguides/reporting/data/v1/quotas', 'property' => 'https://developers.google.com/analytics/devguides/config/admin/v1/rest/v1beta/properties/get', 'fresh' => 'https://support.google.com/analytics/answer/11198161', 'token' => 'https://developers.google.com/identity/protocols/oauth2/service-account',
    ]],
    'settings' => [['key' => 'property', 'names' => ['en' => 'Property ID', 'ar' => 'رقم الموقع (Property ID)'], 'says' => ['en' => 'Only digits: Admin, Property details, at the top right. Each property is connected by itself.', 'ar' => 'أرقام فقط: من المشرف ثم تفاصيل الموقع في الأعلى. يُربط كل موقع على حدة.'], 'example' => '555000123', 'pattern' => '/^\d{5,15}$/']],
    'hosts' => ['analyticsadmin.googleapis.com', 'analyticsdata.googleapis.com', 'oauth2.googleapis.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'email', 'names' => ['en' => 'client_email of the service account', 'ar' => 'client_email لحساب الخدمة']],
            ['key' => 'private_key', 'names' => ['en' => 'private_key of the service account', 'ar' => 'private_key لحساب الخدمة']],
        ],
        'reads' => ['https://www.googleapis.com/auth/analytics.readonly'], 'refuses' => ['https://www.googleapis.com/auth/analytics', 'https://www.googleapis.com/auth/analytics.edit'],
        'assertion' => ['kind' => 'jwt_rs256', 'claims' => ['iss' => '{secret:email}', 'scope' => 'https://www.googleapis.com/auth/analytics.readonly', 'aud' => 'https://oauth2.googleapis.com/token'], 'key' => 'private_key'],
        'ask' => ['host' => 'oauth2.googleapis.com', 'path' => '/token', 'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => '{assertion}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'ends' => null,
        'how' => [
            'en' => 'In the Google Cloud console make a project and enable the Google Analytics Data API and the Google Analytics Admin API in it. Make a service account there and a key for it as JSON. In Google Analytics open Admin, Property access management, add the address of the service account and give it the role Viewer. Copy client_email and private_key from the JSON file into the fields, then keep the file in a safe place or delete it.',
            'ar' => 'أنشئ مشروعاً في Google Cloud وفعّل فيه Google Analytics Data API وGoogle Analytics Admin API. أنشئ فيه حساب خدمة ومفتاحاً له بصيغة JSON. في تحليلات جوجل افتح المشرف ثم إدارة الوصول إلى الموقع، وأضف عنوان حساب الخدمة بدور المشاهد. انسخ client_email وprivate_key من ملف JSON إلى الحقول، ثم احفظ الملف في مكان آمن أو احذفه.',
        ],
    ],
    'probe' => ['path' => '/v1beta/properties/{property}', 'must' => ['name', 'timeZone', 'currencyCode'], 'name' => 'displayName'],
    'sources' => ['kind' => 'web_property', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'property'], 'name' => 'displayName', 'currency' => 'currencyCode', 'zone' => 'timeZone']],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.status', 'words' => [
        'UNAUTHENTICATED' => 'authority_ended', 'PERMISSION_DENIED' => 'not_allowed', 'RESOURCE_EXHAUSTED' => 'too_fast', 'INVALID_ARGUMENT' => 'bad_question', 'NOT_FOUND' => 'gone', 'INTERNAL' => 'their_fault', 'UNAVAILABLE' => 'their_fault',
    ]]]],
    'datasets' => [
        'web_days' => [
            'ask' => [
                'method' => 'POST', 'host' => 'analyticsdata.googleapis.com', 'path' => '/v1beta/properties/{source}:runReport', 'reading' => 'It puts a report together and changes nothing: https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport',
                'body' => [
                    'dateRanges' => [['startDate' => '{since}', 'endDate' => '{until}']], 'dimensions' => array_map($named, $dimensions), 'metrics' => array_map($named, $metrics),
                    'orderBys' => array_map(static fn (string $name): array => ['dimension' => ['dimensionName' => $name]], $dimensions), 'limit' => '{size}', 'offset' => '{offset}',
                ], 'size' => 10_000,
            ],
            'pages' => ['kind' => 'offset'], 'must' => ['kind', 'metricHeaders'], 'rows' => 'rows', 'rows_may_miss' => true, 'shape' => 'ga4',
            // Google finds out days later where a visit came from: its row then stands under other words, and the one before is gone.
            'by' => ['kind' => 'day', 'overlap_days' => 13], 'whole' => true, 'days' => ['back' => 1_100, 'at_once' => 31], 'every_minutes' => ['least' => 180, 'usual' => 720],
            'map' => [
                'key' => ['join' => array_map($of, $dimensions)], 'on_day' => [$of('date'), 'day:Ymd'], 'source' => $of('sessionSource'), 'medium' => $of('sessionMedium'), 'campaign' => $of('sessionCampaignName'), 'channel' => $of('sessionDefaultChannelGroup'),
                'country' => '@country', 'device' => $of('deviceCategory'), 'visits' => $much('sessions'), 'people' => $much('totalUsers'), 'new_people' => $much('newUsers'), 'product_views' => $much('itemViewEvents'),
                'carts' => $much('addToCarts'), 'checkouts' => $much('checkouts'), 'purchases' => $much('ecommercePurchases'), 'value' => [$much('purchaseRevenue'), 'money'], 'currency' => ['source'],
                'is_sampled' => ['any_of' => ['$.metadata.samplingMetadatas', '$.metadata.subjectToThresholding', '$.metadata.dataLossFromOtherRow']],
            ],
            'gaps' => [
                'people' => 'Those of one day, one source, one country and one device. The same person can stand in several rows, so they are not to be added.', 'is_sampled' => 'Google says it of a whole answer and not of a row: that it was estimated from a part, that rows with few people were held back, or that some were put together.',
                'value' => 'Less what was given back, as Google counts it. The shop tells what was really sold.',
            ],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['Google leaves out rows with very few people and puts what is left over under "(other)", so sums can be lower than in its own pages.', 'The last 12 days still change, also where a visit came from, and are read again.', 'Whoever refuses cookies may be missing.'],
        'ar' => ['تُسقط جوجل الصفوف التي يقل فيها عدد الأشخاص كثيراً، وتجمع الباقي تحت «(other)»، فقد تقل المجاميع عمّا في صفحاتها.', 'تتغير آخر 12 يوماً، ومعها مصدر الزيارة، فتُقرأ من جديد في كل مرة.', 'قد يغيب من يرفض ملفات تعريف الارتباط.'],
    ],
];
