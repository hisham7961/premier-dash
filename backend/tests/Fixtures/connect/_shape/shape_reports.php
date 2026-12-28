<?php

declare(strict_types=1);

/** An invented platform that makes a report first: one lies packed where its documentation says, one where only the end of the name is known. */
$waits = static fn (string $of): array => [
    'ask' => ['path' => '/v1/reports/{report}', 'headers' => ['Account' => '{source}'], 'query' => ['of' => $of]], 'state' => 'report.state',
    'ready' => ['done'], 'works' => ['queued', 'writing'], 'failed' => ['broken'], 'again_after' => 60, 'most_minutes' => 240,
];

return [
    'key' => 'shape_reports', 'version' => 1, 'names' => ['en' => 'Invented reports', 'ar' => 'تقارير مُختلقة'], 'area' => 'marketing',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-27', 'documents' => ['reports' => 'https://docs.shape-reports.example/reports']],
    'hosts' => ['api.shape-reports.example'],
    'auth' => ['kind' => 'bearer', 'secrets' => [['key' => 'token', 'names' => ['en' => 'Key', 'ar' => 'المفتاح']]], 'reads' => ['reports:read'], 'refuses' => ['*:write'],
        'how' => ['en' => 'Make a key that reads reports.', 'ar' => 'أنشئ مفتاحاً لقراءة التقارير.']],
    'probe' => ['path' => '/v1/me', 'must' => ['id'], 'name' => 'name'],
    'sources' => ['kind' => 'ad_account', 'one' => ['key' => 'id', 'name' => 'name', 'currency' => 'currency', 'zone' => 'zone']],
    'limits' => ['every_ms' => 0, 'again_after' => 'Retry-After'],
    'errors' => [],
    'datasets' => [
        'ad_days' => [
            'made' => [
                'asks' => ['number' => 'report.number', 'ask' => ['method' => 'POST', 'path' => '/v1/reports', 'headers' => ['Account' => '{source}'], 'reading' => 'It writes a report of days that are over and changes nothing: https://docs.shape-reports.example/reports',
                    'body' => ['of' => 'days', 'from' => ['y' => '{since_year}', 'm' => '{since_month}', 'd' => '{since_day}'], 'to' => '{until}']]],
                'waits' => $waits('days'),
                'lies_at' => [
                    'address' => 'report.address', 'may_be_none' => true, 'storage' => ['files.shape-reports.example' => 'https://docs.shape-reports.example/reports#files'],
                    'packed' => 'zip', 'as' => 'csv', 'columns' => ['Day', 'Campaign', 'Name', 'Spend', 'Shown', 'Clicks'], 'day' => 'Day', 'below' => ['Total', 'Invented Reports'], 'most_bytes' => 4_194_304,
                ],
            ],
            'by' => ['kind' => 'day', 'overlap_days' => 2, 'as' => 'day'], 'days' => ['back' => 90, 'at_once' => 30], 'keeps' => true,
            'map' => ['key' => ['join' => ['Day', 'Campaign']], 'on_day' => 'Day', 'campaign_key' => 'Campaign', 'currency' => ['source'], 'spend' => ['Spend', 'money'], 'shown' => 'Shown', 'clicks' => 'Clicks'],
        ],
        'campaigns' => [
            'made' => [
                'asks' => ['number' => 'report.number', 'ask' => ['method' => 'POST', 'path' => '/v1/reports', 'headers' => ['Account' => '{source}'], 'reading' => 'It writes a list and changes nothing: https://docs.shape-reports.example/reports', 'body' => ['of' => 'campaigns']]],
                'waits' => $waits('campaigns'),
                'lies_at' => [
                    'address' => 'report.parts[0].address', 'alone_in' => 'report.parts', 'family' => ['shape-cloud.example' => 'https://docs.shape-reports.example/reports#cloud'],
                    'packed' => 'gzip', 'as' => 'json', 'columns' => ['campaign.id', 'campaign.name', 'state'],
                ],
            ],
            'by' => ['kind' => 'none'], 'whole' => true,
            'map' => ['key' => '"campaign.id"', 'level' => ['is' => 'campaign'], 'name' => '"campaign.name"', 'state' => ['state', 'one_of' => ['active' => 'on', 'paused' => 'paused']], 'currency' => ['source']],
        ],
    ],
    'costs' => null,
];
