<?php

declare(strict_types=1);

/** Sentry: how many errors each project had by day, what the plan was used for, and which errors are open. What stands in an error is never read. */
$api = 'https://docs.sentry.io/api';
$stats = static fn (array $more): array => ['path' => '/api/0/organizations/{organization}/stats_v2/', 'query' => ['field' => 'sum(quantity)', 'category' => 'error', 'interval' => '1d', 'start' => '{since}T00:00:00Z', 'end' => '{until}T23:59:59Z', 'project' => '-1'] + $more];
// By project Sentry tells one sum for the whole time asked, so each day is a question of its own.
$days = ['pages' => ['kind' => 'none'], 'rows' => 'groups', 'must' => ['groups', 'intervals'], 'by' => ['kind' => 'day', 'overlap_days' => 2], 'days' => ['back' => 90, 'at_once' => 1], 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC'];
$pages = ['kind' => 'link', 'words' => ['cursor', 'per_page', 'limit', 'query', 'sort', 'statsPeriod', 'project', 'collapse']];
$count = 'totals."sum(quantity)"';

return [
    'key' => 'sentry', 'version' => 1, 'names' => ['en' => 'Sentry', 'ar' => 'سنتري'],
    'area' => 'technology',
    'api' => ['version' => '0', 'read_on' => '2026-12-27', 'documents' => ['counts' => "{$api}/organizations/retrieve-event-counts-for-an-organization-v2/", 'errors' => "{$api}/events/list-an-organizations-issues/", 'projects' => "{$api}/organizations/list-an-organizations-projects/", 'pages' => "{$api}/pagination/", 'limits' => "{$api}/ratelimits/", 'keys' => "{$api}/auth/", 'rights' => "{$api}/permissions/"]],
    'settings' => [
        ['key' => 'organization', 'names' => ['en' => 'Organisation slug', 'ar' => 'الاسم المختصر للمؤسسة'], 'example' => 'invented-company', 'pattern' => '/^[a-z0-9][a-z0-9-]{0,63}$/', 'says' => ['en' => 'Under Settings, General Settings.', 'ar' => 'ضمن Settings ثم General Settings.']],
        ['key' => 'region', 'names' => ['en' => 'Where the data is kept', 'ar' => 'مكان حفظ البيانات'], 'one_of' => ['us.sentry.io', 'de.sentry.io'], 'says' => ['en' => 'us for the United States, de for the European Union. It stands in the General Settings of the organisation.', 'ar' => 'us للولايات المتحدة وde للاتحاد الأوروبي. يظهر في الإعدادات العامة للمؤسسة.']],
    ],
    'hosts' => ['{region}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Token of an internal integration', 'ar' => 'رمز تكامل داخلي']]],
        'reads' => ['org:read', 'project:read', 'event:read'], 'refuses' => ['*:write', '*:admin', 'project:releases', 'org:ci'],
        'how' => [
            'en' => 'In Sentry open Settings, Developer Settings, Custom Integrations, and create an internal integration. Choose Read for Organization, for Project and for Issue & Event, leave everything else at No Access, and give it no webhook. Copy the token it shows. It costs nothing.',
            'ar' => 'في Sentry افتح Settings ثم Developer Settings ثم Custom Integrations وأنشئ تكاملاً داخلياً. اختر Read لكل من Organization وProject وIssue & Event واترك الباقي على No Access ولا تضف webhook. انسخ الرمز المعروض. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/api/0/organizations/{organization}/projects/', 'query' => ['per_page' => '1'], 'must' => ['[0].id']],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'organization'], 'name' => ['setting' => 'organization'], 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 500, 'left' => ['header' => 'X-Sentry-Rate-Limit-Remaining', 'as' => 'left', 'resets' => 'X-Sentry-Rate-Limit-Reset', 'resets_as' => 'unix'], 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'detail', 'is' => 'error_inside', 'says' => 'detail.code']]],
    'datasets' => [
        'service_checks' => [
            'ask' => $stats(['groupBy' => ['project'], 'outcome' => 'accepted']),
            'map' => ['key' => ['join' => ['$.intervals[0]', 'by.project']], 'on_day' => ['$.intervals[0]', 'moment'], 'service_key' => 'by.project', 'project_key' => 'by.project', 'errors' => $count],
            'gaps' => ['up_seconds' => 'Sentry counts errors and does not watch whether a service answers.', 'errors' => 'Only what Sentry took in. What it turned away stands with the usage.', 'name' => 'Told with the projects.'],
        ] + $days,
        'usage_days' => [
            'ask' => $stats(['groupBy' => ['project', 'outcome']]),
            'map' => [
                'key' => ['join' => ['$.intervals[0]', 'by.project', 'by.outcome']], 'on_day' => ['$.intervals[0]', 'moment'], 'project_key' => 'by.project', 'value' => $count, 'unit' => ['is' => 'errors'],
                'measure' => 'by.outcome',
            ],
            'gaps' => ['limit' => 'The size of the plan is not told.', 'measure' => 'What became of an error: accepted, filtered, over the limit, invalid or not sent. Traces, replays and files are counted by Sentry on their own.'],
        ] + $days,
        'incidents' => [
            'ask' => ['path' => '/api/0/organizations/{organization}/issues/', 'query' => ['query' => '', 'project' => '-1', 'statsPeriod' => '90d', 'sort' => 'date', 'limit' => '{size}', 'collapse' => 'stats'], 'size' => 100], 'pages' => $pages, 'rows' => '',
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'kind' => ['is' => 'errors'], 'severity' => ['level', 'one_of' => ['fatal' => 'critical', 'error' => 'high', 'warning' => 'medium', 'info' => 'low', 'debug' => 'low', 'sample' => 'low']], 'state' => ['status', 'one_of' => ['unresolved' => 'open', 'resolved' => 'closed', 'ignored' => 'watched']],
                'service_key' => 'project.id', 'project_key' => 'project.id', 'opened_at' => ['firstSeen', 'moment'], 'count' => 'lifetime.count', 'code' => 'shortId',
            ],
            'gaps' => ['closed_at' => 'Sentry does not tell in this list when an error was closed.', 'state' => 'Only errors that came in the last 90 days are read. One that stays away longer keeps the state it had.', 'severity' => 'It is the level the program itself gave.'],
        ],
        'resources' => [
            'ask' => ['path' => '/api/0/organizations/{organization}/projects/', 'query' => ['per_page' => '{size}'], 'size' => 100], 'pages' => $pages, 'rows' => '', 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'UTC',
            'map' => ['key' => 'id', 'kind' => ['is' => 'app'], 'name' => 'name', 'made_at' => ['dateCreated', 'moment'], 'project_key' => 'id'],
            'gaps' => ['state' => 'Not told.', 'price_month' => 'Not told.'],
        ],
    ],
    'gaps' => [
        'en' => ['The title of an error, its text, where in the code it came from and whom it touched are never read.', 'Counts reach back 90 days.', 'The bill of Sentry has no interface. Bring it in as a file.'],
        'ar' => ['لا يُقرأ أبداً عنوان الخطأ ولا نصه ولا موضعه في الشيفرة ولا من تأثر به.', 'ترجع الأعداد 90 يوماً إلى الوراء.', 'لا واجهة لفاتورة Sentry، فاستوردها ملفاً.'],
    ],
    'costs' => null,
];
