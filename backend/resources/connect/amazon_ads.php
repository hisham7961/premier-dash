<?php

declare(strict_types=1);

/** Amazon Ads, by the unified interface and its reports: the older reports end on 30 June 2027. Its days come in a report that is made first. */
$docs = 'https://d3a0d0y2hgofx6.cloudfront.net/en-us/guides/';
$specs = 'https://d1y2lf8k3vrkfu.cloudfront.net/openapi/en-us/dest/AmazonAdsAPIALL';
$app = ['Amazon-Ads-ClientId' => '{secret:client_id}'];
$client = ['client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}'];
$exchange = ['host' => 'api.amazon.com', 'path' => '/auth/o2/token'];
$columns = ['date.value', 'campaign.id', 'budgetCurrency.value', 'metric.impressions', 'metric.clicks', 'metric.totalCost', 'metric.purchasesFromClicks', 'metric.salesFromClicks', 'metric.purchases', 'metric.sales'];
$accounts = static fn (mixed $size, array $more = []): array => [
    'method' => 'POST', 'path' => '/adsApi/v1/query/advertiserAccounts', 'reading' => "It lists the accounts of whoever allowed it: {$specs}AdvertiserAccountsContract_prod_3p.json", 'body' => ['maxResults' => $size] + $more,
];
$campaign = "{$docs}campaign-management/global-campaigns.md";

return [
    'key' => 'amazon_ads', 'version' => 1, 'names' => ['en' => 'Amazon Ads', 'ar' => 'إعلانات أمازون'], 'area' => 'marketing',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-27', 'documents' => [
        'rights' => "{$docs}account-management/authorization/authorization-grants.md", 'tokens' => "{$docs}account-management/authorization/refresh-tokens.md", 'accounts' => "{$docs}account-management/accounts/retrieve-accounts.md",
        'reports' => "{$docs}reporting/ads-v1/overview.md", 'questions' => "{$docs}reporting/ads-v1/building-queries.md", 'limits' => "{$docs}reporting/ads-v1/limits.md", 'days' => "{$docs}reporting/ads-v1/dates.md", 'conversions' => "{$docs}reporting/ads-v1/metrics/amazon-retail-conversions/purchases.md",
        'costs' => "{$docs}reporting/ads-v1/metrics/costs-and-fees/costs.md", 'campaigns' => $campaign, 'contract' => "{$specs}ReportsContract_prod_3p.json",
    ]],
    'settings' => [],
    // The Emirates, Saudi Arabia, Egypt and Turkey are asked at the European address.
    'hosts' => ['advertising-api-eu.amazon.com', 'api.amazon.com'],
    'auth' => [
        'kind' => 'refresh',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'Client ID of the security profile', 'ar' => 'معرّف التطبيق (Client ID)']],
            ['key' => 'client_secret', 'names' => ['en' => 'Client secret of the security profile', 'ar' => 'المفتاح السري للتطبيق (Client Secret)']],
            ['key' => 'lasting', 'names' => ['en' => 'Refresh token', 'ar' => 'رمز التحديث (Refresh Token)'], 'says' => ['en' => 'Comes by itself once reading was allowed at Amazon.', 'ar' => 'يصل تلقائياً بعد الموافقة على القراءة لدى أمازون.']],
        ],
        'reads' => ['advertising::campaign_management'], 'refuses' => ['advertising::audiences'],
        'wide' => [
            'en' => 'Amazon knows one right for campaigns and their reports. It reaches as far as the user who allows it, so let a user who may only view the advertising account do it. Nothing is written from here.',
            'ar' => 'لدى أمازون صلاحية واحدة للحملات وتقاريرها، وحدودها حدود المستخدم الذي يمنحها. لذا دع مستخدماً لا يملك إلا الاطلاع على الحساب الإعلاني يمنحها. لا نكتب شيئاً من هنا.',
        ],
        'also' => $app,
        'ask' => $exchange + ['body' => ['grant_type' => 'refresh_token', 'refresh_token' => '{secret:lasting}', ...$client]],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in', 'lasting' => 'refresh_token'],
        'rotates' => 'lasting',
        'consent' => [
            'address' => 'https://eu.account.amazon.com/ap/oa', 'client' => 'client_id',
            'ask' => $exchange + ['body' => ['grant_type' => 'authorization_code', 'code' => '{code}', 'redirect_uri' => '{back}', 'code_verifier' => '{verifier}', ...$client]],
            'gives' => ['lasting' => 'refresh_token', 'token' => 'access_token', 'lasts' => 'expires_in'],
        ],
        'ends' => null,
        'how' => [
            'en' => 'Create a security profile for Login with Amazon in the Amazon developer console, and apply for access to the Amazon Ads API with it: Amazon looks at the application and answers by mail. Enter the address of return shown here under Allowed Return URLs in the web settings of the profile. Copy its client ID and client secret into the fields. Then a user who may only view the advertising account allows the reading.',
            'ar' => 'أنشئ ملف أمان (Security Profile) لخدمة Login with Amazon في لوحة مطوّري أمازون، ثم قدّم به طلب الوصول إلى Amazon Ads API، وستراجع أمازون الطلب وترد بالبريد. أدخل عنوان العودة الظاهر هنا في خانة Allowed Return URLs ضمن إعدادات الويب للملف، وانسخ المعرّف والمفتاح السري إلى الحقول. بعد ذلك يوافق على القراءة مستخدم لا يملك إلا الاطلاع على الحساب الإعلاني.',
        ],
    ],
    'probe' => $accounts(1) + ['must' => ['advertiserAccounts'], 'name' => 'advertiserAccounts[0].displayName'],
    'sources' => ['kind' => 'ad_account', 'is_one_everywhere' => true, 'list' => [
        'ask' => $accounts('{size}', ['nextToken' => '{cursor}']) + ['size' => 100], 'pages' => ['kind' => 'cursor', 'next' => 'nextToken'], 'must' => ['advertiserAccounts'],
        'rows' => 'advertiserAccounts', 'key' => 'advertiserAccountId', 'name' => 'displayName', 'currency' => 'currencyCode', 'zone' => 'timeZoneIana',
    ]],
    // How often changes with how busy Amazon is: 429 says when to come again.
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [
        ['when' => 'error[0].errors[0].code', 'is' => 'error_inside', 'says' => 'error[0].errors[0].code', 'words' => ['TOO_MANY_REQUESTS' => 'too_fast', 'FORBIDDEN' => 'not_allowed', 'UNAUTHORIZED' => 'authority_ended', 'NOT_FOUND' => 'gone', 'BAD_REQUEST' => 'bad_question', 'INTERNAL_ERROR' => 'their_fault']],
        ['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['invalid_grant' => 'authority_ended', 'invalid_client' => 'not_allowed', 'unauthorized_client' => 'not_allowed']],
    ]],
    'datasets' => [
        'ad_days' => [
            'made' => [
                'asks' => ['number' => 'success[0].report.reportId', 'ask' => [
                    'method' => 'POST', 'path' => '/adsApi/v1/create/reports', 'reading' => "It orders a report of days and changes nothing in the account: {$docs}reporting/ads-v1/overview.md",
                    'body' => ['accessRequestedAccounts' => [['advertiserAccountId' => '{source}']], 'reports' => [['format' => 'GZIP_JSON', 'periods' => [['datePeriod' => ['startDate' => '{since}', 'endDate' => '{until}']]], 'query' => ['fields' => $columns]]]],
                ]],
                'waits' => [
                    'ask' => ['method' => 'POST', 'path' => '/adsApi/v1/retrieve/reports', 'reading' => "It looks whether a report is ready: {$specs}ReportsContract_prod_3p.json", 'body' => ['reportIds' => ['{report}']]],
                    'state' => 'success[0].report.status', 'ready' => ['COMPLETED'], 'works' => ['PENDING', 'PROCESSING'], 'failed' => ['FAILED'], 'again_after' => 120, 'most_minutes' => 240,
                ],
                'lies_at' => [
                    'address' => 'success[0].report.completedReportParts[0].url', 'alone_in' => 'success[0].report.completedReportParts', 'may_be_none' => true, 'family' => ['amazonaws.com' => "{$specs}ReportsContract_prod_3p.json"],
                    'packed' => 'gzip', 'as' => 'json', 'columns' => $columns, 'day' => 'date.value',
                ],
            ],
            'by' => ['kind' => 'day', 'overlap_days' => 61, 'as' => 'day'], 'days' => ['back' => 730, 'at_once' => 90], 'every_minutes' => ['least' => 180, 'usual' => 720], 'keeps' => true,
            'map' => [
                'key' => ['join' => ['"date.value"', '"campaign.id"', '"budgetCurrency.value"']], 'on_day' => '"date.value"', 'campaign_key' => '"campaign.id"', 'currency' => '"budgetCurrency.value"', 'spend' => ['"metric.totalCost"', 'money'],
                'shown' => '"metric.impressions"', 'clicks' => '"metric.clicks"', 'is_final' => ['"date.value"', 'older_than' => 60],
            ],
            'with' => ['ad_claims' => ['each' => [
                ['key' => ['is' => 'click'], 'action' => ['is' => 'purchase'], 'model' => ['is' => 'click'], 'is_counted' => ['is' => true], 'number' => '"metric.purchasesFromClicks"', 'value' => ['"metric.salesFromClicks"', 'money'], 'currency' => '"budgetCurrency.value"'],
                ['key' => ['is' => 'click_or_view'], 'action' => ['is' => 'purchase'], 'model' => ['is' => 'click_or_view'], 'is_counted' => ['is' => false], 'number' => '"metric.purchases"', 'value' => ['"metric.sales"', 'money'], 'currency' => '"budgetCurrency.value"'],
            ]]],
            'gaps' => [
                'on_day' => 'A day is that of the campaign: one that runs in several countries is told by the clock of each of them.',
                'window' => 'Seven days for sponsored products of sellers and fourteen for those of vendors and for the other kinds. A report does not say which of them it was.',
                'ad_claims' => 'Purchases after a click are counted. Those that also count whoever only saw it are told beside. What Amazon has no value for stays empty and is no nought.',
                'is_final' => 'Amazon says that sales are restated for up to sixty days.', 'spend' => 'Before tax, in the currency of the budget of the campaign.', 'ad_key' => 'Days are asked for by campaign.', 'reached' => 'Reach of several days cannot be added.',
            ],
        ],
        'campaigns' => [
            'ask' => [
                'method' => 'POST', 'path' => '/adsApi/v1/query/campaigns', 'headers' => ['Amazon-Ads-AccountId' => '{source}'], 'reading' => "It lists campaigns: {$specs}CampaignsContract_prod_3p.json", 'size' => 500,
                'body' => ['adProductFilter' => ['include' => ['SPONSORED_PRODUCTS', 'SPONSORED_BRANDS', 'SPONSORED_DISPLAY', 'SPONSORED_TELEVISION']], 'maxResults' => '{size}', 'nextToken' => '{cursor}'],
            ],
            'pages' => ['kind' => 'cursor', 'next' => 'nextToken'], 'must' => ['campaigns'], 'rows' => 'campaigns', 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'whole' => true, 'shape' => 'amazon_ads',
            'map' => [
                'key' => '@key', 'level' => ['is' => 'campaign'], 'name' => '@name', 'said_state' => '@state', 'state' => ['@state', 'one_of' => ['ENABLED' => 'on', 'PAUSED' => 'paused', 'ARCHIVED' => 'ended', 'DRAFT' => 'draft'], 'else' => 'unknown'],
                'purpose' => 'adProduct', 'kind' => ['adProduct', 'one_of' => ['SPONSORED_PRODUCTS' => 'shopping', 'SPONSORED_BRANDS' => 'shopping', 'SPONSORED_DISPLAY' => 'display', 'SPONSORED_TELEVISION' => 'video'], 'else' => 'other'],
                'starts_on' => ['@from', 'moment'], 'ends_on' => ['@to', 'moment'], 'currency' => '@currency', 'budget_day' => ['@day', 'money'], 'budget_all' => ['@all', 'money'], 'bidding' => '@bidding', 'countries' => ['list_of' => '@markets'],
            ],
            'gaps' => [
                'state' => 'Switched on says that somebody wants it to run, not that it does.', 'budget_day' => 'One for a month is told by the campaign and not turned into days.', 'learning' => 'Not told.',
            ],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => [
            'Accounts of Europe, the Middle East and Africa are read. Those of the Americas and the Far East answer at another address and are not.',
            'Purchases after a click are counted. Amazon also shows sales of whoever only saw the advertisement, so its page may show more.',
            'The first reading of days waits until somebody confirms the name of the storage in which Amazon puts its reports. Should Amazon move them, it asks again.',
            'Campaigns of Amazon DSP are not read.',
        ],
        'ar' => [
            'نقرأ حسابات أوروبا والشرق الأوسط وأفريقيا. أما حسابات الأمريكتين والشرق الأقصى فلها عنوان آخر ولا نقرؤها.',
            'نحسب المشتريات التي جاءت بعد نقرة. وتعرض أمازون أيضاً مبيعات من شاهد الإعلان فقط، فقد ترى في صفحتها أرقاماً أعلى.',
            'تنتظر القراءة الأولى للأيام أن يؤكد أحدكم اسم المخزن الذي تضع فيه أمازون تقاريرها. وإن نقلتها إلى مخزن آخر سنسأل من جديد.',
            'لا نقرأ حملات Amazon DSP.',
        ],
    ],
];
