<?php

declare(strict_types=1);

/**
 * Google Ads. Days are asked for by campaign, because one that runs everywhere has no advertisements to ask for, and
 * what is spent there would be missing. What was brought is a second question of the same days: Google does not tell
 * spend and the kind of a conversion in one.
 */
$path = '/v26/customers/{source}/googleAds:search';
$reads = 'It answers a query that begins with SELECT and changes nothing: https://developers.google.com/google-ads/api/rest/common/search';
$ask = static fn (string $query, string $at = '/v26/customers/{source}/googleAds:search'): array => [
    'method' => 'POST', 'path' => $at, 'reading' => $reads, 'headers' => ['login-customer-id' => '{account}'], 'body' => ['query' => $query, 'pageToken' => '{cursor}'], 'size' => 10_000,
];
$pages = ['pages' => ['kind' => 'cursor', 'next' => 'nextPageToken'], 'rows' => 'results', 'rows_may_miss' => true, 'must' => ['fieldMask']];
$state = static fn (string $place): array => [$place, 'one_of' => [
    'ELIGIBLE' => 'on', 'LIMITED' => 'on', 'LEARNING' => 'on', 'PAUSED' => 'paused', 'REMOVED' => 'ended', 'ENDED' => 'ended',
    'NOT_ELIGIBLE' => 'unknown', 'PENDING' => 'unknown', 'MISCONFIGURED' => 'unknown', 'UNKNOWN' => 'unknown', 'UNSPECIFIED' => 'unknown',
]];
$set = ['join' => ['campaign.id', 'adGroup.id']];
$ad = ['join' => ['campaign.id', 'adGroup.id', 'adGroupAd.ad.id']];

return [
    'key' => 'google_ads', 'version' => 1, 'names' => ['en' => 'Google Ads', 'ar' => 'إعلانات جوجل'], 'area' => 'marketing',
    'api' => ['version' => 'v26', 'read_on' => '2026-12-26', 'documents' => [
        'search' => 'https://developers.google.com/google-ads/api/rest/common/search', 'headers' => 'https://developers.google.com/google-ads/api/rest/auth', 'service_accounts' => 'https://developers.google.com/google-ads/api/docs/oauth/service-accounts', 'token' => 'https://developers.google.com/identity/protocols/oauth2/service-account',
        'levels' => 'https://developers.google.com/google-ads/api/docs/api-policy/access-levels', 'conversions' => 'https://developers.google.com/google-ads/api/docs/conversions/reporting', 'days' => 'https://developers.google.com/google-ads/api/docs/reporting/segmentation',
        'campaign' => 'https://developers.google.com/google-ads/api/fields/v26/campaign', 'budget' => 'https://developers.google.com/google-ads/api/fields/v26/campaign_budget', 'ad' => 'https://developers.google.com/google-ads/api/fields/v26/ad_group_ad', 'accounts' => 'https://developers.google.com/google-ads/api/docs/account-management/get-account-hierarchy',
    ]],
    'settings' => [['key' => 'account', 'names' => ['en' => 'Customer ID', 'ar' => 'رقم العميل (Customer ID)'], 'says' => ['en' => 'Ten digits without strokes, shown at the top of Google Ads. That of the manager account, if you have one: the accounts below it are found by themselves.', 'ar' => 'عشرة أرقام دون شرطات، وتظهر أعلى صفحة إعلانات جوجل. إن كان لديك حساب إداري فأدخل رقمه، وستُعرف الحسابات التابعة له تلقائياً.'], 'example' => '5550001234', 'pattern' => '/^\d{10}$/']],
    'hosts' => ['googleads.googleapis.com', 'oauth2.googleapis.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'email', 'names' => ['en' => 'client_email of the service account', 'ar' => 'client_email لحساب الخدمة']],
            ['key' => 'private_key', 'names' => ['en' => 'private_key of the service account', 'ar' => 'private_key لحساب الخدمة']],
        ],
        'reads' => ['https://www.googleapis.com/auth/adwords'],
        'wide' => ['en' => 'Google knows one right for all of Google Ads. What it may do is decided by the access level you give the service account in Google Ads: choose Read only. Nothing is written from here.', 'ar' => 'لدى جوجل صلاحية واحدة لكل إعلانات جوجل، وما يُسمح به يحدده مستوى الوصول الذي تمنحه لحساب الخدمة في إعلانات جوجل: اختر القراءة فقط. لا نكتب شيئاً من هنا.'],
        'assertion' => ['kind' => 'jwt_rs256', 'claims' => ['iss' => '{secret:email}', 'scope' => 'https://www.googleapis.com/auth/adwords', 'aud' => 'https://oauth2.googleapis.com/token'], 'key' => 'private_key'],
        'ask' => ['host' => 'oauth2.googleapis.com', 'path' => '/token', 'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => '{assertion}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'ends' => null,
        'how' => [
            'en' => 'In the Google Cloud console make a project, enable the Google Ads API in it and apply for Explorer access on its overview page: without it only test accounts answer. Make a service account in the same project and a key for it as JSON. In Google Ads open Admin, Access and security, Users, add the address of the service account and choose Read only. A second administrator may have to approve it. Copy client_email and private_key from the JSON file into the fields, then keep the file in a safe place or delete it.',
            'ar' => 'أنشئ مشروعاً في Google Cloud وفعّل فيه Google Ads API، ثم اطلب مستوى Explorer من صفحة نظرته العامة، فمن دونه لا تجيب إلا حسابات الاختبار. أنشئ في المشروع نفسه حساب خدمة ومفتاحاً له بصيغة JSON. في إعلانات جوجل افتح المشرف ثم الوصول والأمان ثم المستخدمون، وأضف عنوان حساب الخدمة واختر القراءة فقط. وقد يلزم أن يوافق مشرف ثانٍ. انسخ client_email وprivate_key من ملف JSON إلى الحقول، ثم احفظ الملف في مكان آمن أو احذفه.',
        ],
    ],
    'probe' => [...array_diff_key($ask('SELECT customer.id, customer.descriptive_name FROM customer', '/v26/customers/{account}/googleAds:search'), ['size' => 1]), 'body' => ['query' => 'SELECT customer.id, customer.descriptive_name FROM customer'], 'must' => ['results[0].customer.id'], 'name' => 'results[0].customer.descriptiveName'],
    'sources' => ['kind' => 'ad_account', 'is_one_everywhere' => true, 'list' => [
        'ask' => $ask('SELECT customer_client.id, customer_client.descriptive_name, customer_client.currency_code, customer_client.time_zone FROM customer_client WHERE customer_client.manager = FALSE AND customer_client.test_account = FALSE', '/v26/customers/{account}/googleAds:search'),
        ...$pages, 'key' => 'customerClient.id', 'name' => 'customerClient.descriptiveName', 'currency' => 'customerClient.currencyCode', 'zone' => 'customerClient.timeZone',
    ]],
    // With Explorer access, in any 24 hours. A page counts as one.
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After', 'a_day' => 2_880],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.status', 'words' => [
        'UNAUTHENTICATED' => 'authority_ended', 'PERMISSION_DENIED' => 'not_allowed', 'RESOURCE_EXHAUSTED' => 'too_fast', 'INVALID_ARGUMENT' => 'bad_question', 'NOT_FOUND' => 'gone', 'INTERNAL' => 'their_fault', 'UNAVAILABLE' => 'their_fault', 'DEADLINE_EXCEEDED' => 'their_fault',
    ]]]],
    'datasets' => [
        'ad_days' => [
            'ask' => $ask("SELECT campaign.id, customer.currency_code, segments.date, metrics.cost_micros, metrics.impressions, metrics.clicks FROM campaign WHERE segments.date BETWEEN '{since}' AND '{until}'"), ...$pages,
            'by' => ['kind' => 'day', 'overlap_days' => 31], 'days' => ['back' => 1_100, 'at_once' => 45], 'every_minutes' => ['least' => 60, 'usual' => 360],
            'beside' => ['claims' => [
                ...$ask("SELECT campaign.id, segments.date, segments.conversion_action_category, metrics.conversions, metrics.conversions_value FROM campaign WHERE segments.date BETWEEN '{since}' AND '{until}'"),
                ...$pages, 'on' => ['segments.date' => 'segments.date', 'campaign.id' => 'campaign.id'],
            ]],
            'map' => [
                'key' => ['join' => ['segments.date', 'campaign.id']], 'on_day' => 'segments.date', 'campaign_key' => 'campaign.id', 'currency' => 'customer.currencyCode',
                'spend' => ['metrics.costMicros', 'money:micro'], 'shown' => 'metrics.impressions', 'clicks' => 'metrics.clicks', 'is_final' => ['segments.date', 'older_than' => 30],
            ],
            'with' => ['ad_claims' => ['rows' => '@claims', 'map' => [
                'key' => 'segments.conversionActionCategory', 'number' => 'metrics.conversions', 'value' => ['metrics.conversionsValue', 'money'],
                'action' => ['segments.conversionActionCategory', 'one_of' => [
                    'PURCHASE' => 'purchase', 'ADD_TO_CART' => 'cart', 'BEGIN_CHECKOUT' => 'checkout', 'SIGNUP' => 'signup', 'DOWNLOAD' => 'install',
                    ...array_fill_keys(['SUBMIT_LEAD_FORM', 'CONTACT', 'PHONE_CALL_LEAD', 'MESSAGE_LEAD', 'IMPORTED_LEAD', 'REQUEST_QUOTE', 'BOOK_APPOINTMENT'], 'lead'),
                    // A later step of a lead that is counted already, and what is no action of a customer in the shop.
                    ...array_fill_keys(['QUALIFIED_LEAD', 'CONVERTED_LEAD', 'STORE_SALE', 'STORE_VISIT', 'SUBSCRIBE_PAID', 'DEFAULT', 'ENGAGEMENT', 'GET_DIRECTIONS', 'IN_APP_AD_REVENUE', 'OUTBOUND_CLICK', 'PAGE_VIEW', 'YOUTUBE_FOLLOW_ON_VIEWS', 'UNKNOWN', 'UNSPECIFIED'], 'other'),
                ], 'else' => 'other'],
            ]]],
            'gaps' => [
                'ad_key' => 'Told by campaign: one that runs on all of Google has no single advertisement whose days could be asked for.', 'reached' => 'Google gives it only for some kinds of campaigns.',
                'window' => 'Each conversion has a window and a model of its own, set in Google Ads. The question cannot name them, so they are told as not known.',
                'ad_claims' => 'Only conversions that Google Ads is set to count as primary, on the day of the click. Purchases seen and not clicked are not among them.', 'is_final' => 'Thirty days, the usual window. A conversion whose window was set longer can still be added up to 90 days after the click.',
            ],
        ],
        'campaigns' => [
            'ask' => $ask('SELECT campaign.id, campaign.name, campaign.primary_status, campaign.advertising_channel_type, campaign.bidding_strategy_type, campaign.bidding_strategy_system_status, campaign.start_date_time, campaign.end_date_time, customer.currency_code, campaign_budget.amount_micros, campaign_budget.total_amount_micros, campaign_budget.period, campaign_budget.explicitly_shared FROM campaign'), ...$pages,
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'whole' => true, 'shape' => 'google_ads',
            'map' => [
                'key' => 'campaign.id', 'level' => ['is' => 'campaign'], 'name' => 'campaign.name', 'state' => $state('campaign.primaryStatus'), 'said_state' => 'campaign.primaryStatus', 'purpose' => 'campaign.advertisingChannelType',
                'kind' => ['campaign.advertisingChannelType', 'one_of' => ['SEARCH' => 'search', 'SHOPPING' => 'shopping', 'DISPLAY' => 'display', 'VIDEO' => 'video', 'MULTI_CHANNEL' => 'app', ...array_fill_keys(['PERFORMANCE_MAX', 'DEMAND_GEN', 'SMART', 'HOTEL', 'TRAVEL', 'LOCAL', 'LOCAL_SERVICES'], 'other')], 'else' => 'other'],
                'starts_on' => ['campaign.startDateTime', 'moment'], 'ends_on' => ['campaign.endDateTime', 'moment'], 'currency' => 'customer.currencyCode', 'budget_day' => ['@budget_day', 'money:micro'], 'budget_all' => ['@budget_all', 'money:micro'], 'bidding' => 'campaign.biddingStrategyType',
                'learning' => ['campaign.biddingStrategySystemStatus', 'one_of' => [
                    'ENABLED' => 'done', ...array_fill_keys(['LEARNING_NEW', 'LEARNING_SETTING_CHANGE', 'LEARNING_BUDGET_CHANGE', 'LEARNING_COMPOSITION_CHANGE', 'LEARNING_CONVERSION_TYPE_CHANGE', 'LEARNING_CONVERSION_SETTING_CHANGE', 'MULTIPLE_LEARNING'], 'learning'),
                    ...array_fill_keys(['LIMITED_BY_CPC_BID_CEILING', 'LIMITED_BY_CPC_BID_FLOOR', 'LIMITED_BY_DATA', 'LIMITED_BY_BUDGET', 'LIMITED_BY_LOW_PRIORITY_SPEND', 'LIMITED_BY_LOW_QUALITY', 'LIMITED_BY_INVENTORY', 'MULTIPLE_LIMITED'], 'limited'),
                    ...array_fill_keys(['MISCONFIGURED_ZERO_ELIGIBILITY', 'MISCONFIGURED_CONVERSION_TYPES', 'MISCONFIGURED_CONVERSION_SETTINGS', 'MISCONFIGURED_SHARED_BUDGET', 'MISCONFIGURED_STRATEGY_TYPE', 'MULTIPLE_MISCONFIGURED', 'MULTIPLE', 'PAUSED', 'UNAVAILABLE', 'UNKNOWN', 'UNSPECIFIED'], 'unknown'),
                ]],
            ],
            'parts' => [
                'sets' => ['ask' => $ask("SELECT campaign.id, ad_group.id, ad_group.name, ad_group.primary_status, ad_group.type FROM ad_group WHERE ad_group.status != 'REMOVED'"), 'map' => [
                    'key' => $set, 'level' => ['is' => 'set'], 'parent_key' => 'campaign.id', 'campaign_key' => 'campaign.id', 'name' => 'adGroup.name', 'state' => $state('adGroup.primaryStatus'), 'said_state' => 'adGroup.primaryStatus', 'purpose' => 'adGroup.type',
                ]],
                'ads' => ['ask' => $ask("SELECT campaign.id, ad_group.id, ad_group_ad.ad.id, ad_group_ad.ad.name, ad_group_ad.primary_status FROM ad_group_ad WHERE ad_group_ad.status != 'REMOVED'"), 'map' => [
                    'key' => $ad, 'level' => ['is' => 'ad'], 'parent_key' => $set, 'campaign_key' => 'campaign.id', 'name' => 'adGroupAd.ad.name', 'state' => $state('adGroupAd.primaryStatus'), 'said_state' => 'adGroupAd.primaryStatus', 'creative_key' => $ad,
                ]],
            ],
            'gaps' => ['budget_day' => 'A budget that several campaigns share is left out: it is that of none of them alone.', 'countries' => 'Not asked for.', 'audience' => 'Not asked for: the names of lists may name people.'],
        ],
        'creatives' => [
            'ask' => $ask("SELECT campaign.id, ad_group.id, ad_group_ad.ad.id, ad_group_ad.ad.type, ad_group_ad.ad.final_urls, ad_group_ad.ad.responsive_search_ad.headlines, ad_group_ad.ad.responsive_display_ad.headlines, ad_group_ad.ad.demand_gen_multi_asset_ad.headlines FROM ad_group_ad WHERE ad_group_ad.status != 'REMOVED'"), ...$pages,
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'whole' => true, 'shape' => 'google_ads',
            'map' => [
                'key' => $ad, 'ad_key' => $ad, 'campaign_key' => 'campaign.id', 'headline' => '@headline', 'landing_path' => '@path',
                'format' => ['adGroupAd.ad.type', 'one_of' => [
                    ...array_fill_keys(['RESPONSIVE_SEARCH_AD', 'EXPANDED_TEXT_AD', 'EXPANDED_DYNAMIC_SEARCH_AD', 'TEXT_AD', 'CALL_AD'], 'words'), 'IMAGE_AD' => 'image', 'DEMAND_GEN_CAROUSEL_AD' => 'carousel',
                    ...array_fill_keys(['SHOPPING_PRODUCT_AD', 'SHOPPING_SMART_AD', 'SHOPPING_COMPARISON_LISTING_AD', 'DEMAND_GEN_PRODUCT_AD'], 'collection'),
                    ...array_fill_keys(['VIDEO_AD', 'VIDEO_BUMPER_AD', 'VIDEO_NON_SKIPPABLE_IN_STREAM_AD', 'VIDEO_RESPONSIVE_AD', 'VIDEO_TRUEVIEW_IN_STREAM_AD', 'IN_FEED_VIDEO_AD', 'DEMAND_GEN_VIDEO_RESPONSIVE_AD'], 'video'),
                ], 'else' => 'other'],
            ],
            'gaps' => ['language' => 'Not told.', 'seconds' => 'Not told with it.', 'headline' => 'The first of several: Google chooses among them for each who sees it.', 'format' => 'What Google puts together out of several parts is "other".'],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['Without Explorer access of the project only test accounts answer.', 'Conversions are added for up to 30 days and longer where the window was set so; the last 31 days are read again each time.', 'Days are told by campaign and not by advertisement.', 'What was spent is not the bill of Google.'],
        'ar' => ['من دون مستوى Explorer للمشروع لا تجيب إلا حسابات الاختبار.', 'تُضاف التحويلات حتى 30 يوماً، وأطول إن ضُبطت المدة كذلك، فتُقرأ آخر 31 يوماً من جديد في كل مرة.', 'تُذكر الأيام لكل حملة لا لكل إعلان.', 'الإنفاق المذكور ليس فاتورة جوجل.'],
    ],
];
