<?php

declare(strict_types=1);

/**
 * A platform one's own company runs and sells: its plans, who has subscribed, what was billed, how much of it is used
 * and whether it was up. Whoever looks after it answers seven questions in the shape of docs/v7/OWN_SYSTEMS_CONTRACT.md.
 * Everything in it is data that the builder could have written. Subscribers are told by a number of theirs and by
 * nothing else: whatever names a person is not asked for.
 */
$same = static fn (string ...$words): array => array_combine($words, $words);
$ask = static fn (string $what, array $query): array => [
    'ask' => ['path' => "/premier/v1/platform/{$what}", 'query' => [...$query, 'cursor' => '{cursor}', 'limit' => '{size}'], 'size' => 200],
    'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next', 'more' => 'more'], 'rows' => $what,
];
$changed = ['by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60]];
$days = ['by' => ['kind' => 'day', 'overlap_days' => 3], 'days' => ['back' => 1_100, 'at_once' => 92], 'every_minutes' => ['least' => 60, 'usual' => 360]];
$every = ['every', 'one_of' => $same('day', 'week', 'month', 'year')];

return [
    'key' => 'own_platform', 'version' => 1, 'names' => ['en' => "A platform of one's own", 'ar' => 'منصة خاصة بك'], 'area' => 'own',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['contract' => 'https://github.com/hisham7961/premier-dash/blob/main/docs/v7/OWN_SYSTEMS_CONTRACT.md']],
    'settings' => [['key' => 'server', 'is' => 'host', 'names' => ['en' => 'Name of the server', 'ar' => 'اسم الخادم'], 'says' => ['en' => 'Without https:// and without what follows the name.', 'ar' => 'من دون https:// ومن دون ما يلي الاسم.'], 'example' => 'platform.my-company.example']],
    'hosts' => ['{own:server}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Reading key', 'ar' => 'مفتاح القراءة'], 'says' => ['en' => 'Made by whoever looks after the platform, long and random, and good for these questions only.', 'ar' => 'ينشئه المسؤول عن المنصة، طويلًا وعشوائيًا، ولا يصلح إلا لهذه الأسئلة.']]],
        'reads' => ['premier.read'],
        'ends' => null,
        'how' => [
            'en' => 'Give whoever looks after the platform the page "Contract for systems of one\'s own" (docs/v7/OWN_SYSTEMS_CONTRACT.md). It says which questions have to be answered and shows an answer to each. Then enter the name of the server and the key made for it here.',
            'ar' => 'سلّم المسؤول عن المنصة صفحة «عقد الأنظمة الخاصة بك» (docs/v7/OWN_SYSTEMS_CONTRACT.md)، ففيها الأسئلة المطلوبة مع مثال لكل إجابة. بعدها أدخل هنا اسم الخادم والمفتاح الذي أنشأه.',
        ],
    ],
    'probe' => ['path' => '/premier/v1/platform', 'must' => ['platform.id', 'platform.currency', 'platform.zone'], 'name' => 'platform.name'],
    'sources' => ['kind' => 'project', 'is_one_everywhere' => false, 'one' => ['key' => 'platform.id', 'name' => 'platform.name', 'currency' => 'platform.currency', 'zone' => 'platform.zone']],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['key' => 'authority_ended', 'not_allowed' => 'not_allowed', 'slower' => 'too_fast', 'question' => 'bad_question', 'later' => 'their_fault']]]],
    'datasets' => [
        'plans' => [
            ...$ask('plans', []), 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 1_440], 'whole' => true,
            'map' => ['key' => 'id', 'name' => 'name', 'project_key' => 'project', 'price' => ['price', 'money'], 'currency' => 'currency', 'every' => $every, 'every_count' => 'every_count', 'state' => ['state', 'one_of' => $same('on', 'off'), 'else' => 'unknown']],
        ],
        'subscriptions' => [
            ...$ask('subscriptions', ['since' => '{since}']), ...$changed,
            'map' => [
                'key' => 'id', 'seen_at' => 'changed_at', 'customer' => ['customer', 'person:customer'], 'plan_key' => 'plan', 'project_key' => 'project', 'state' => ['state', 'one_of' => $same('trial', 'active', 'overdue', 'paused', 'ending', 'ended'), 'else' => 'unknown'], 'said_state' => 'state',
                'started_at' => 'started_at', 'trial_ends_at' => 'trial_ends_at', 'from_at' => 'from', 'to_at' => 'to', 'ends_at' => 'ends_at', 'ended_at' => 'ended_at', 'end_reason' => 'end_reason', 'seats' => 'seats',
                'price' => ['price', 'money'], 'currency' => 'currency', 'every' => $every, 'every_count' => 'every_count', 'reduction' => ['reduction', 'money'], 'is_tax_inside' => 'is_tax_inside',
            ],
        ],
        'bills' => [
            ...$ask('bills', ['since' => '{since}']), ...$changed,
            'map' => [
                'key' => 'id', 'seen_at' => 'changed_at', 'subscription_key' => 'subscription', 'customer' => ['customer', 'person:customer'], 'number' => 'number', 'state' => ['state', 'one_of' => $same('draft', 'open', 'paid', 'written_off', 'void'), 'else' => 'unknown'],
                'issued_at' => 'issued_at', 'due_on' => 'due_on', 'paid_at' => 'paid_at', 'total' => ['total', 'money'], 'tax' => ['tax', 'money'], 'paid' => ['paid', 'money'], 'credit' => ['credit', 'money'], 'currency' => 'currency', 'from_day' => 'from_day', 'to_day' => 'to_day',
            ],
        ],
        'usage_days' => [
            ...$ask('usage', ['from' => '{since}', 'to' => '{until}']), ...$days,
            'map' => ['key' => ['join' => ['day', 'project', 'measure']], 'on_day' => 'day', 'measure' => 'measure', 'value' => ['value', 'decimal'], 'unit' => 'unit', 'limit' => ['limit', 'decimal'], 'project_key' => 'project', 'plan_key' => 'plan'],
        ],
        'service_checks' => [
            ...$ask('checks', ['from' => '{since}', 'to' => '{until}']), ...$days,
            'map' => [
                'key' => ['join' => ['day', 'service']], 'on_day' => 'day', 'service_key' => 'service', 'name' => 'name', 'project_key' => 'project', 'watched_seconds' => 'watched_seconds', 'up_seconds' => 'up_seconds', 'down_seconds' => 'down_seconds',
                'checks' => 'checks', 'failed' => 'failed', 'p50_ms' => 'p50_ms', 'p95_ms' => 'p95_ms', 'errors' => 'errors', 'calls' => 'calls',
            ],
        ],
        'incidents' => [
            ...$ask('incidents', ['since' => '{since}']), ...$changed,
            'map' => [
                'key' => 'id', 'seen_at' => 'changed_at', 'service_key' => 'service', 'project_key' => 'project', 'kind' => ['kind', 'one_of' => $same('outage', 'errors', 'slow', 'security', 'dependency'), 'else' => 'other'], 'severity' => ['severity', 'one_of' => $same('low', 'medium', 'high', 'critical'), 'else' => 'unknown'],
                'state' => ['state', 'one_of' => $same('open', 'watched', 'closed'), 'else' => 'unknown'], 'opened_at' => 'opened_at', 'closed_at' => 'closed_at', 'count' => 'count', 'code' => 'code',
            ],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => ['A subscriber is a number here. Names, addresses and telephone numbers of subscribers are neither asked for nor kept.', 'What is told is what your platform says; money that came in is compared with the payment provider and the bank only once they are connected.'],
        'ar' => ['المشترك هنا مجرد رقم. لا تُطلب أسماء المشتركين ولا عناوينهم ولا أرقام هواتفهم ولا تُحفظ.', 'ما يُعرض هو ما تقوله منصتك، ولا يُطابق المال الوارد مع مزوّد الدفع والبنك إلا بعد ربطهما.'],
    ],
];
