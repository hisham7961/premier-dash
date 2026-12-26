<?php

declare(strict_types=1);

/** An invented advertising platform: a lasting right that is replaced with every exchange, a cursor, a question by POST, amounts in millionths. */
return [
    'key' => 'shape_ads', 'version' => 1, 'names' => ['en' => 'Invented ads', 'ar' => 'إعلانات مُختلقة'],
    'area' => 'marketing',
    'api' => ['version' => 'v9', 'read_on' => '2026-12-26', 'documents' => ['report' => 'https://docs.shape-ads.example/report']],
    'hosts' => ['api.shape-ads.example', 'sign.shape-ads.example'],
    'auth' => [
        'kind' => 'refresh',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'Number of the application', 'ar' => 'رقم التطبيق']],
            ['key' => 'client_secret', 'names' => ['en' => 'Secret of the application', 'ar' => 'سر التطبيق']],
            ['key' => 'lasting', 'names' => ['en' => 'Lasting right', 'ar' => 'الصلاحية الدائمة']],
        ],
        'reads' => ['ads.read'], 'refuses' => ['ads.manage', '*.write'],
        'ask' => ['host' => 'sign.shape-ads.example', 'path' => '/token', 'body' => ['grant_type' => 'refresh_token', 'refresh_token' => '{secret:lasting}', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in', 'lasting' => 'refresh_token', 'scopes' => 'scope'],
        'rotates' => 'lasting',
        'consent' => [
            'address' => 'https://sign.shape-ads.example/authorize', 'client' => 'client_id', 'words' => ['access_type' => 'offline'],
            'ask' => ['host' => 'sign.shape-ads.example', 'path' => '/token', 'body' => ['grant_type' => 'authorization_code', 'code' => '{code}', 'redirect_uri' => '{back}', 'code_verifier' => '{verifier}', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
            'gives' => ['lasting' => 'refresh_token', 'token' => 'access_token', 'lasts' => 'expires_in', 'scopes' => 'scope'],
        ],
        'how' => ['en' => 'Sign in at the platform and allow reading.', 'ar' => 'سجّل الدخول في المنصة واسمح بالقراءة.'],
    ],
    'probe' => ['path' => '/v9/me', 'must' => ['id'], 'name' => 'name'],
    'sources' => ['kind' => 'ad_account', 'list' => ['ask' => ['path' => '/v9/accounts', 'query' => ['after' => '{cursor}']], 'pages' => ['kind' => 'cursor', 'next' => 'paging.after'], 'rows' => 'data', 'key' => 'id', 'name' => 'name', 'currency' => 'currency', 'zone' => 'zone']],
    'limits' => ['every_ms' => 0, 'again_after' => 'Retry-After', 'a_day' => 1_000],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.code', 'words' => [190 => 'authority_ended', 17 => 'too_fast']]]],
    'datasets' => [
        'ad_days' => [
            'ask' => [
                'method' => 'POST', 'path' => '/v9/accounts/{source}/report', 'reading' => 'It counts days that are over and changes nothing: https://docs.shape-ads.example/report',
                'body' => ['from' => '{since}', 'to' => '{until}', 'level' => 'campaign', 'after' => '{cursor}'],
            ],
            'pages' => ['kind' => 'cursor', 'next' => 'paging.after', 'more' => 'paging.has_more'],
            'rows' => 'data', 'rows_may_miss' => true, 'must' => ['paging'],
            'by' => ['kind' => 'day', 'overlap_days' => 2],
            'days' => ['back' => 90, 'at_once' => 7],
            'map' => [
                'key' => ['join' => ['day', 'campaign.id']], 'on_day' => 'day', 'campaign_key' => 'campaign.id', 'currency' => ['source'], 'spend' => ['metrics.cost_micros', 'money:micro'], 'shown' => 'metrics.shown', 'clicks' => 'metrics.clicks',
            ],
            'with' => ['ad_claims' => ['rows' => 'actions', 'keep_if' => ['type' => ['purchase', 'lead']], 'map' => ['key' => ['nth'], 'action' => ['type', 'one_of' => ['purchase' => 'purchase', 'lead' => 'lead']], 'window' => ['is' => '7d_click'], 'number' => 'number', 'value' => ['value', 'money']]]],
        ],
        'campaigns' => [
            'ask' => ['path' => '/v9/accounts/{source}/campaigns', 'query' => ['after' => '{cursor}']],
            'pages' => ['kind' => 'cursor', 'next' => 'paging.after'], 'rows' => 'data', 'by' => ['kind' => 'none'], 'whole' => true,
            'map' => ['key' => 'id', 'level' => ['is' => 'campaign'], 'name' => 'name', 'state' => ['status', 'one_of' => ['active' => 'on', 'paused' => 'paused']], 'countries' => ['list_of' => 'countries'], 'currency' => ['source'], 'budget_day' => ['budget_cents', 'money:100']],
        ],
    ],
    'costs' => null,
];
