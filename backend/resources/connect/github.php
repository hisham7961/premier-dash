<?php

declare(strict_types=1);

/**
 * GitHub, read with a fine-grained token that may only read. A repository is a source. Issues and changes stand in one
 * list there; runs, milestones and releases are asked for beside it. Titles of issues and changes, words of a commit,
 * code and everybody's name stay where they are.
 */
$api = 'https://docs.github.com/en/rest';
$as = ['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2026-03-10'];
$of = static fn (string $what, array $query = []): array => ['path' => "/repos/{owner}/{source}{$what}", 'headers' => $as, 'query' => $query + ['per_page' => '{size}'], 'size' => 100];
$pages = ['kind' => 'link', 'words' => ['page', 'per_page', 'state', 'since', 'sort', 'direction', 'created', 'after', 'before']];

return [
    'key' => 'github', 'version' => 1, 'names' => ['en' => 'GitHub', 'ar' => 'جيت هب'],
    'area' => 'technology',
    'api' => ['version' => '2026-03-10', 'read_on' => '2026-12-27', 'documents' => [
        'issues_and_changes' => "{$api}/issues/issues", 'milestones' => "{$api}/issues/milestones", 'runs' => "{$api}/actions/workflow-runs", 'releases' => "{$api}/releases/releases", 'repositories' => "{$api}/search/search", 'limits' => "{$api}/using-the-rest-api/rate-limits-for-the-rest-api",
    ]],
    'settings' => [[
        'key' => 'owner', 'names' => ['en' => 'Owner of the repositories', 'ar' => 'مالك المستودعات'], 'example' => 'invented-company', 'pattern' => '/^[A-Za-z0-9](?:[A-Za-z0-9-]{0,38})$/',
        'says' => ['en' => 'The name of the organization or of the account as it stands in the address of a repository: github.com/name/repository.', 'ar' => 'اسم المؤسسة أو الحساب كما يظهر في عنوان المستودع: github.com/name/repository.'],
    ]],
    'hosts' => ['api.github.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Fine-grained token', 'ar' => 'رمز وصول محدّد الصلاحيات'], 'says' => ['en' => 'Begins with github_pat_. One that begins with ghp_ reaches everything its owner reaches and does not belong here.', 'ar' => 'يبدأ بـ github_pat_. الرمز الذي يبدأ بـ ghp_ يصل إلى كل ما يصل إليه صاحبه ولا مكان له هنا.']]],
        'reads' => ['metadata:read', 'issues:read', 'pull_requests:read', 'actions:read', 'contents:read'], 'refuses' => ['*:write', 'administration:*', 'secrets:*'],
        'how' => [
            'en' => 'On GitHub open Settings, Developer settings, Personal access tokens, Fine-grained tokens, and generate one. Choose the organization as resource owner and Only select repositories. Under Repository permissions set Read-only for Issues, Pull requests, Actions and Contents; Metadata comes by itself. Releases need Contents: this platform asks for no file with it. Choose Read and write nowhere. An organization may have to approve the token first. It costs nothing.',
            'ar' => 'في GitHub افتح Settings ثم Developer settings ثم Personal access tokens ثم Fine-grained tokens وأنشئ رمزاً. اختر المؤسسة مالكاً للموارد ثم Only select repositories. ضمن Repository permissions اختر Read-only لكل من Issues وPull requests وActions وContents، أما Metadata فتُضاف تلقائياً. الإصدارات تحتاج Contents، ولا تطلب هذه المنصة بها أي ملف. لا تختر Read and write في أي مكان. قد يلزم أن توافق المؤسسة على الرمز أولاً. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/user', 'headers' => $as, 'must' => ['id', 'login']],
    'sources' => ['kind' => 'project', 'is_one_everywhere' => false, 'list' => [
        'ask' => ['path' => '/search/repositories', 'headers' => $as, 'query' => ['q' => 'user:{owner} fork:true', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 100],
        'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 1, 'of' => 'total_count', 'of_is' => 'rows'], 'rows' => 'items', 'key' => 'name', 'under' => 'owner', 'name' => 'full_name', 'zone' => ['is' => 'UTC'],
    ]],
    // 5,000 an hour for a token.
    'limits' => ['every_ms' => 750, 'left' => ['header' => 'x-ratelimit-remaining', 'as' => 'left', 'resets' => 'x-ratelimit-reset', 'resets_as' => 'unix'], 'again_after' => 'retry-after'],
    'errors' => ['body' => [['when' => 'errors', 'is' => 'error_inside']]],
    'datasets' => [
        'work_items' => [
            'ask' => $of('/issues', ['state' => 'all', 'since' => '{since}', 'sort' => 'updated', 'direction' => 'asc']), 'pages' => $pages, 'rows' => '',
            'by' => ['kind' => 'changed', 'as' => 'Y-m-d\TH:i:s\Z', 'overlap_minutes' => 60], 'days' => ['back' => 1_825], 'every_minutes' => ['least' => 15, 'usual' => 120], 'zone' => 'UTC', 'shape' => 'github',
            'map' => [
                'key' => 'node_id', 'seen_at' => 'updated_at', 'project_key' => '@project', 'number' => 'number', 'kind' => ['@kind', 'one_of' => ['issue' => 'issue', 'change' => 'change']], 'parent_key' => 'milestone.node_id',
                'state' => ['@state', 'one_of' => ['open' => 'open', 'closed' => 'closed', 'merged' => 'merged', 'not_planned' => 'cancelled', 'duplicate' => 'cancelled']],
                'labels' => ['list_of' => 'labels[*].name'], 'made_at' => 'created_at', 'closed_at' => 'closed_at', 'merged_at' => 'pull_request.merged_at',
            ],
            'parts' => [
                'milestones' => [
                    'ask' => $of('/milestones', ['state' => 'all']), 'by' => ['kind' => 'none'], 'shape' => 'github',
                    'map' => ['key' => 'node_id', 'seen_at' => 'updated_at', 'project_key' => '@project', 'number' => 'number', 'title' => 'title', 'kind' => ['is' => 'milestone'], 'state' => ['state', 'one_of' => ['open' => 'open', 'closed' => 'closed']], 'made_at' => 'created_at', 'due_on' => ['due_on', 'moment'], 'closed_at' => 'closed_at', 'count' => ['sum_of' => ['open_issues', 'closed_issues'], 'integer']],
                ],
                // Asked by the day a run was made. One that waits for somebody or is started anew ends days later, so a week is read again.
                'runs' => [
                    'ask' => $of('/actions/runs', ['created' => '{since}..{until}']), 'pages' => $pages + ['of' => 'total_count', 'of_is' => 'rows'], 'rows' => 'workflow_runs', 'must' => ['total_count'], 'by' => ['kind' => 'changed', 'as' => 'Y-m-d\TH:i:s\Z', 'overlap_minutes' => 10_080, 'on' => 'made_at'], 'days' => ['back' => 400, 'at_once' => 1], 'shape' => 'github',
                    'map' => [
                        'key' => 'node_id', 'seen_at' => 'updated_at', 'project_key' => '@project', 'number' => 'run_number', 'title' => 'name', 'kind' => ['is' => 'run'], 'made_at' => 'created_at',
                        'state' => ['first_of' => ['conclusion', 'status'], 'one_of' => [
                            'success' => 'passed', 'failure' => 'failed', 'timed_out' => 'failed', 'startup_failure' => 'failed', 'cancelled' => 'cancelled', 'neutral' => 'closed', 'skipped' => 'closed', 'stale' => 'closed',
                            'action_required' => 'open', 'queued' => 'open', 'in_progress' => 'open', 'requested' => 'open', 'waiting' => 'open', 'pending' => 'open',
                        ]],
                    ],
                ],
                'releases' => [
                    'ask' => $of('/releases'), 'by' => ['kind' => 'none'], 'shape' => 'github',
                    'map' => ['key' => 'node_id', 'project_key' => '@project', 'title' => ['first_of' => ['name', 'tag_name']], 'version' => 'tag_name', 'kind' => ['is' => 'release'], 'state' => ['draft', 'one_of' => ['true' => 'open', 'false' => 'published']], 'is_prerelease' => ['prerelease', 'flag'], 'made_at' => 'created_at', 'closed_at' => 'published_at'],
                ],
            ],
            'gaps' => [
                'title' => 'The title of an issue or a change is not taken in: people write names and more into it.',
                'count' => 'How many commits there were is told by GitHub only once it has counted them, and it counts anew after each one: they are not read. At a milestone it is all its issues and changes, open and closed.',
                'due_on' => 'Only a milestone has one.',
            ],
        ],
        'resources' => [
            'ask' => ['path' => '/repos/{owner}/{source}', 'headers' => $as], 'pages' => ['kind' => 'none'], 'rows' => '', 'one_row' => true, 'must' => ['node_id', 'name'], 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 360, 'usual' => 1_440],
            'map' => ['key' => 'node_id', 'seen_at' => 'updated_at', 'kind' => ['is' => 'repository'], 'name' => 'full_name', 'project_key' => 'name', 'state' => ['archived', 'one_of' => ['true' => 'ended', 'false' => 'on']], 'made_at' => 'created_at'],
        ],
    ],
    'gaps' => [
        'en' => ['How far a fine-grained token reaches is not told by GitHub. Give one that only reads.', 'No code, no words of a commit, no title of an issue and nobody\'s name is taken in, and no figure about a person is made.', 'Runs are read by the day they were made, 1,000 a day at most: more than that ends the reading as not whole. The last 7 days are read again, so one that ends later than that is seen to have ended with the weekly comparison. What GitHub charges is brought in as a file.', 'The name of a repository is one of its kind only with its owner. After another token or another owner was given, each repository waits until a person gives it to its company once more.'],
        'ar' => ['لا يذكر GitHub مدى صلاحيات الرمز، فأعطِ رمزاً للقراءة فقط.', 'لا تؤخذ الشيفرة ولا نصوص الإيداعات ولا عناوين المسائل ولا اسم أحد، ولا يُحسب رقم عن أي شخص.', 'تُقرأ عمليات التشغيل بحسب يوم إنشائها وبحد أقصى 1,000 في اليوم، وما زاد على ذلك يُنهي القراءة على أنها غير مكتملة. تُعاد قراءة آخر 7 أيام، وما ينتهي بعدها تُعرف نهايته مع المقارنة الأسبوعية. ما يتقاضاه GitHub يُستورد ملفاً.', 'اسم المستودع لا يميّزه إلا مع مالكه. بعد إعطاء رمز آخر أو مالك آخر ينتظر كل مستودع حتى يسنده شخص إلى شركته من جديد.'],
    ],
    'costs' => null,
];
