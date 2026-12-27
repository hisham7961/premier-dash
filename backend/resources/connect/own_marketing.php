<?php

declare(strict_types=1);

/**
 * Marketing that has no connector: an affiliate programme, a sender of e-mails or messages, a system of one's own.
 * Whoever looks after it answers four questions in the shape of docs/v7/data/OWN_MARKETING.md. Totals only: no question
 * knows a place for a person, and one that is told all the same is not taken.
 */
$same = static fn (string ...$words): array => array_combine($words, $words);
$ask = static fn (string $what, array $query): array => [
    'ask' => ['path' => "/premier/v1/marketing/{$what}", 'query' => [...$query, 'cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 500],
    'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next', 'more' => 'more'], 'rows' => $what,
];
$days = ['by' => ['kind' => 'day', 'overlap_days' => 29], 'days' => ['back' => 1_100, 'at_once' => 92], 'every_minutes' => ['least' => 60, 'usual' => 360], 'whole' => true];

return [
    'key' => 'own_marketing', 'version' => 1, 'names' => ['en' => "Marketing figures of one's own", 'ar' => 'أرقام تسويق خاصة بك'], 'area' => 'own',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['contract' => 'https://github.com/hisham7961/premier-dash/blob/main/docs/v7/data/OWN_MARKETING.md']],
    'settings' => [['key' => 'server', 'is' => 'host', 'names' => ['en' => 'Name of the server', 'ar' => 'اسم الخادم'], 'says' => ['en' => 'Without https:// and without what follows the name.', 'ar' => 'من دون https:// ومن دون ما يلي الاسم.'], 'example' => 'marketing.my-company.example']],
    'hosts' => ['{own:server}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة'], 'says' => ['en' => 'Made by whoever looks after the system, long and random, and good for these questions only.', 'ar' => 'ينشئه المسؤول عن النظام، طويلًا وعشوائيًا، ولا يصلح إلا لهذه الأسئلة.']]],
        'reads' => ['premier.read'],
        'ends' => null,
        'how' => [
            'en' => 'Give whoever looks after the system the page "Marketing of one\'s own" (docs/v7/data/OWN_MARKETING.md). It says which four questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.',
            'ar' => 'سلّم المسؤول عن النظام صفحة «Marketing of one\'s own» (docs/v7/data/OWN_MARKETING.md)، ففيها الأسئلة الأربعة المطلوبة مع مثال لكل إجابة. بعدها أدخل هنا اسم الخادم والمفتاح الذي أنشأه.',
        ],
    ],
    'probe' => ['path' => '/premier/v1/marketing', 'must' => ['marketing.id', 'marketing.currency', 'marketing.zone'], 'name' => 'marketing.name'],
    'sources' => ['kind' => 'ad_account', 'is_one_everywhere' => false, 'one' => ['key' => 'marketing.id', 'name' => 'marketing.name', 'currency' => 'marketing.currency', 'zone' => 'marketing.zone']],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['key' => 'authority_ended', 'not_allowed' => 'not_allowed', 'slower' => 'too_fast', 'question' => 'bad_question', 'later' => 'their_fault']]]],
    'datasets' => [
        'campaigns' => [
            ...$ask('campaigns', []), 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'whole' => true,
            'map' => [
                'key' => 'id', 'level' => ['is' => 'campaign'], 'name' => 'name', 'kind' => ['kind', 'one_of' => $same('search', 'social', 'shopping', 'app', 'display', 'video', 'email', 'affiliate', 'other')], 'state' => ['state', 'one_of' => $same('on', 'paused', 'ended', 'draft'), 'else' => 'unknown'],
                'starts_on' => 'starts_on', 'ends_on' => 'ends_on', 'currency' => 'currency', 'budget_day' => ['budget_day', 'money'], 'budget_all' => ['budget', 'money'],
            ],
        ],
        'ad_days' => [
            ...$ask('days', ['from' => '{since}', 'to' => '{until}']), ...$days,
            'map' => [
                'key' => ['join' => ['day', 'campaign']], 'on_day' => 'day', 'campaign_key' => 'campaign', 'currency' => 'currency', 'spend' => ['spend', 'money'], 'shown' => 'shown', 'clicks' => 'clicks', 'link_clicks' => 'clicks', 'is_final' => 'is_final',
            ],
            'with' => ['ad_claims' => ['rows' => 'brought', 'map' => [
                'key' => 'action', 'action' => ['action', 'one_of' => $same('purchase', 'lead', 'cart', 'checkout', 'install', 'signup', 'other')], 'window' => 'window', 'is_counted' => ['is' => true], 'number' => 'number', 'value' => ['value', 'money'], 'currency' => '^.currency',
            ]]],
        ],
        'web_days' => [
            ...$ask('visits', ['from' => '{since}', 'to' => '{until}']), ...$days,
            'map' => [
                'key' => ['join' => ['day', 'came_from', 'medium', 'campaign']], 'on_day' => 'day', 'source' => 'came_from', 'medium' => 'medium', 'campaign' => 'campaign', 'visits' => 'visits', 'people' => 'people', 'purchases' => 'purchases', 'value' => ['value', 'money'], 'currency' => 'currency',
            ],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['Only totals by day and campaign. Lists of recipients, subscribers or partners are not taken.', 'What is told is what your system says; it is not checked with the shop here.'],
        'ar' => ['مجاميع يومية لكل حملة فقط. لا تُستقبل قوائم المستلمين أو المشتركين أو الشركاء.', 'ما يُعرض هو ما يقوله نظامك، ولا يُطابق هنا مع المتجر.'],
    ],
];
