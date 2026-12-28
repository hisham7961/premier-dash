<?php

declare(strict_types=1);

/** Apple Ads, by the Apple Ads Platform API. The Campaign Management API before it ends on 26 January 2027. */
$context = ['X-AP-Context' => 'adAccountId={ad_account}'];
$list = static fn (string $what): array => [
    'method' => 'POST', 'path' => "/v1/{$what}/query", 'reading' => "It asks for what is there and changes nothing: https://developer.apple.com/documentation/apple-ads-platform-api/post-{$what}-query", 'headers' => $context,
    'body' => ['pagination' => ['offset' => '{offset}', 'pageSize' => '{size}', 'fetchTotalCount' => true]], 'size' => 1_000,
];
$state = ['displayStatus', 'one_of' => ['RUNNING' => 'on', 'LIMITED' => 'on', 'PAUSED' => 'paused', 'DELETED' => 'ended'], 'else' => 'unknown'];

return [
    'key' => 'apple_ads', 'version' => 1, 'names' => ['en' => 'Apple Ads', 'ar' => 'إعلانات أبل'], 'area' => 'marketing',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => [
        'rights' => 'https://developer.apple.com/documentation/apple-ads-platform-api/implementing-oauth-for-the-apple-ads-platform-api', 'questions' => 'https://developer.apple.com/documentation/apple-ads-platform-api/calling-apple-ads-platform-api', 'limits' => 'https://developer.apple.com/documentation/apple-ads-platform-api/rate-limits',
        'account' => 'https://developer.apple.com/documentation/apple-ads-platform-api/get-ad-accounts-_id_', 'days' => 'https://developer.apple.com/documentation/apple-ads-platform-api/get-app-campaign-reports', 'campaigns' => 'https://developer.apple.com/documentation/apple-ads-platform-api/post-campaigns-query',
        'sets' => 'https://developer.apple.com/documentation/apple-ads-platform-api/post-adgroups-query', 'ads' => 'https://developer.apple.com/documentation/apple-ads-platform-api/post-ads-query', 'roles' => 'https://ads.apple.com/app-store/help/campaigns/0022-use-the-apple-ads-platform-api',
    ]],
    'settings' => [['key' => 'ad_account', 'names' => ['en' => 'Number of the ad account', 'ar' => 'رقم الحساب الإعلاني'], 'says' => ['en' => 'Only digits. Each ad account is connected by itself.', 'ar' => 'أرقام فقط. يُربط كل حساب إعلاني على حدة.'], 'example' => '555123456', 'pattern' => '/^\d{3,20}$/']],
    'hosts' => ['api.ads.apple.com', 'appleid.apple.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'clientId', 'ar' => 'clientId']],
            ['key' => 'team_id', 'names' => ['en' => 'teamId', 'ar' => 'teamId']],
            ['key' => 'key_id', 'names' => ['en' => 'keyId', 'ar' => 'keyId']],
            ['key' => 'private_key', 'names' => ['en' => 'The private key you made', 'ar' => 'المفتاح الخاص الذي أنشأته']],
        ],
        'reads' => ['searchadsorg'],
        'wide' => ['en' => 'Apple knows one right for its advertising. What it may do is decided by the role of the user: choose API Account Read Only. Nothing is written from here.', 'ar' => 'لدى أبل صلاحية واحدة لإعلاناتها، وما يُسمح به يحدده دور المستخدم: اختر API Account Read Only. لا نكتب شيئاً من هنا.'],
        'assertion' => ['kind' => 'jwt_es256', 'claims' => ['iss' => '{secret:team_id}', 'sub' => '{secret:client_id}', 'aud' => 'https://appleid.apple.com'], 'head' => ['kid' => '{secret:key_id}'], 'key' => 'private_key'],
        'ask' => ['host' => 'appleid.apple.com', 'path' => '/auth/oauth2/token', 'body' => ['grant_type' => 'client_credentials', 'client_id' => '{secret:client_id}', 'client_secret' => '{assertion}', 'scope' => 'searchadsorg']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'ends' => null,
        'how' => [
            'en' => 'In Apple Ads open Account Settings, User Management, and invite a user with the role API Account Read Only. Make a key pair on your computer with OpenSSL (curve prime256v1). The invited user signs in, opens Account Settings, API, and pastes the public key. Apple then shows clientId, teamId and keyId: copy them into the fields together with the private key.',
            'ar' => 'في إعلانات أبل افتح إعدادات الحساب ثم إدارة المستخدمين، وادعُ مستخدماً بدور API Account Read Only. أنشئ على جهازك زوج مفاتيح ببرنامج OpenSSL (المنحنى prime256v1). يسجّل المستخدم المدعو دخوله ويفتح إعدادات الحساب ثم API ويلصق المفتاح العام. تعرض أبل عندها clientId وteamId وkeyId، فانسخها إلى الحقول مع المفتاح الخاص.',
        ],
    ],
    'probe' => ['path' => '/v1/ad-accounts/{ad_account}', 'headers' => $context, 'must' => ['result.id', 'result.timezone', 'result.currency'], 'name' => 'result.name'],
    'sources' => ['kind' => 'ad_account', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'ad_account'], 'name' => 'result.name', 'currency' => 'result.currency', 'zone' => 'result.timezone']],
    'limits' => ['every_ms' => 500, 'left' => ['header' => 'RateLimit-Remaining', 'as' => 'left'], 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.code', 'words' => ['rate_limit_exceeded' => 'too_fast', 'VALIDATION_ERROR' => 'bad_question']]]],
    'datasets' => [
        'ad_days' => [
            'ask' => [
                'method' => 'POST', 'path' => '/v1/reports/apps/campaigns/query', 'reading' => 'It asks for numbers of days that have been and changes nothing: https://developer.apple.com/documentation/apple-ads-platform-api/get-app-campaign-reports', 'headers' => $context,
                'body' => [
                    'timeRange' => ['start' => '{since}', 'end' => '{until}', 'timeZone' => 'ORTZ', 'granularity' => 'DAILY'],
                    'sorting' => [['field' => 'creationTime', 'order' => 'ASC']], 'pagination' => ['offset' => '{offset}', 'pageSize' => '{size}'],
                ], 'size' => 1_000,
            ],
            'pages' => ['kind' => 'offset', 'of' => 'pagination.totalCount'], 'must' => ['pagination'], 'rows' => 'result.rows', 'rows_may_miss' => true, 'shape' => 'apple_ads',
            // Apple answers for 90 days at most, and for a single one without its day: the overlap keeps every span longer.
            'by' => ['kind' => 'day', 'overlap_days' => 31], 'days' => ['back' => 730, 'at_once' => 60], 'every_minutes' => ['least' => 180, 'usual' => 720], 'keeps' => true,
            'map' => [
                'key' => ['join' => ['date', '@campaign']], 'on_day' => 'date', 'campaign_key' => '@campaign', 'currency' => 'localSpend.currency', 'spend' => ['localSpend.amount', 'money'],
                'shown' => 'impressions', 'clicks' => 'taps', 'is_final' => ['date', 'older_than' => 30],
            ],
            'with' => ['ad_claims' => ['each' => [
                ['key' => ['is' => 'tap'], 'action' => ['is' => 'install'], 'model' => ['is' => 'tap'], 'is_counted' => ['is' => true], 'number' => 'tapInstalls'],
                ['key' => ['is' => 'view'], 'action' => ['is' => 'install'], 'model' => ['is' => 'view'], 'is_counted' => ['is' => false], 'number' => 'viewInstalls'],
            ]]],
            'gaps' => [
                'ad_key' => 'Apple tells advertisements only for one campaign at a time, so days are told by campaign.', 'reached' => 'Not told.',
                'ad_claims' => 'Installs and nothing bought: what is bought in the app is not told to Apple Ads. Those who tapped stand before those who only saw it.', 'is_final' => 'Installs can come up to 30 days after the tap.',
            ],
        ],
        'campaigns' => [
            'ask' => $list('campaigns'), 'pages' => ['kind' => 'offset', 'of' => 'pagination.totalCount'], 'must' => ['pagination'], 'rows' => 'result', 'rows_may_miss' => true,
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 180, 'usual' => 720], 'whole' => true, 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'level' => ['is' => 'campaign'], 'name' => 'name', 'state' => $state, 'said_state' => 'displayStatus', 'kind' => ['is' => 'app'], 'starts_on' => ['startTime', 'moment'], 'ends_on' => ['endTime', 'moment'],
                'currency' => 'dailyBudget.value.currency', 'budget_day' => ['dailyBudget.value.amount', 'money'], 'bidding' => 'bidStrategy.bidStrategyType',
            ],
            'parts' => [
                'sets' => ['ask' => $list('adgroups'), 'map' => [
                    'key' => ['join' => ['campaignId', 'id']], 'level' => ['is' => 'set'], 'parent_key' => 'campaignId', 'campaign_key' => 'campaignId', 'name' => 'name', 'state' => $state, 'said_state' => 'displayStatus', 'kind' => ['is' => 'app'],
                    'starts_on' => ['startTime', 'moment'], 'ends_on' => ['endTime', 'moment'], 'bidding' => 'bidStrategy.bidStrategyType',
                ]],
                'ads' => ['ask' => $list('ads'), 'map' => [
                    'key' => ['join' => ['campaignId', 'adGroupId', 'id']], 'level' => ['is' => 'ad'], 'parent_key' => ['join' => ['campaignId', 'adGroupId']], 'campaign_key' => 'campaignId', 'name' => 'name', 'state' => $state, 'said_state' => 'displayStatus', 'kind' => ['is' => 'app'],
                ]],
            ],
            'gaps' => ['creative_key' => 'The picture is that of the page in the App Store and is not brought here.', 'learning' => 'Not told.', 'audience' => 'Not taken.', 'starts_on' => 'The day by UTC, as Apple tells it.'],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['Days are told by campaign and not by advertisement.', 'Only installs are told and no purchases.', 'Only campaigns of the App Store; Apple Maps is not asked for.', 'The account of Apple is kept in one of few currencies; the dinar is not among them.'],
        'ar' => ['تُذكر الأيام لكل حملة لا لكل إعلان.', 'تُذكر عمليات التثبيت فقط دون المشتريات.', 'حملات App Store فقط، دون خرائط أبل.', 'حسابات أبل بعملات محدودة ليس الدينار منها.'],
    ],
];
