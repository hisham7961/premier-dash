<?php

declare(strict_types=1);

/** Snapchat Ads. Days are told by campaign: a day of an advertisement does not say which campaign it belongs to. */
$ask = static fn (string $what): array => ['path' => '/v1/adaccounts/{source}/'.$what, 'query' => ['limit' => '{size}'], 'size' => 200];
$pages = ['kind' => 'address', 'next' => 'paging.next_link', 'words' => ['cursor']];
$state = ['@said', 'one_of' => [
    'VALID' => 'on', 'PAUSED' => 'paused', 'INVALID_END_TIME' => 'ended', 'INVALID_EFFECTIVE_END_TIME' => 'ended', 'INVALID_NOT_APPROVED_REVIEW_STATUS' => 'refused',
], 'else' => 'unknown'];
$token = ['client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}'];

return [
    'key' => 'snapchat_ads', 'version' => 1, 'names' => ['en' => 'Snapchat Ads', 'ar' => 'إعلانات سناب شات'], 'area' => 'marketing',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => [
        'rights' => 'https://developers.snap.com/marketing-api/Ads-API/authentication', 'numbers' => 'https://developers.snap.com/marketing-api/Ads-API/measurement', 'accounts' => 'https://developers.snap.com/marketing-api/Ads-API/organizations', 'pages' => 'https://developers.snap.com/marketing-api/Ads-API/api-patterns', 'limits' => 'https://developers.snap.com/marketing-api/Ads-API/rate-limits',
        'campaigns' => 'https://developers.snap.com/marketing-api/Ads-API/campaigns', 'squads' => 'https://developers.snap.com/marketing-api/Ads-API/ad-squads', 'ads' => 'https://developers.snap.com/marketing-api/Ads-API/ads', 'creatives' => 'https://developers.snap.com/marketing-api/Ads-API/creatives', 'state' => 'https://developers.snap.com/marketing-api/Ads-API/delivery-status',
    ]],
    'settings' => [],
    'hosts' => ['adsapi.snapchat.com', 'accounts.snapchat.com'],
    'auth' => [
        'kind' => 'refresh',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'Client ID of the application', 'ar' => 'معرّف التطبيق (Client ID)']],
            ['key' => 'client_secret', 'names' => ['en' => 'Client secret of the application', 'ar' => 'المفتاح السري للتطبيق (Client Secret)']],
            ['key' => 'lasting', 'names' => ['en' => 'Refresh token', 'ar' => 'رمز التحديث (Refresh Token)'], 'says' => ['en' => 'Comes by itself once reading was allowed at Snapchat.', 'ar' => 'يصل تلقائياً بعد الموافقة على القراءة لدى سناب شات.']],
        ],
        'reads' => ['snapchat-marketing-api'], 'refuses' => ['snapchat-offline-conversions-api'],
        'wide' => ['en' => 'Snapchat knows one right for all of its advertising. It reaches as far as the user who allows it, so let a user with the role Reports of the ad account do it. Nothing is written from here.', 'ar' => 'لدى سناب شات صلاحية واحدة لكل ما يخص الإعلانات، وحدودها حدود المستخدم الذي يمنحها. لذا دع مستخدماً دوره «التقارير» في الحساب الإعلاني يمنحها. لا نكتب شيئاً من هنا.'],
        'ask' => ['host' => 'accounts.snapchat.com', 'path' => '/login/oauth2/access_token', 'body' => ['grant_type' => 'refresh_token', 'refresh_token' => '{secret:lasting}', ...$token]],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in', 'lasting' => 'refresh_token', 'scopes' => 'scope'],
        'rotates' => 'lasting',
        'consent' => [
            'address' => 'https://accounts.snapchat.com/login/oauth2/authorize', 'client' => 'client_id',
            'ask' => ['host' => 'accounts.snapchat.com', 'path' => '/login/oauth2/access_token', 'body' => ['grant_type' => 'authorization_code', 'code' => '{code}', 'redirect_uri' => '{back}', ...$token]],
            'gives' => ['lasting' => 'refresh_token', 'token' => 'access_token', 'lasts' => 'expires_in'],
        ],
        'ends' => null,
        'how' => [
            'en' => 'In Snapchat Ads Manager open Business Details as an administrator of the organisation and create an OAuth application under OAuth Apps. Enter the address of return shown here as its redirect URI. The client secret is shown only once: copy both into the fields at once. Then a user with the role Reports of the ad account allows the reading.',
            'ar' => 'في مدير إعلانات سناب شات افتح تفاصيل النشاط التجاري بصفتك مشرفاً على المنظمة، وأنشئ تطبيقاً من قسم OAuth Apps. أدخل عنوان العودة الظاهر هنا في خانة Redirect URI. يظهر المفتاح السري مرة واحدة فقط، فانسخ المعرّف والمفتاح إلى الحقول فوراً. بعد ذلك يوافق على القراءة مستخدم دوره «التقارير» في الحساب الإعلاني.',
        ],
    ],
    'probe' => ['path' => '/v1/me/organizations', 'must' => ['organizations'], 'name' => 'organizations[0].organization.name'],
    'sources' => ['kind' => 'ad_account', 'is_one_everywhere' => true, 'list' => [
        'ask' => ['path' => '/v1/me/organizations', 'query' => ['with_ad_accounts' => 'true']], 'must' => ['organizations'],
        'rows' => 'organizations[*].organization.ad_accounts', 'key' => 'id', 'name' => 'name', 'currency' => 'currency', 'zone' => 'timezone',
    ]],
    // 20 a second for the application, 10 for each access token.
    'limits' => ['every_ms' => 150, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'request_status', 'in' => ['ERROR', 'FAILED'], 'is' => 'error_inside', 'says' => 'error_code', 'words' => ['E9001' => 'bad_question']]]],
    'datasets' => [
        'ad_days' => [
            'ask' => ['path' => '/v1/adaccounts/{source}/stats', 'size' => 200, 'query' => [
                'granularity' => 'DAY', 'breakdown' => 'campaign', 'start_time' => '{since}', 'end_time' => '{until}', 'limit' => '{size}', 'omit_empty' => 'true',
                'action_report_time' => 'conversion', 'swipe_up_attribution_window' => '7_DAY', 'view_attribution_window' => 'none',
                'fields' => 'impressions,swipes,spend,video_views,conversion_purchases,conversion_purchases_value,conversion_start_checkout,conversion_start_checkout_value,conversion_add_cart,conversion_add_cart_value,conversion_sign_ups,conversion_sign_ups_value',
            ]],
            'pages' => $pages, 'must' => ['timeseries_stats[0].timeseries_stat.breakdown_stats.campaign'], 'rows' => 'timeseries_stats[*].timeseries_stat.breakdown_stats.campaign[*].timeseries',
            'by' => ['kind' => 'day', 'overlap_days' => 9, 'as' => 'Y-m-d\TH:i:s.000P', 'until' => 'after'], 'days' => ['back' => 1_100, 'at_once' => 30], 'every_minutes' => ['least' => 60, 'usual' => 360], 'keeps' => true,
            'map' => [
                'key' => ['join' => ['start_time', '^.id']], 'on_day' => ['start_time', 'moment'], 'campaign_key' => '^.id', 'currency' => ['source'],
                'spend' => ['stats.spend', 'money:micro'], 'shown' => 'stats.impressions', 'clicks' => 'stats.swipes', 'link_clicks' => 'stats.swipes', 'views' => 'stats.video_views', 'is_final' => ['start_time', 'older_than' => 8],
            ],
            'with' => ['ad_claims' => ['each' => array_map(
                static fn (string $action, string $place): array => ['key' => ['is' => $action], 'action' => ['is' => $action], 'window' => ['is' => '7d_click'], 'is_counted' => ['is' => true], 'number' => 'stats.'.$place, 'value' => ['stats.'.$place.'_value', 'money:micro'], 'currency' => ['source']],
                ['purchase', 'checkout', 'cart', 'signup'], ['conversion_purchases', 'conversion_start_checkout', 'conversion_add_cart', 'conversion_sign_ups'],
            )]],
            'gaps' => [
                'spend' => 'Snapchat does not say whether days of a deleted campaign are still told. A day once read stays.', 'ad_key' => 'A day of an advertisement does not say which campaign it belongs to, so days are told by campaign.', 'reached' => 'Not asked for: reach of several days cannot be added.',
                'ad_claims' => 'Those who swiped in the seven days before. The Ads Manager usually shows 28 days and those who only saw it as well, so its numbers are higher.',
                'is_final' => 'Spend is final 48 hours after the day; what was brought is told on the day it happened and is taken as final after eight days.',
            ],
        ],
        'campaigns' => [
            'ask' => $ask('campaigns'), 'pages' => $pages, 'must' => ['campaigns'], 'rows' => 'campaigns', 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'whole' => true, 'shape' => 'snapchat_ads',
            'map' => [
                'key' => 'campaign.id', 'level' => ['is' => 'campaign'], 'name' => 'campaign.name', 'state' => $state, 'said_state' => '@said', 'purpose' => ['first_of' => ['campaign.objective_v2_properties.objective_v2_type', 'campaign.objective']], 'kind' => ['is' => 'social'],
                'starts_on' => ['campaign.start_time', 'moment'], 'ends_on' => ['campaign.end_time', 'moment'], 'currency' => ['source'], 'budget_day' => ['campaign.daily_budget_micro', 'money:micro'], 'budget_all' => ['campaign.lifetime_spend_cap_micro', 'money:micro'],
            ],
            'parts' => [
                'sets' => ['ask' => $ask('adsquads'), 'must' => ['adsquads'], 'rows' => 'adsquads', 'shape' => 'snapchat_ads', 'map' => [
                    'key' => 'adsquad.id', 'level' => ['is' => 'set'], 'parent_key' => 'adsquad.campaign_id', 'campaign_key' => 'adsquad.campaign_id', 'name' => 'adsquad.name', 'state' => $state, 'said_state' => '@said', 'purpose' => 'adsquad.optimization_goal', 'kind' => ['is' => 'social'], 'bidding' => 'adsquad.bid_strategy',
                    'starts_on' => ['adsquad.start_time', 'moment'], 'ends_on' => ['adsquad.end_time', 'moment'], 'currency' => ['source'], 'budget_day' => ['adsquad.daily_budget_micro', 'money:micro'], 'budget_all' => ['adsquad.lifetime_budget_micro', 'money:micro'],
                ]],
                'ads' => ['ask' => $ask('ads'), 'must' => ['ads'], 'rows' => 'ads', 'shape' => 'snapchat_ads', 'map' => [
                    'key' => 'ad.id', 'level' => ['is' => 'ad'], 'parent_key' => 'ad.ad_squad_id', 'name' => 'ad.name', 'state' => $state, 'said_state' => '@said', 'purpose' => 'ad.type', 'kind' => ['is' => 'social'], 'creative_key' => 'ad.creative_id',
                ]],
            ],
            'gaps' => ['learning' => 'Not told.', 'countries' => 'Stands in the targeting, which is not taken: it may name audiences.', 'campaign_key' => 'An advertisement tells its squad, and the squad its campaign.'],
        ],
        'creatives' => [
            'ask' => $ask('creatives'), 'pages' => $pages, 'must' => ['creatives'], 'rows' => 'creatives', 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'whole' => true, 'shape' => 'snapchat_ads',
            'map' => ['key' => 'creative.id', 'format' => ['creative.type', 'one_of' => ['COLLECTION' => 'collection'], 'else' => 'other'], 'headline' => 'creative.headline', 'landing_path' => '@path'],
            'gaps' => ['format' => 'Whether it is a picture or a film stands with the medium, which is not asked for.', 'language' => 'Not told.', 'seconds' => 'Stands with the medium.'],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['Days are told by campaign and not by advertisement.', 'What was brought counts swipes of the last seven days only. The Ads Manager usually shows more.', 'Whether an advertisement is a picture or a film is not known.'],
        'ar' => ['تُذكر الأيام لكل حملة لا لكل إعلان.', 'لا تُحسب النتائج إلا لمن سحب الإعلان خلال سبعة أيام، ومدير الإعلانات يعرض عادة أكثر من ذلك.', 'لا يُعرف إن كان الإعلان صورة أم فيديو.'],
    ],
];
