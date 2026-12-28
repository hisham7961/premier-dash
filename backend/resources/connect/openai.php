<?php

declare(strict_types=1);

/** OpenAI: what an organisation is charged by day, line and project, and how much each model was used. Only the keys of an administrator may ask. */
$api = 'https://developers.openai.com/api/reference/resources/admin/subresources/organization/subresources/usage';
$use = static fn (string $what): array => ['path' => "/v1/organization/usage/{$what}", 'query' => ['start_time' => '{since}', 'end_time' => '{until}', 'bucket_width' => '1d', 'group_by' => ['model', 'project_id'], 'limit' => '{size}'], 'size' => 31];
$map = ['key' => ['join' => ['^.start_time', '@what', '@measure']], 'on_day' => ['^.start_time', 'moment:unix'], 'measure' => '@measure', 'value' => '@value', 'unit' => '@unit', 'model' => 'model', 'project_key' => 'project_id'];
$part = static fn (string $what, string $shape = 'openai'): array => ['ask' => $use($what), 'rows' => 'data[*].results', 'must' => ['data'], 'shape' => $shape, 'map' => $map];
$pages = ['kind' => 'cursor', 'param' => 'page', 'next' => 'next_page', 'more' => 'has_more'];

return [
    'key' => 'openai', 'version' => 1, 'names' => ['en' => 'OpenAI', 'ar' => 'أوبن إيه آي'],
    'area' => 'technology',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-27', 'documents' => ['costs' => "{$api}/methods/costs", 'usage' => "{$api}/methods/completions", 'counts' => $api, 'keys' => 'https://help.openai.com/en/articles/9687866-admin-and-audit-logs-api-for-the-api-platform', 'errors' => 'https://developers.openai.com/api/docs/guides/error-codes']],
    'settings' => [[
        'key' => 'organization', 'names' => ['en' => 'Organisation ID', 'ar' => 'معرّف المؤسسة'], 'example' => 'org-Invented0001', 'pattern' => '/^org-[A-Za-z0-9]{6,60}$/',
        'says' => ['en' => 'Under Settings, Organization, General. A key does not tell it.', 'ar' => 'ضمن Settings ثم Organization ثم General. المفتاح لا يذكره.'],
    ]],
    'hosts' => ['api.openai.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'key', 'names' => ['en' => 'Admin key', 'ar' => 'مفتاح المشرف'], 'says' => ['en' => 'An admin key of the organisation, limited to reading usage. Not the key of a project.', 'ar' => 'مفتاح مشرف للمؤسسة مقصور على قراءة الاستخدام، لا مفتاح مشروع.']]],
        'reads' => ['usage read'],
        'wide' => ['en' => 'An admin key can do more than read when more is ticked. Choose reading of usage only: OpenAI does not tell us what a key may do.', 'ar' => 'يستطيع مفتاح المشرف أكثر من القراءة إن حُدّد له أكثر. اختر قراءة الاستخدام فقط، فلا يخبرنا OpenAI بما يُسمح للمفتاح.'],
        'how' => [
            'en' => 'Only an owner of the organisation can do this. On the OpenAI platform open Settings, Organization, Admin keys, create a new admin key and choose its permissions: reading of usage and nothing else. Copy the key at once. It costs nothing.',
            'ar' => 'هذا متاح لمالك المؤسسة وحده. في منصة OpenAI افتح Settings ثم Organization ثم Admin keys وأنشئ مفتاح مشرف واختر صلاحياته: قراءة الاستخدام فقط دون غيرها. انسخ المفتاح فوراً. لا رسوم على ذلك.',
        ],
    ],
    // The first day of 2026: any day answers, and one without costs answers too.
    'probe' => ['path' => '/v1/organization/costs', 'query' => ['start_time' => '1767225600', 'end_time' => '1767312000', 'limit' => '1'], 'must' => ['object', 'data']],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'organization'], 'name' => ['setting' => 'organization'], 'currency' => ['is' => 'USD'], 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 1_000, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error.type', 'is' => 'error_inside', 'says' => 'error.code', 'words' => ['invalid_api_key' => 'authority_ended', 'insufficient_permissions' => 'not_allowed', 'slow_down' => 'too_fast', 'rate_limit_exceeded' => 'too_fast', 'server_error' => 'their_fault']]]],
    'datasets' => [
        'cost_lines' => [
            'ask' => ['path' => '/v1/organization/costs', 'query' => ['start_time' => '{since}', 'end_time' => '{until}', 'bucket_width' => '1d', 'group_by' => ['line_item', 'project_id'], 'limit' => '{size}'], 'size' => 31], 'pages' => $pages, 'rows' => 'data[*].results', 'must' => ['data'],
            'by' => ['kind' => 'day', 'as' => 'unix', 'until' => 'after', 'overlap_days' => 35], 'whole' => true, 'days' => ['back' => 1_095, 'at_once' => 31], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'openai',
            'map' => ['key' => ['join' => ['^.start_time', '@what']], 'on_day' => ['^.start_time', 'moment:unix'], 'is_estimate' => ['^.start_time', 'moment:unix', 'younger_than' => 34], 'service' => '@service', 'category' => ['is' => 'ai'], 'amount' => ['amount.value', 'money'], 'currency' => 'amount.currency', 'kind' => ['is' => 'usage'], 'project_key' => 'project_id', 'used' => 'quantity', 'unit' => 'quantity_unit'],
            'gaps' => ['is_estimate' => 'OpenAI does not mark a day as final. A day is told as an estimate for 34 days, by when its month is closed.', 'kind' => 'Credits and taxes do not stand among the costs of a day.', 'project_key' => 'The number of the project, not its name: its name needs a further right.', 'bill' => 'Not told.'],
        ],
        'usage_days' => $part('completions') + [
            'pages' => $pages, 'by' => ['kind' => 'day', 'as' => 'unix', 'until' => 'after', 'overlap_days' => 3], 'whole' => true, 'days' => ['back' => 1_095, 'at_once' => 31], 'every_minutes' => ['least' => 60, 'usual' => 1_440], 'zone' => 'UTC',
            'parts' => ['embeddings' => $part('embeddings', 'openai_embeddings'), 'images' => $part('images'), 'speeches' => $part('audio_speeches'), 'transcriptions' => $part('audio_transcriptions')],
            'gaps' => ['limit' => 'Not told with the usage.', 'measure' => 'Tokens read from the cache and written into it stand apart from the others and are not counted twice.', 'plan_key' => 'Which person or key used it can be asked too and is never read.'],
        ],
    ],
    'gaps' => [
        'en' => ['What was used by which person or key is not read.', 'Searches, files and other tools stand only among the costs, not among the usage.', 'The invoice, credits and taxes are not told here. Bring the invoice in as a file.'],
        'ar' => ['لا يُقرأ ما استخدمه أي شخص أو مفتاح.', 'يظهر البحث والملفات وسائر الأدوات ضمن التكاليف فقط لا ضمن الاستخدام.', 'لا تُذكر هنا الفاتورة ولا الأرصدة الدائنة ولا الضرائب. استورد الفاتورة ملفاً.'],
    ],
    'costs' => null,
];
