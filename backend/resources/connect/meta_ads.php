<?php

declare(strict_types=1);

/**
 * Meta Ads: Facebook and Instagram. Days are those of the advertising account and are asked for each advertisement, in
 * the two windows named here. Purchases of the shop's page, of its app and on Meta itself are three kinds that share
 * none; the sums Meta makes of them are not asked for, or one purchase would stand there twice.
 */
$version = '/v26.0';
// Every state there is in this version. Whoever names none is told nothing of what was archived or deleted.
$states = ['ACTIVE', 'PAUSED', 'DELETED', 'PENDING_REVIEW', 'DISAPPROVED', 'PREAPPROVED', 'PENDING_BILLING_INFO', 'CAMPAIGN_PAUSED', 'ARCHIVED', 'ADSET_PAUSED', 'IN_PROCESS', 'WITH_ISSUES'];
$list = static fn (string $what, string $fields, int $size = 100, ?array $in = null): array => [
    'ask' => ['path' => "{$version}/act_{source}/{$what}", 'query' => ['fields' => $fields, ...($in === null ? [] : ['effective_status' => json_encode($in)]), 'limit' => '{size}', 'after' => '{cursor}'], 'size' => $size],
    'pages' => ['kind' => 'cursor', 'param' => 'after', 'next' => 'paging.cursors.after'], 'rows' => 'data',
];
// A list refuses the question that names what was deleted: that is gone there, and gone here.
$listed = array_values(array_diff($states, ['DELETED']));
$state = ['effective_status', 'one_of' => [
    'ACTIVE' => 'on', 'PAUSED' => 'paused', 'CAMPAIGN_PAUSED' => 'paused', 'ADSET_PAUSED' => 'paused', 'ARCHIVED' => 'ended', 'DELETED' => 'ended', 'DISAPPROVED' => 'refused',
    'PENDING_REVIEW' => 'unknown', 'PREAPPROVED' => 'unknown', 'PENDING_BILLING_INFO' => 'unknown', 'IN_PROCESS' => 'unknown', 'WITH_ISSUES' => 'unknown',
]];
// Meta counts budgets in hundredths or in whole units by a list of its own, which is not that of ISO 4217.
$budget = static fn (string $place): array => [$place, 'money:minor', 'places' => ['BHD' => 2, 'JOD' => 2, 'COP' => 0, 'CRC' => 0, 'HUF' => 0, 'IDR' => 0, 'TWD' => 0]];
$claim = static fn (string $ours, string $theirs, string $window): array => [
    'key' => ['is' => "{$theirs}.{$window}"], 'action' => ['is' => $ours], 'window' => ['is' => $window], 'is_counted' => ['is' => $window === '7d_click'], 'number' => "actions[action_type={$theirs}].\"{$window}\"",
    ...($ours === 'purchase' ? ['value' => ["action_values[action_type={$theirs}].\"{$window}\"", 'money']] : []),
];
$claims = [];

// Figures are made of who clicked. Who only saw it stands beside that, and is never added.
foreach (['7d_click', '1d_view'] as $window) {
    foreach ([
        'offsite_conversion.fb_pixel_purchase' => 'purchase', 'app_custom_event.fb_mobile_purchase' => 'purchase', 'onsite_conversion.purchase' => 'purchase', 'lead' => 'lead',
        'offsite_conversion.fb_pixel_add_to_cart' => 'cart', 'app_custom_event.fb_mobile_add_to_cart' => 'cart', 'offsite_conversion.fb_pixel_initiate_checkout' => 'checkout', 'app_custom_event.fb_mobile_initiated_checkout' => 'checkout',
        'offsite_conversion.fb_pixel_complete_registration' => 'signup', 'app_custom_event.fb_mobile_complete_registration' => 'signup', 'mobile_app_install' => 'install',
    ] as $theirs => $ours) {
        $claims[] = $claim($ours, $theirs, $window);
    }
}

return [
    'key' => 'meta_ads', 'version' => 1, 'names' => ['en' => 'Meta Ads', 'ar' => 'إعلانات ميتا'], 'area' => 'marketing',
    'api' => ['version' => 'v26.0', 'read_on' => '2026-12-26', 'documents' => [
        'insights' => 'https://developers.facebook.com/docs/marketing-api/reference/ad-account/insights/', 'limits' => 'https://developers.facebook.com/docs/marketing-api/insights/best-practices', 'actions' => 'https://developers.facebook.com/docs/marketing-api/reference/ads-action-stats/',
        'campaigns' => 'https://developers.facebook.com/docs/marketing-api/reference/ad-campaign-group/', 'sets' => 'https://developers.facebook.com/docs/marketing-api/reference/ad-campaign/', 'ads' => 'https://developers.facebook.com/docs/marketing-api/reference/adgroup', 'creatives' => 'https://developers.facebook.com/docs/marketing-api/reference/ad-creative',
        'currencies' => 'https://developers.facebook.com/docs/marketing-api/currencies', 'rights' => 'https://developers.facebook.com/docs/marketing-api/get-started/authorization', 'system_users' => 'https://developers.facebook.com/docs/marketing-api/get-started/authentication',
        'permissions' => 'https://developers.facebook.com/docs/graph-api/reference/user/permissions/', 'pages' => 'https://developers.facebook.com/docs/graph-api/results', 'errors' => 'https://developers.facebook.com/docs/graph-api/guides/error-handling', 'states' => 'https://developers.facebook.com/docs/marketing-api/best-practices/storing_adobjects', 'rates' => 'https://developers.facebook.com/docs/graph-api/overview/rate-limiting', 'versions' => 'https://developers.facebook.com/docs/graph-api/changelog/versions',
    ]],
    'hosts' => ['graph.facebook.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Access token of the system user', 'ar' => 'رمز وصول مستخدم النظام'], 'says' => ['en' => 'Made for a system user, with ads_read alone.', 'ar' => 'يُنشأ لمستخدم النظام وبصلاحية ads_read وحدها.']]],
        'reads' => ['ads_read'], 'refuses' => ['ads_management', 'business_management', 'pages_manage_*', 'catalog_management'],
        'granted' => ['path' => "{$version}/me/permissions", 'rows' => 'data', 'field' => 'permission'],
        'ends' => null,
        'how' => [
            'en' => 'Your business needs an app of its own at Meta for Developers with the Marketing API added to it. In Meta Business Suite, open the settings of the business, Users, System users, and add one as an employee and not as an administrator. Give it your advertising accounts with the right to view their performance and nothing more. Then generate a token for your app and tick ads_read, and nothing else. For your own accounts no review by Meta is needed; until Meta raises the app to full access it answers fewer questions an hour. If your business has to use tokens that expire, make a new one every 60 days and enter it here.',
            'ar' => 'تحتاج شركتك إلى تطبيق خاص بها في Meta for Developers مضافاً إليه Marketing API. من إعدادات النشاط التجاري في Meta Business Suite افتح المستخدمون ثم مستخدمو النظام، وأضف مستخدماً بدور موظف لا مسؤول. امنحه حساباتك الإعلانية بصلاحية عرض الأداء فقط. ثم أنشئ رمزاً لتطبيقك وحدّد ads_read ولا شيء غيرها. لا تحتاج حساباتك أنت إلى مراجعة من ميتا، لكنها تجيب عن أسئلة أقل في الساعة إلى أن ترفع مستوى التطبيق. وإن كانت شركتك ملزمة برموز تنتهي، فأنشئ رمزاً جديداً كل 60 يوماً وأدخله هنا.',
        ],
    ],
    'probe' => ['path' => "{$version}/me", 'query' => ['fields' => 'id,name'], 'must' => ['id'], 'name' => 'name'],
    'sources' => ['kind' => 'ad_account', 'is_one_everywhere' => true, 'list' => [
        'ask' => ['path' => "{$version}/me/adaccounts", 'query' => ['fields' => 'account_id,name,currency,timezone_name', 'limit' => '{size}', 'after' => '{cursor}'], 'size' => 100],
        'pages' => ['kind' => 'cursor', 'param' => 'after', 'next' => 'paging.cursors.after'], 'rows' => 'data', 'key' => 'account_id', 'name' => 'name', 'currency' => 'currency', 'zone' => 'timezone_name',
    ]],
    'limits' => ['every_ms' => 1_000, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.code', 'words' => [
        102 => 'authority_ended', 190 => 'authority_ended', 3 => 'not_allowed', 10 => 'not_allowed', 4 => 'too_fast', 17 => 'too_fast', 341 => 'too_fast', 613 => 'too_fast', 32 => 'too_fast', 1 => 'their_fault', 2 => 'their_fault',
        100 => 'bad_question', 105 => 'bad_question', 2500 => 'bad_question', 2635 => 'bad_question', 2642 => 'bad_question', 3001 => 'bad_question', 3018 => 'bad_question',
        // Each of its interfaces has a limit of its own for one business, with a number of its own.
    ] + array_fill(200, 100, 'not_allowed') + array_fill(80_000, 15, 'too_fast')]]],
    'datasets' => [
        'ad_days' => [
            'ask' => ['path' => "{$version}/act_{source}/insights", 'query' => [
                'level' => 'ad', 'time_increment' => 1, 'time_range' => '{"since":"{since}","until":"{until}"}', 'action_attribution_windows' => '["7d_click","1d_view"]',
                'filtering' => json_encode([['field' => 'ad.effective_status', 'operator' => 'IN', 'value' => $states]]),
                'fields' => 'campaign_id,adset_id,ad_id,account_currency,date_start,spend,impressions,clicks,inline_link_clicks,reach,actions,action_values', 'limit' => '{size}', 'after' => '{cursor}',
            ], 'size' => 200],
            'pages' => ['kind' => 'cursor', 'param' => 'after', 'next' => 'paging.cursors.after'], 'rows' => 'data',
            // It counts anew for up to 28 days, and hands out 37 months.
            'by' => ['kind' => 'day', 'overlap_days' => 29], 'days' => ['back' => 1_100, 'at_once' => 7], 'every_minutes' => ['least' => 60, 'usual' => 360], 'keeps' => true,
            'map' => [
                'key' => ['join' => ['date_start', 'ad_id']], 'on_day' => 'date_start', 'campaign_key' => 'campaign_id', 'set_key' => 'adset_id', 'ad_key' => 'ad_id', 'currency' => 'account_currency',
                'spend' => ['spend', 'money'], 'shown' => 'impressions', 'clicks' => 'clicks', 'link_clicks' => 'inline_link_clicks', 'reached' => 'reach', 'views' => 'actions[action_type=video_view].value', 'is_final' => ['date_start', 'older_than' => 28],
            ],
            'with' => ['ad_claims' => ['each' => $claims]],
            'gaps' => [
                'reached' => 'People reached on one day by one advertisement. It cannot be added over days or advertisements: the same people are among them.',
                'spend' => 'What was deleted is asked for by name, and Meta says both that it tells of it and that it does not. A day once read stays; what was deleted before the first reading may be missing.',
                'views' => 'A view is one of three seconds.', 'ad_claims' => 'Views count for one day and clicks for seven, each by itself. Longer windows are not asked for. Meta says no value for what is not a purchase here.',
            ],
        ],
        'campaigns' => [
            ...$list('campaigns', 'id,name,objective,effective_status,daily_budget,lifetime_budget,bid_strategy,start_time,stop_time', in: $listed),
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'whole' => true,
            'map' => [
                'key' => 'id', 'level' => ['is' => 'campaign'], 'kind' => ['is' => 'social'], 'name' => 'name', 'state' => $state, 'said_state' => 'effective_status', 'purpose' => 'objective', 'bidding' => 'bid_strategy',
                'starts_on' => ['start_time', 'moment'], 'ends_on' => ['stop_time', 'moment'], 'currency' => ['source'], 'budget_day' => $budget('daily_budget'), 'budget_all' => $budget('lifetime_budget'),
            ],
            'parts' => [
                'sets' => [...$list('adsets', 'id,campaign_id,name,effective_status,optimization_goal,daily_budget,lifetime_budget,bid_strategy,start_time,end_time,learning_stage_info', in: $listed), 'map' => [
                    'key' => 'id', 'level' => ['is' => 'set'], 'kind' => ['is' => 'social'], 'parent_key' => 'campaign_id', 'campaign_key' => 'campaign_id', 'name' => 'name', 'state' => $state, 'said_state' => 'effective_status', 'purpose' => 'optimization_goal', 'bidding' => 'bid_strategy',
                    'starts_on' => ['start_time', 'moment'], 'ends_on' => ['end_time', 'moment'], 'currency' => ['source'], 'budget_day' => $budget('daily_budget'), 'budget_all' => $budget('lifetime_budget'),
                    'learning' => ['learning_stage_info.status', 'one_of' => ['LEARNING' => 'learning', 'SUCCESS' => 'done', 'FAIL' => 'limited']],
                ]],
                'ads' => [...$list('ads', 'id,campaign_id,adset_id,name,effective_status,creative', in: $listed), 'map' => [
                    'key' => 'id', 'level' => ['is' => 'ad'], 'kind' => ['is' => 'social'], 'parent_key' => 'adset_id', 'campaign_key' => 'campaign_id', 'name' => 'name', 'state' => $state, 'said_state' => 'effective_status', 'creative_key' => 'creative.id',
                ]],
            ],
            'gaps' => [
                'audience' => 'Not asked for: Meta gives it only together with the names of the lists, and these may name people.', 'countries' => 'Stands in the same answer as the names of the lists, so it is not asked for.',
                'budget_day' => 'Stands either at the campaign or at its sets, wherever it was set. Whoever adds both counts nothing twice.',
            ],
        ],
        'creatives' => [
            ...$list('adcreatives', 'id,title,object_type,object_url,video_id,image_hash,object_story_spec,asset_feed_spec', 50),
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'whole' => true, 'shape' => 'meta_creative',
            'map' => ['key' => 'id', 'format' => ['@format', 'one_of' => ['image' => 'image', 'video' => 'video', 'carousel' => 'carousel', 'other' => 'other']], 'headline' => '@headline', 'landing_path' => '@path'],
            'gaps' => ['ad_key' => 'One may stand in many advertisements: which, each advertisement says.', 'language' => 'Not told.', 'seconds' => 'Not told with it.', 'format' => 'What Meta puts together itself out of several pictures and texts is "other".'],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['Meta does not say whether tax is in what was spent, and it is not its bill.', 'The last 28 days still change; each reading asks for them again.', 'What was spent on advertisements deleted before the first reading may be missing.', 'No reach over several days: the days cannot be added.'],
        'ar' => ['لا تذكر ميتا هل يشمل الإنفاق الضريبة، وهو ليس فاتورتها.', 'تتغير آخر 28 يوماً، فتُقرأ من جديد في كل مرة.', 'قد يغيب ما أُنفق على إعلانات حُذفت قبل أول قراءة.', 'لا يُعرف الوصول لعدة أيام معاً، فأيامه لا تُجمع.'],
    ],
];
