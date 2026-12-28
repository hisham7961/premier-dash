<?php

declare(strict_types=1);

/**
 * Hetzner Cloud: what stands in one project, with the monthly price of its type. No interface of Hetzner tells a bill,
 * so there are no costs here, only prices. Numbers are unique among things of one kind and not beyond.
 */
$of = static fn (string $what): array => ['path' => "/v1/{$what}", 'query' => ['page' => '{page}', 'per_page' => '{size}', 'sort' => 'id:asc'], 'size' => 50];
$used = ['@used', 'one_of' => ['used' => 'on', 'free' => 'off']];
$common = static fn (string $kind, string $under, string $place = 'location.name'): array => ['key' => ['id', 'under' => $under], 'kind' => ['is' => $kind], 'name' => 'name', 'region' => $place, 'made_at' => 'created', 'project_key' => ['first_of' => ['labels.project', 'labels.app']]];

return [
    'key' => 'hetzner', 'version' => 1, 'names' => ['en' => 'Hetzner Cloud', 'ar' => 'هتزنر كلاود'],
    'area' => 'technology',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-27', 'documents' => ['everything' => 'https://docs.hetzner.cloud/reference/cloud', 'description' => 'https://docs.hetzner.cloud/cloud.spec.json', 'token' => 'https://docs.hetzner.com/cloud/api/getting-started/generating-api-token/']],
    'settings' => [[
        'key' => 'project', 'names' => ['en' => 'Name of the project', 'ar' => 'اسم المشروع'], 'example' => 'invented-project', 'pattern' => '/^[A-Za-z0-9][A-Za-z0-9 _.-]{0,60}$/',
        'says' => ['en' => 'As it stands in the Hetzner Console. A token belongs to one project and does not tell its name.', 'ar' => 'كما يظهر في لوحة Hetzner. الرمز يخص مشروعاً واحداً ولا يذكر اسمه.'],
    ]],
    'hosts' => ['api.hetzner.cloud'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'API token', 'ar' => 'رمز الواجهة البرمجية'], 'says' => ['en' => 'Made with the permission Read. Hetzner shows it once.', 'ar' => 'يُنشأ بصلاحية Read ويعرضه Hetzner مرة واحدة.']]],
        'reads' => ['read'], 'refuses' => ['read_write'],
        'how' => [
            'en' => 'In the Hetzner Console open the project, Security, API tokens, and generate a token with the permission Read. Never choose Read & Write. Do it once for each project. It costs nothing.',
            'ar' => 'في لوحة Hetzner افتح المشروع ثم Security ثم API tokens وأنشئ رمزاً بصلاحية Read. لا تختر Read & Write أبداً. كرر ذلك لكل مشروع. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/v1/pricing', 'must' => ['pricing.currency']],
    'sources' => ['kind' => 'project', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'project'], 'name' => ['setting' => 'project'], 'currency' => 'pricing.currency', 'zone' => ['is' => 'UTC']]],
    // 3,600 an hour for a project, one more each second.
    'limits' => ['every_ms' => 1_000, 'left' => ['header' => 'RateLimit-Remaining', 'as' => 'left', 'resets' => 'RateLimit-Reset', 'resets_as' => 'unix'], 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error.code', 'is' => 'error_inside', 'says' => 'error.code', 'words' => ['unauthorized' => 'authority_ended', 'forbidden' => 'not_allowed', 'rate_limit_exceeded' => 'too_fast', 'not_found' => 'gone', 'invalid_input' => 'bad_question', 'service_error' => 'their_fault', 'server_error' => 'their_fault', 'unavailable' => 'their_fault', 'timeout' => 'their_fault']]]],
    'datasets' => [
        'resources' => [
            'ask' => $of('servers'), 'pages' => ['kind' => 'cursor', 'param' => 'page', 'next' => 'meta.pagination.next_page'], 'rows' => 'servers', 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC', 'shape' => 'hetzner',
            'map' => $common('server', 'server') + [
                'state' => ['status', 'one_of' => ['running' => 'on', 'initializing' => 'on', 'starting' => 'on', 'migrating' => 'on', 'rebuilding' => 'on', 'stopping' => 'off', 'off' => 'off', 'deleting' => 'ending', 'unknown' => 'unknown']],
                'cpu' => 'server_type.cores', 'memory_mb' => '@memory', 'disk_gb' => 'primary_disk_size', 'price_month' => ['@price', 'money'], 'currency' => ['source'],
            ],
            'parts' => [
                'disks' => ['ask' => $of('volumes'), 'rows' => 'volumes', 'shape' => 'hetzner', 'map' => $common('volume', 'volume') + ['disk_gb' => 'size', 'state' => $used]],
                'balancers' => ['ask' => $of('load_balancers'), 'rows' => 'load_balancers', 'shape' => 'hetzner', 'map' => $common('network', 'load_balancer') + ['state' => ['is' => 'on'], 'price_month' => ['@price', 'money'], 'currency' => ['source']]],
                'addresses' => ['ask' => $of('primary_ips'), 'rows' => 'primary_ips', 'shape' => 'hetzner', 'map' => $common('network', 'primary_ip') + ['state' => $used]],
                'floating' => ['ask' => $of('floating_ips'), 'rows' => 'floating_ips', 'shape' => 'hetzner', 'map' => $common('network', 'floating_ip', 'home_location.name') + ['state' => $used]],
                'certificates' => ['ask' => $of('certificates'), 'rows' => 'certificates', 'map' => array_diff_key($common('certificate', 'certificate'), ['region' => 1]) + ['ends_on' => ['not_valid_after', 'moment']]],
            ],
            'gaps' => [
                'price_month' => 'It is the price of the type before tax as it is offered now, and no bill: backups, addresses, disks and traffic are not in it. A server that was made earlier may cost less.',
                'state' => 'A disk or an address that nothing uses is told as off: it still costs.', 'project_key' => 'Read from a label named project or app.',
            ],
        ],
    ],
    'gaps' => [
        'en' => ['No interface of Hetzner tells a bill or what was used up. Bring the invoice in as a file.', 'Dedicated servers of Hetzner Robot and storage boxes stand elsewhere and are not read.', 'How far a token reaches is not told by Hetzner. Make one with the permission Read.'],
        'ar' => ['لا تذكر أي واجهة لدى Hetzner فاتورةً ولا استهلاكاً. استورد الفاتورة ملفاً.', 'الخوادم المخصصة في Hetzner Robot وصناديق التخزين في مكان آخر ولا تُقرأ.', 'لا يذكر Hetzner مدى صلاحيات الرمز، فأنشئ رمزاً بصلاحية Read.'],
    ],
    'costs' => null,
];
