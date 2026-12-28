<?php

declare(strict_types=1);

/**
 * Cloudflare: what is metered by day and service, what the plans of an account cost for their period, the sites it
 * serves and the domains registered there. Every answer says in `success` whether it is one.
 */
$api = 'https://developers.cloudflare.com/api';
$of = static fn (string $path, array $query = [], ?int $size = null): array => ['path' => "/client/v4/accounts/{account}{$path}", 'query' => $query] + ($size === null ? [] : ['size' => $size]);

return [
    'key' => 'cloudflare', 'version' => 1, 'names' => ['en' => 'Cloudflare', 'ar' => 'كلاودفلير'],
    'area' => 'technology',
    'api' => ['version' => 'v4', 'read_on' => '2026-12-27', 'documents' => [
        'usage' => "{$api}/billing/usage/methods/get-v1/", 'plans' => "{$api}/accounts/subscriptions/methods/get/", 'sites' => "{$api}/zones/methods/list/", 'domains' => "{$api}/registrar/registrations/methods/list/", 'account' => "{$api}/accounts/methods/get/",
        'limits' => 'https://developers.cloudflare.com/fundamentals/api/reference/limits/',
    ]],
    'settings' => [[
        'key' => 'account', 'names' => ['en' => 'Account ID', 'ar' => 'معرّف الحساب'], 'example' => '0a1b2c3d4e5f60718293a4b5c6d7e8f9', 'pattern' => '/^[0-9a-f]{32}$/',
        'says' => ['en' => '32 letters and digits. It stands in the Cloudflare dashboard on the page of the account under API.', 'ar' => '32 حرفاً ورقماً، ويظهر في لوحة Cloudflare في صفحة الحساب ضمن API.'],
    ]],
    'hosts' => ['api.cloudflare.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'API token', 'ar' => 'رمز الواجهة البرمجية'], 'says' => ['en' => 'A token made for this platform. The Global API Key can do everything and does not belong here.', 'ar' => 'رمز أُنشئ لهذه المنصة. المفتاح العام Global API Key يستطيع فعل كل شيء ولا مكان له هنا.']]],
        'reads' => ['Account Settings Read', 'Billing Read', 'Zone Read', 'Registrar Domains Read'], 'refuses' => ['* Write', '* Edit', '* Admin'],
        'how' => [
            'en' => 'In the Cloudflare dashboard open My Profile, API Tokens, Create Token, Create Custom Token. Add these permissions, each with Read: Account, Account Settings; Account, Billing; Account, Registrar Domains; Zone, Zone. Choose this account and all its zones, and set Edit nowhere. Cloudflare shows the token once. It costs nothing.',
            'ar' => 'في لوحة Cloudflare افتح My Profile ثم API Tokens ثم Create Token ثم Create Custom Token. أضف الصلاحيات الآتية وكل منها على Read: Account Settings وBilling وRegistrar Domains ضمن Account، وZone ضمن Zone. اختر هذا الحساب وجميع نطاقاته ولا تختر Edit في أي مكان. يعرض Cloudflare الرمز مرة واحدة. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/client/v4/accounts/{account}', 'must' => ['result.id'], 'name' => 'result.name'],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => true, 'one' => ['key' => 'result.id', 'name' => 'result.name', 'currency' => ['is' => 'USD'], 'zone' => ['is' => 'UTC']]],
    // 1,200 in five minutes for a user, over everything asked in that name.
    'limits' => ['every_ms' => 500, 'again_after' => 'retry-after'],
    'errors' => ['body' => [['when' => 'success', 'in' => [false], 'is' => 'error_inside', 'says' => 'errors[0].code', 'words' => ['10000' => 'authority_ended', '9109' => 'not_allowed']]]],
    'datasets' => [
        'cost_lines' => [
            // Without the day the billing period turns on inside the span nothing is told, so more than a month is always asked for.
            'ask' => $of('/billable-usage', ['from' => '{since}', 'to' => '{until}']), 'pages' => ['kind' => 'none'], 'rows' => 'result', 'must' => ['success'],
            'by' => ['kind' => 'day', 'overlap_days' => 35], 'whole' => true, 'days' => ['back' => 365], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'cloudflare',
            'map' => [
                'key' => ['join' => ['ChargePeriodStart', '@what']], 'on_day' => ['ChargePeriodStart', 'moment'], 'is_estimate' => ['ChargePeriodStart', 'younger_than' => 34], 'service' => 'ServiceName', 'project_key' => 'ZoneName',
                'category' => ['@category', 'one_of' => array_combine($categories = ['compute', 'storage', 'network', 'database', 'ai', 'tool', 'support', 'platform', 'other'], $categories)],
                'used' => 'ConsumedQuantity', 'unit' => '@unit', 'amount' => ['ContractedCost', 'money'], 'currency' => 'BillingCurrency', 'kind' => ['is' => 'usage'],
            ],
            // Only the plans of today are told. What one cost in a period that is over was charged all the same, and stays.
            'parts' => ['plans' => [
                'ask' => $of('/subscriptions'), 'by' => ['kind' => 'none'], 'keeps' => true, 'keep_if' => ['state' => ['Paid']],
                'map' => [
                    'key' => ['join' => ['id', 'current_period_start'], 'under' => 'plan'], 'on_day' => ['current_period_start', 'moment'], 'to_day' => ['current_period_end', 'moment'], 'service' => ['first_of' => ['rate_plan.public_name', 'rate_plan.id']], 'project_key' => 'zone.name',
                    'category' => ['is' => 'platform'], 'amount' => ['price', 'money'], 'currency' => 'currency', 'kind' => ['is' => 'fixed'], 'is_estimate' => ['is' => true],
                ],
            ]],
            'gaps' => [
                'is_estimate' => 'Cloudflare does not say when a day is final: what is metered is told as an estimate for 34 days, by when its period is closed. What a plan costs is its price for the period and no invoice: taxes and reductions may be missing.',
                'bill' => 'The invoices themselves are not told.',
            ],
        ],
        'resources' => [
            'ask' => ['path' => '/client/v4/zones', 'query' => ['account.id' => '{account}', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 50], 'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 1, 'of' => 'result_info.total_pages', 'of_is' => 'pages'], 'rows' => 'result', 'must' => ['success'],
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 360, 'usual' => 1_440],
            'map' => ['key' => 'id', 'seen_at' => 'modified_on', 'kind' => ['is' => 'network'], 'name' => 'name', 'project_key' => 'name', 'made_at' => 'created_on', 'state' => ['status', 'one_of' => ['active' => 'on', 'initializing' => 'off', 'pending' => 'off', 'moved' => 'off']]],
            'parts' => ['domains' => [
                'ask' => $of('/registrar/registrations', ['per_page' => '{size}', 'cursor' => '{cursor}'], 50), 'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'result_info.cursor'],
                'map' => [
                    'key' => ['join' => ['domain_name', 'created_at']], 'kind' => ['is' => 'domain'], 'name' => 'domain_name', 'project_key' => 'domain_name', 'made_at' => 'created_at', 'ends_on' => ['expires_at', 'moment'],
                    'state' => ['status', 'one_of' => ['active' => 'on', 'registration_pending' => 'on', 'transfer_pending' => 'on', 'expired' => 'ended', 'suspended' => 'off', 'redemption_period' => 'ending', 'pending_delete' => 'ending']],
                ],
            ]],
            'gaps' => ['price_month' => 'What a site costs stands with the costs.', 'renews_on' => 'A domain that renews by itself does so before the day it ends.'],
        ],
    ],
    'gaps' => [
        'en' => ['A site and the domain it stands on are two things here: the site is told as a network and only a domain registered at Cloudflare as a domain.', 'Buckets, workers and how much a site was visited are not read; what they cost stands with the costs.', 'How far a token reaches is not told by Cloudflare. Give one with the four rights named above.'],
        'ar' => ['الموقع والنطاق الذي يقوم عليه شيئان منفصلان هنا: يظهر الموقع شبكةً، ولا يظهر نطاقاً إلا ما سُجّل لدى Cloudflare.', 'لا تُقرأ الحاويات ولا البرامج ولا عدد زيارات الموقع، أما تكلفتها فتظهر مع التكاليف.', 'لا يذكر Cloudflare مدى صلاحيات الرمز، فأعطِ رمزاً بالصلاحيات الأربع المذكورة أعلاه.'],
    ],
    'costs' => null,
];
