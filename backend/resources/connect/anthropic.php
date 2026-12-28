<?php

declare(strict_types=1);

/**
 * Anthropic: usage and cost by day, product and model from its Usage and Cost Analytics API. Only the key of a Claude
 * Enterprise organisation with the scope read:analytics is asked for, since it can only read. The admin key of a Claude
 * Console organisation has no scopes and can manage members and workspaces: it is not taken here.
 */
$docs = 'https://platform.claude.com/docs/en';
$head = ['anthropic-version' => '2026-10-21', 'anthropic-beta' => 'analytics-usage-cost-2026-08-24'];
$ask = static fn (string $what, array $by): array => ['path' => "/v1/organizations/analytics/{$what}", 'query' => ['starting_at' => '{since}T00:00:00Z', 'ending_at' => '{until}T00:00:00Z', 'time_bucket_width' => '1d', 'group_by[]' => $by, 'order_by' => 'time', 'order' => 'asc', 'limit' => '{size}'], 'headers' => $head, 'size' => 1_000];
$pages = ['kind' => 'cursor', 'param' => 'page', 'next' => 'next_page', 'more' => 'has_more'];
$days = ['by' => ['kind' => 'day', 'until' => 'after', 'overlap_days' => 35], 'whole' => true, 'days' => ['back' => 360, 'at_once' => 31], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'anthropic'];

return [
    'key' => 'anthropic', 'version' => 1, 'names' => ['en' => 'Anthropic', 'ar' => 'أنثروبيك'],
    'area' => 'technology',
    'api' => ['version' => '2026-10-21', 'read_on' => '2026-12-27', 'documents' => ['costs_and_usage' => "{$docs}/manage-claude/usage-cost-analytics-api", 'keys' => "{$docs}/manage-claude/admin-api-keys", 'access' => "{$docs}/manage-claude/analytics-api", 'errors' => "{$docs}/api/errors", 'before' => "{$docs}/manage-claude/usage-cost-api"]],
    'settings' => [[
        'key' => 'organization', 'names' => ['en' => 'Name of the organisation', 'ar' => 'اسم المؤسسة'], 'example' => 'Invented Company', 'pattern' => '/^[A-Za-z0-9][A-Za-z0-9 _.-]{0,60}$/',
        'says' => ['en' => 'As it stands in claude.ai. The key does not tell it.', 'ar' => 'كما يظهر في claude.ai. المفتاح لا يذكره.'],
    ]],
    'hosts' => ['api.anthropic.com'],
    'auth' => [
        'kind' => 'header', 'name' => 'x-api-key',
        'secrets' => [['key' => 'key', 'names' => ['en' => 'Analytics API key', 'ar' => 'مفتاح Analytics API'], 'says' => ['en' => 'Begins with sk-ant-api01-. Never a key that begins with sk-ant-admin01-: that one can manage the organisation.', 'ar' => 'يبدأ بـ sk-ant-api01-. لا تستخدم مفتاحاً يبدأ بـ sk-ant-admin01- فهو يستطيع إدارة المؤسسة.']]],
        'reads' => ['read:analytics'], 'refuses' => ['org:admin', 'delete:compliance_user_data'],
        'how' => [
            'en' => 'This needs a Claude Enterprise organisation. Its primary owner signs in to claude.ai, opens Organization settings, API, and turns on Analytics API. Then under Keys choose Create key, tick the scope read:analytics and nothing else, and copy the key: it is shown once. An organisation that only has the Claude Console cannot make such a key. There, bring the costs in as a file.',
            'ar' => 'يتطلب ذلك مؤسسة Claude Enterprise. يدخل مالكها الرئيسي إلى claude.ai ويفتح Organization settings ثم API ويفعّل Analytics API. ثم ضمن Keys يختار Create key ويحدّد النطاق read:analytics وحده وينسخ المفتاح، فهو يُعرض مرة واحدة. المؤسسة التي لديها Claude Console فقط لا تستطيع إنشاء مفتاح كهذا، فاستورد تكاليفها ملفاً.',
        ],
    ],
    'probe' => ['path' => '/v1/organizations/analytics/cost', 'query' => ['starting_at' => '{lately}T00:00:00Z', 'limit' => '1'], 'headers' => $head, 'must' => ['data', 'has_more']],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'organization'], 'name' => ['setting' => 'organization'], 'currency' => ['is' => 'USD'], 'zone' => ['is' => 'UTC']]],
    // 60 a minute for the whole organisation.
    'limits' => ['every_ms' => 1_500, 'again_after' => 'retry-after'],
    'errors' => ['body' => [['when' => 'type', 'in' => ['error'], 'is' => 'error_inside', 'says' => 'error.type', 'words' => ['authentication_error' => 'authority_ended', 'permission_error' => 'not_allowed', 'rate_limit_error' => 'too_fast', 'invalid_request_error' => 'bad_question', 'not_found_error' => 'gone', 'api_error' => 'their_fault', 'overloaded_error' => 'their_fault']]]],
    'datasets' => [
        'cost_lines' => [
            'ask' => $ask('cost', ['product', 'model', 'cost_type', 'token_type']), 'pages' => $pages, 'rows' => 'data', 'must' => ['data'],
            'map' => ['key' => ['join' => ['starting_at', '@what']], 'on_day' => ['starting_at', 'moment'], 'is_estimate' => ['starting_at', 'younger_than' => 34], 'service' => '@service', 'category' => ['is' => 'ai'], 'amount' => ['cost.amount', 'money:100'], 'currency' => 'cost.currency', 'kind' => ['is' => 'usage'], 'project_key' => 'group.product'],
            'gaps' => ['is_estimate' => 'A day can change for a time, and Anthropic names no day after which it is final. The last 35 days are read again and told as an estimate until then.', 'amount' => 'After discounts and before credits. Both are not told apart.', 'project_key' => 'The product in which it was used, such as the interface or a program. Workspaces are not told for Claude Enterprise.', 'bill' => 'Not told.', 'used' => 'Stands with the usage.'],
        ] + $days,
        'usage_days' => [
            'ask' => $ask('usage', ['product', 'model']), 'pages' => $pages, 'rows' => 'data', 'must' => ['data'],
            'map' => ['key' => ['join' => ['starting_at', '@what', '@measure']], 'on_day' => ['starting_at', 'moment'], 'measure' => '@measure', 'value' => '@value', 'unit' => '@unit', 'model' => 'group.model', 'project_key' => 'group.product'],
            'gaps' => ['limit' => 'Not told with the usage.', 'measure' => 'Tokens read from the cache and written into it stand apart from the others and are not counted twice.', 'plan_key' => 'Which person or key used it can be asked too and is never read.'],
        ] + $days,
    ],
    'gaps' => [
        'en' => ['Only for Claude Enterprise. The admin key of a Claude Console organisation can also manage it, so it is not taken.', 'The interface is in beta. Nothing before 1 January 2026 and nothing older than 365 days is told.', 'A day can arrive up to 24 hours late. Credits, taxes and the invoice are not told.'],
        'ar' => ['لمؤسسات Claude Enterprise فقط. مفتاح المشرف لمؤسسة Claude Console يستطيع إدارتها أيضاً، لذلك لا يُقبل.', 'الواجهة في مرحلة تجريبية، ولا تذكر ما قبل 1 يناير 2026 ولا ما مضى عليه أكثر من 365 يوماً.', 'قد يتأخر اليوم حتى 24 ساعة. لا تُذكر الأرصدة الدائنة ولا الضرائب ولا الفاتورة.'],
    ],
    'costs' => null,
];
