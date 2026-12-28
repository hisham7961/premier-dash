<?php

declare(strict_types=1);

/** DigitalOcean: what a team is charged by day and product, before and after what was taken off, and what stands there. All amounts are US dollars. */
$api = 'https://docs.digitalocean.com/reference/api/reference';
$region = 'region.slug';
$list = static fn (string $what): array => ['path' => "/v2/{$what}", 'query' => ['per_page' => '{size}'], 'size' => 200];

return [
    'key' => 'digitalocean', 'version' => 1, 'names' => ['en' => 'DigitalOcean', 'ar' => 'ديجيتال أوشن'],
    'area' => 'technology',
    'api' => ['version' => 'v2', 'read_on' => '2026-12-27', 'documents' => ['costs' => "{$api}/billing/", 'servers' => "{$api}/droplets/", 'disks' => "{$api}/block-storage/", 'databases' => "{$api}/databases/", 'team' => "{$api}/account/", 'limits' => "{$api}/"]],
    'settings' => [],
    'hosts' => ['api.digitalocean.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Personal access token', 'ar' => 'رمز الوصول الشخصي'], 'says' => ['en' => 'Begins with dop_v1_. Made with custom scopes that only read.', 'ar' => 'يبدأ بـ dop_v1_ ويُنشأ بنطاقات مخصّصة للقراءة فقط.']]],
        'reads' => ['account:read', 'billing:read', 'droplet:read', 'block_storage:read', 'database:read'], 'refuses' => ['*:create', '*:update', '*:delete', 'api:write', 'database:view_credentials'],
        'how' => [
            'en' => 'In the DigitalOcean control panel choose the team, open API, Tokens, and generate a token with Custom Scopes. Tick read for account, billing, droplet, block_storage and database and nothing else. Do not tick view_credentials for databases: with it DigitalOcean would send their passwords along. It costs nothing.',
            'ar' => 'في لوحة DigitalOcean اختر الفريق ثم افتح API ثم Tokens وأنشئ رمزاً بخيار Custom Scopes. حدّد read لكل من account وbilling وdroplet وblock_storage وdatabase فقط. لا تحدّد view_credentials لقواعد البيانات، فبه يرسل DigitalOcean كلمات مرورها. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/v2/account', 'must' => ['account.team.uuid'], 'name' => 'account.team.name'],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => true, 'one' => ['key' => 'account.team.uuid', 'name' => 'account.team.name', 'currency' => ['is' => 'USD'], 'zone' => ['is' => 'UTC']]],
    // 5,000 an hour and 250 a minute.
    'limits' => ['every_ms' => 750, 'left' => ['header' => 'ratelimit-remaining', 'as' => 'left', 'resets' => 'ratelimit-reset', 'resets_as' => 'unix'], 'again_after' => 'retry-after'],
    'errors' => ['body' => [['when' => 'id', 'in' => ['unauthorized', 'forbidden', 'too_many_requests', 'server_error', 'not_found'], 'is' => 'error_inside', 'says' => 'id', 'words' => ['unauthorized' => 'authority_ended', 'forbidden' => 'not_allowed', 'too_many_requests' => 'too_fast', 'server_error' => 'their_fault', 'not_found' => 'gone']]]],
    'datasets' => [
        'cost_lines' => [
            'ask' => ['path' => '/v2/billing/my/costs', 'query' => ['start_date' => '{since}', 'end_date' => '{until}', 'granularity' => 'daily', 'group_by' => 'product']], 'pages' => ['kind' => 'none'], 'rows' => 'periods[*].items', 'must' => ['periods'],
            // Nothing before 1 December 2025 is told. The invoice is written on the first, so the month before is read again.
            'by' => ['kind' => 'day', 'overlap_days' => 35], 'whole' => true, 'days' => ['back' => 380, 'at_once' => 31], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'digitalocean',
            'map' => [
                'key' => ['join' => ['^.period_start', 'name', '@part']], 'on_day' => ['^.period_start', 'day'], 'is_estimate' => ['^.period_start', 'younger_than' => 33], 'service' => 'name', 'amount' => ['@amount', 'money'], 'currency' => ['is' => 'USD'],
                'category' => ['@category', 'one_of' => array_combine($categories = ['compute', 'storage', 'network', 'database', 'ai', 'tool', 'support', 'credit', 'other'], $categories)],
                'kind' => ['@part', 'one_of' => ['usage' => 'usage', 'discount' => 'credit', 'credit' => 'credit']],
            ],
            'gaps' => [
                'is_estimate' => 'DigitalOcean does not say whether a day is final. The invoice of a month is written on the first of the next one, so a day is told as an estimate for 33 days.', 'project_key' => 'By project it can be asked too, but then no more by product: the two cannot be laid over each other.',
                'bill' => 'The number of the invoice is not told with the costs of a day.', 'used' => 'Not told.',
            ],
        ],
        'resources' => [
            'ask' => $list('droplets'), 'pages' => ['kind' => 'address', 'next' => 'links.pages.next', 'words' => ['page', 'per_page'], 'of' => 'meta.total', 'of_is' => 'rows'], 'rows' => 'droplets', 'must' => ['meta.total'], 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC',
            'map' => [
                'key' => ['id', 'under' => 'droplet'], 'kind' => ['is' => 'server'], 'name' => 'name', 'region' => $region, 'made_at' => 'created_at', 'cpu' => 'vcpus', 'memory_mb' => 'memory', 'disk_gb' => 'disk', 'price_month' => ['size.price_monthly', 'money'], 'currency' => ['source'],
                'state' => ['status', 'one_of' => ['new' => 'on', 'active' => 'on', 'off' => 'off', 'archive' => 'ended']],
            ],
            'parts' => [
                'disks' => ['ask' => $list('volumes'), 'rows' => 'volumes', 'shape' => 'digitalocean', 'map' => ['key' => ['id', 'under' => 'volume'], 'kind' => ['is' => 'volume'], 'name' => 'name', 'region' => $region, 'made_at' => 'created_at', 'disk_gb' => 'size_gigabytes', 'state' => ['@used', 'one_of' => ['used' => 'on', 'free' => 'off']]]],
                'databases' => [
                    'ask' => ['path' => '/v2/databases'], 'pages' => ['kind' => 'none'], 'rows' => 'databases', 'must' => ['databases'],
                    'map' => ['key' => ['id', 'under' => 'database'], 'kind' => ['is' => 'database'], 'name' => 'name', 'region' => 'region', 'made_at' => 'created_at', 'state' => ['status', 'one_of' => ['creating' => 'on', 'online' => 'on', 'resizing' => 'on', 'migrating' => 'on', 'forking' => 'on']]],
                ],
            ],
            'gaps' => ['price_month' => 'The price of the size of a server. Backups, disks and traffic are not in it, and a server that is switched off is charged all the same.', 'project_key' => 'Not told beside a server.', 'state' => 'A disk that no server uses is told as off: it still costs.'],
        ],
    ],
    'gaps' => [
        'en' => ['Costs begin on 1 December 2025: DigitalOcean tells nothing earlier in this way.', 'Reductions and credits stand apart from what they reduce. Taxes are not told by day.', 'Clusters, apps and buckets are not listed. What they cost stands with the costs.'],
        'ar' => ['تبدأ التكاليف من 1 ديسمبر 2025، ولا يذكر DigitalOcean ما قبل ذلك بهذه الطريقة.', 'التخفيضات والأرصدة الدائنة منفصلة عما تخفّضه. الضرائب لا تُذكر بحسب اليوم.', 'لا تُسرد العناقيد ولا التطبيقات ولا الحاويات، أما تكلفتها فتظهر مع التكاليف.'],
    ],
    'costs' => null,
];
