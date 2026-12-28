<?php

declare(strict_types=1);

/** GitLab.com: counts, milestones, runs and releases of the projects a token of a group reaches. No code, no words and nobody's name. */
$api = 'https://docs.gitlab.com/api';
$of = static fn (string $what, array $query = []): array => ['path' => "/api/v4/projects/{source}/{$what}", 'query' => $query + ['per_page' => '{size}', 'page' => '{page}'], 'size' => 100];
$pages = ['kind' => 'number', 'param' => 'page', 'from' => 1];
// The list is sorted by its last change, and gone on with at the last moment that was seen.
$inOrder = $pages + ['sorted_by' => 'updated_at'];
$since = ['updated_after' => '{since}', 'updated_before' => '{until}', 'order_by' => 'updated_at', 'sort' => 'asc'];
$by = ['kind' => 'changed', 'as' => 'Y-m-d\TH:i:s\Z', 'overlap_minutes' => 60];
$project = ['source_key'];
$none = ['kind' => 'none'];

return [
    'key' => 'gitlab', 'version' => 1, 'names' => ['en' => 'GitLab', 'ar' => 'جيت لاب'],
    'area' => 'technology',
    'api' => ['version' => 'v4', 'read_on' => '2026-12-27', 'documents' => ['issues' => "{$api}/issues/", 'changes' => "{$api}/merge_requests/", 'runs' => "{$api}/pipelines/", 'milestones' => "{$api}/milestones/", 'releases' => "{$api}/releases/", 'projects' => "{$api}/projects/", 'groups' => "{$api}/groups/", 'token' => "{$api}/personal_access_tokens/", 'rights' => 'https://docs.gitlab.com/security/tokens/access_token_scopes/']],
    'settings' => [[
        'key' => 'group', 'names' => ['en' => 'Number of the group', 'ar' => 'رقم المجموعة'], 'example' => '4200001', 'pattern' => '/^\d{1,12}$/',
        'says' => ['en' => 'On the page of the group, behind the three dots, Copy group ID.', 'ar' => 'في صفحة المجموعة خلف النقاط الثلاث، Copy group ID.'],
    ]],
    'hosts' => ['gitlab.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Group access token', 'ar' => 'رمز وصول المجموعة'], 'says' => ['en' => 'Begins with glpat-. Made for this group with the scope read_api and the role Reporter.', 'ar' => 'يبدأ بـ glpat-، ويُنشأ لهذه المجموعة بنطاق read_api ودور Reporter.']]],
        'reads' => ['read_api'], 'refuses' => ['api', 'write_repository', 'write_registry', 'sudo', 'admin_mode', 'create_runner', 'manage_runner', 'k8s_proxy'],
        'granted' => ['path' => '/api/v4/personal_access_tokens/self', 'field' => 'scopes'],
        'how' => [
            'en' => 'On GitLab open the group, Settings, Access tokens, and add a token with the role Reporter and only the scope read_api. Choose a day on which it ends and write it down. GitLab.com offers tokens of a group with a paid plan; without one, a personal token of an account that is Reporter in these projects only does the same. This platform asks for no file and no code with it. It costs nothing.',
            'ar' => 'في GitLab افتح المجموعة ثم Settings ثم Access tokens وأضف رمزاً بدور Reporter وبنطاق read_api وحده. اختر يوم انتهائه ودوّنه. يتيح GitLab.com رموز المجموعات ضمن خطة مدفوعة، ومن دونها يكفي رمز شخصي لحساب دوره Reporter في هذه المشاريع فقط. لا تطلب هذه المنصة به أي ملف ولا شيفرة. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/api/v4/groups/{group}', 'query' => ['with_projects' => 'false'], 'must' => ['id', 'full_path'], 'name' => 'full_path'],
    'sources' => ['kind' => 'project', 'is_one_everywhere' => true, 'list' => [
        'ask' => ['path' => '/api/v4/groups/{group}/projects', 'query' => ['include_subgroups' => 'true', 'simple' => 'true', 'order_by' => 'id', 'sort' => 'asc', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 100],
        'pages' => $pages, 'rows' => '', 'key' => 'id', 'name' => 'path_with_namespace', 'zone' => ['is' => 'UTC'],
    ]],
    'limits' => ['every_ms' => 250, 'left' => ['header' => 'RateLimit-Remaining', 'as' => 'left', 'resets' => 'RateLimit-Reset', 'resets_as' => 'unix'], 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['invalid_token' => 'authority_ended', 'insufficient_scope' => 'not_allowed']]]],
    'datasets' => [
        'work_items' => [
            'ask' => $of('issues', ['scope' => 'all'] + $since), 'pages' => $inOrder, 'rows' => '', 'by' => $by, 'days' => ['back' => 1_825], 'every_minutes' => ['least' => 15, 'usual' => 120], 'zone' => 'UTC',
            'map' => [
                'key' => ['id', 'under' => 'issue'], 'seen_at' => 'updated_at', 'project_key' => $project, 'number' => 'iid', 'kind' => ['is' => 'issue'], 'state' => ['state', 'one_of' => ['opened' => 'open', 'closed' => 'closed']],
                'labels' => ['list_of' => 'labels[*]'], 'made_at' => 'created_at', 'due_on' => ['due_date', 'day'], 'closed_at' => 'closed_at',
            ],
            'parts' => [
                'changes' => [
                    'ask' => $of('merge_requests', ['scope' => 'all', 'state' => 'all'] + $since), 'by' => $by,
                    'map' => [
                        'key' => ['id', 'under' => 'change'], 'seen_at' => 'updated_at', 'project_key' => $project, 'number' => 'iid', 'kind' => ['is' => 'change'], 'state' => ['state', 'one_of' => ['opened' => 'open', 'closed' => 'closed', 'locked' => 'open', 'merged' => 'merged']],
                        'labels' => ['list_of' => 'labels[*]'], 'made_at' => 'created_at', 'closed_at' => 'closed_at', 'merged_at' => 'merged_at',
                    ],
                ],
                'milestones' => [
                    'ask' => $of('milestones'), 'pages' => $pages, 'by' => $none,
                    'map' => ['key' => ['id', 'under' => 'milestone'], 'seen_at' => 'updated_at', 'project_key' => $project, 'number' => 'iid', 'title' => 'title', 'kind' => ['is' => 'milestone'], 'state' => ['state', 'one_of' => ['active' => 'open', 'closed' => 'closed']], 'made_at' => 'created_at', 'due_on' => ['due_date', 'day']],
                ],
                'runs' => [
                    'ask' => $of('pipelines', $since), 'by' => $by,
                    'map' => [
                        'key' => ['id', 'under' => 'run'], 'seen_at' => 'updated_at', 'project_key' => $project, 'number' => 'iid', 'kind' => ['is' => 'run'], 'made_at' => 'created_at',
                        'state' => ['status', 'one_of' => ['success' => 'passed', 'failed' => 'failed', 'canceled' => 'cancelled', 'canceling' => 'cancelled', 'skipped' => 'closed'] + array_fill_keys(['created', 'waiting_for_resource', 'preparing', 'waiting_for_callback', 'pending', 'running', 'manual', 'scheduled'], 'open')],
                    ],
                ],
                'releases' => [
                    'ask' => $of('releases'), 'pages' => $pages, 'by' => $none,
                    'map' => ['key' => ['tag_name', 'under' => 'release'], 'project_key' => $project, 'title' => ['first_of' => ['name', 'tag_name']], 'version' => 'tag_name', 'kind' => ['is' => 'release'], 'state' => ['is' => 'published'], 'made_at' => 'created_at', 'closed_at' => 'released_at'],
                ],
            ],
            'gaps' => [
                'title' => 'The title of an issue or a change is not taken in: people write names and more into it.', 'parent_key' => 'To which milestone an issue belongs is not kept.', 'due_on' => 'A change has none.',
                'count' => 'How many commits there were is not read.', 'is_prerelease' => 'GitLab does not tell. A release planned for later bears the day it is to come out.',
            ],
        ],
        'resources' => [
            'ask' => ['path' => '/api/v4/projects/{source}'], 'pages' => $none, 'rows' => '', 'one_row' => true, 'must' => ['id', 'path_with_namespace'], 'by' => $none, 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'UTC',
            'map' => ['key' => 'id', 'kind' => ['is' => 'repository'], 'name' => 'path_with_namespace', 'project_key' => $project, 'state' => ['archived', 'one_of' => ['true' => 'ended', 'false' => 'on']], 'made_at' => 'created_at'],
        ],
    ],
    'gaps' => [
        'en' => ['Only projects on gitlab.com. A GitLab on a server of one\'s own is not read.', 'No code, no words of a commit, no title of an issue and nobody\'s name is taken in, and no figure about a person is made.', 'What GitLab charges is brought in as a file.'],
        'ar' => ['مشاريع gitlab.com فقط. لا يُقرأ GitLab على خادم خاص.', 'لا تؤخذ الشيفرة ولا نصوص الإيداعات ولا عناوين المسائل ولا اسم أحد، ولا يُحسب رقم عن أي شخص.', 'ما يتقاضاه GitLab يُستورد ملفاً.'],
    ],
    'costs' => null,
];
