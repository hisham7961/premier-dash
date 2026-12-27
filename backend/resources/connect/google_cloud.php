<?php

declare(strict_types=1);

/**
 * Google Cloud: costs from the export of the billing account into BigQuery, which is the only place Google tells them,
 * and the servers and disks of one project. Of a server only the fields named are asked for: its metadata can hold keys.
 */
$d = 'https://docs.cloud.google.com';
$scopes = ['https://www.googleapis.com/auth/bigquery.readonly', 'https://www.googleapis.com/auth/compute.readonly'];
$of = static fn (string $what, string $fields): array => ['host' => 'compute.googleapis.com', 'path' => "/compute/v1/projects/{project}/aggregated/{$what}", 'query' => ['maxResults' => '{size}', 'pageToken' => '{cursor}', 'returnPartialSuccess' => 'false', 'fields' => "kind,nextPageToken,unreachables,items/*/{$what}(id,name,status,zone,creationTimestamp,labels,{$fields})"], 'size' => 500];
$project = ['first_of' => ['labels.project', 'labels.app']];

return [
    'key' => 'google_cloud', 'version' => 1, 'names' => ['en' => 'Google Cloud', 'ar' => 'جوجل كلاود'],
    'area' => 'technology',
    'api' => ['version' => 'v2', 'read_on' => '2026-12-27', 'documents' => [
        'costs' => "{$d}/billing/docs/how-to/export-data-bigquery-tables/standard-usage", 'export' => "{$d}/billing/docs/how-to/export-data-bigquery-setup", 'asking' => "{$d}/bigquery/docs/reference/rest/v2/jobs/query", 'price_of_asking' => 'https://cloud.google.com/bigquery/pricing',
        'servers' => "{$d}/compute/docs/reference/rest/v1/instances/aggregatedList", 'disks' => "{$d}/compute/docs/reference/rest/v1/disks",
    ]],
    'settings' => [
        ['key' => 'project', 'names' => ['en' => 'Project ID', 'ar' => 'معرّف المشروع'], 'example' => 'invented-project', 'pattern' => '/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/', 'says' => ['en' => 'The project that holds the export of the costs and whose servers are read.', 'ar' => 'المشروع الذي يحوي تصدير التكاليف وتُقرأ خوادمه.']],
        ['key' => 'dataset', 'names' => ['en' => 'BigQuery dataset of the export', 'ar' => 'مجموعة بيانات BigQuery للتصدير'], 'example' => 'billing', 'pattern' => '/^[A-Za-z0-9_]{1,100}$/', 'says' => ['en' => 'As chosen under Billing, Billing export.', 'ar' => 'كما اخترتها ضمن Billing ثم Billing export.']],
        ['key' => 'table', 'names' => ['en' => 'Table of the export', 'ar' => 'جدول التصدير'], 'example' => 'gcp_billing_export_v1_0A1B2C_3D4E5F_6A7B8C', 'pattern' => '/^gcp_billing_export_v1_[A-Z0-9]{6}_[A-Z0-9]{6}_[A-Z0-9]{6}$/', 'says' => ['en' => 'The standard table. It begins with gcp_billing_export_v1_.', 'ar' => 'الجدول القياسي، ويبدأ بـ gcp_billing_export_v1_.']],
        ['key' => 'place', 'names' => ['en' => 'Location of the dataset', 'ar' => 'موقع مجموعة البيانات'], 'example' => 'EU', 'pattern' => '/^(?:EU|US|[a-z]+-[a-z]+[0-9]{1,2})$/', 'says' => ['en' => 'EU, US or a region such as me-central1. It is shown with the dataset.', 'ar' => 'EU أو US أو منطقة مثل me-central1، ويظهر مع مجموعة البيانات.']],
        ['key' => 'billed_in', 'names' => ['en' => 'Currency of the billing account', 'ar' => 'عملة حساب الفوترة'], 'example' => 'USD', 'is' => 'currency', 'says' => ['en' => 'As it stands under Billing, Account management.', 'ar' => 'كما تظهر ضمن Billing ثم Account management.']],
    ],
    'hosts' => ['bigquery.googleapis.com', 'compute.googleapis.com', 'oauth2.googleapis.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'email', 'names' => ['en' => 'client_email of the service account', 'ar' => 'client_email لحساب الخدمة']],
            ['key' => 'private_key', 'names' => ['en' => 'private_key of the service account', 'ar' => 'private_key لحساب الخدمة']],
        ],
        'reads' => $scopes, 'refuses' => ['https://www.googleapis.com/auth/bigquery', 'https://www.googleapis.com/auth/compute', 'https://www.googleapis.com/auth/cloud-platform'],
        'assertion' => ['kind' => 'jwt_rs256', 'claims' => ['iss' => '{secret:email}', 'scope' => implode(' ', $scopes), 'aud' => 'https://oauth2.googleapis.com/token'], 'key' => 'private_key'],
        'ask' => ['host' => 'oauth2.googleapis.com', 'path' => '/token', 'body' => ['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => '{assertion}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'how' => [
            'en' => 'In the Google Cloud console open Billing, Billing export, and switch on the standard usage cost export into a BigQuery dataset. Make a service account in the same project and give it the roles BigQuery Job User and Compute Viewer on the project, and BigQuery Data Viewer on that dataset alone. Make a key for it as JSON and copy client_email and private_key here. Google bills questions to BigQuery by what they read, the first 1 TiB of a month is free: asking for costs stays off until a budget for it is approved.',
            'ar' => 'في لوحة Google Cloud افتح Billing ثم Billing export وفعّل تصدير تكاليف الاستخدام القياسي إلى مجموعة بيانات في BigQuery. أنشئ حساب خدمة في المشروع نفسه وامنحه دوري BigQuery Job User وCompute Viewer على المشروع، ودور BigQuery Data Viewer على مجموعة البيانات تلك وحدها. أنشئ له مفتاحًا بصيغة JSON وانسخ client_email وprivate_key إلى هنا. تحتسب جوجل أسئلة BigQuery بحسب ما تقرؤه وأول 1 تيبيبايت في الشهر مجاني، لذلك يبقى السؤال عن التكاليف متوقفًا حتى تُعتمد له ميزانية.',
        ],
    ],
    'probe' => ['host' => 'bigquery.googleapis.com', 'path' => '/bigquery/v2/projects/{project}/datasets/{dataset}/tables/{table}', 'query' => ['fields' => 'id,type,tableReference'], 'must' => ['id']],
    'sources' => ['kind' => 'project', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'project'], 'name' => ['setting' => 'project'], 'currency' => ['setting' => 'billed_in'], 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [
        ['when' => 'error.status', 'is' => 'error_inside', 'says' => 'error.status', 'words' => ['UNAUTHENTICATED' => 'authority_ended', 'PERMISSION_DENIED' => 'not_allowed', 'RESOURCE_EXHAUSTED' => 'too_fast', 'INVALID_ARGUMENT' => 'bad_question', 'NOT_FOUND' => 'gone', 'UNAVAILABLE' => 'their_fault', 'INTERNAL' => 'their_fault']],
        // It went on working after it answered, and what it gave is no answer yet.
        ['when' => 'jobComplete', 'in' => [false], 'is' => 'their_fault'],
        // Zones that did not answer: a list without them is not whole.
        ['when' => 'unreachables', 'is' => 'their_fault'],
    ]],
    'datasets' => [
        'cost_lines' => [
            'ask' => [
                'method' => 'POST', 'host' => 'bigquery.googleapis.com', 'path' => '/bigquery/v2/projects/{project}/queries', 'size' => 50_000,
                'reading' => 'It answers one question that begins with SELECT, with a right that cannot write: https://docs.cloud.google.com/bigquery/docs/reference/rest/v2/jobs/query',
                'body' => [
                    'query' => 'SELECT CAST(DATE(usage_start_time) AS STRING), invoice.month, service.description, project.id, cost_type, currency, CAST(SUM(CAST(cost AS NUMERIC)) AS STRING),'
                        .' CAST(SUM(IFNULL((SELECT SUM(CAST(c.amount AS NUMERIC)) FROM UNNEST(credits) AS c), 0)) AS STRING) FROM `{project}.{dataset}.{table}`'
                        .' WHERE usage_start_time >= TIMESTAMP(@since) AND usage_start_time < TIMESTAMP(@until) GROUP BY 1, 2, 3, 4, 5, 6 ORDER BY 1, 2, 3, 4, 5, 6',
                    'parameterMode' => 'NAMED', 'queryParameters' => [['name' => 'since', 'parameterType' => ['type' => 'DATE'], 'parameterValue' => ['value' => '{since}']], ['name' => 'until', 'parameterType' => ['type' => 'DATE'], 'parameterValue' => ['value' => '{until}']]],
                    'useLegacySql' => false, 'location' => '{place}', 'maxResults' => '{size}', 'timeoutMs' => 60_000, 'maximumBytesBilled' => '10737418240',
                ],
            ],
            // Never more than one page: what does not fit into it ends as not whole.
            'pages' => ['kind' => 'none', 'of' => 'totalRows', 'of_is' => 'rows'], 'rows' => 'rows', 'rows_may_miss' => true, 'must' => ['totalRows'],
            'by' => ['kind' => 'day', 'overlap_days' => 35, 'until' => 'after'], 'days' => ['back' => 1_095, 'at_once' => 31], 'every_minutes' => ['least' => 720, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'google_cloud',
            'costs' => ['each' => ['amount' => '0.10', 'currency' => 'USD'], 'en' => 'Google bills what a question to BigQuery reads, after the first 1 TiB of a month. One question here may read 10 GiB at most, which is about 0.06 US dollars at 6.25 for a TiB. Each is counted as 0.10, because some regions cost more.', 'ar' => 'تحتسب جوجل ما يقرؤه السؤال في BigQuery بعد أول 1 تيبيبايت في الشهر. لا يقرأ السؤال هنا أكثر من 10 جيبيبايت، أي نحو 0.06 دولار أمريكي بسعر 6.25 للتيبيبايت. ويُحسب كل سؤال بقيمة 0.10 لأن السعر أعلى في بعض المناطق.'],
            'map' => [
                'key' => ['join' => ['day', 'month', 'service', 'of_project', 'currency', 'type', 'kind']], 'on_day' => ['day', 'day'], 'service' => 'service', 'project_key' => 'project', 'amount' => ['amount', 'money'], 'currency' => 'currency', 'bill' => 'month',
                'category' => ['category', 'one_of' => array_combine($categories = ['compute', 'storage', 'network', 'database', 'ai', 'tool', 'support', 'tax', 'credit', 'other'], $categories)],
                'kind' => ['kind', 'one_of' => ['regular' => 'usage', 'rounding_error' => 'usage', 'adjustment' => 'refund', 'tax' => 'tax', 'credit' => 'credit']],
            ],
            'gaps' => [
                'is_estimate' => 'Google does not mark a day as final. Costs can arrive some days late, so the last 35 days are read again.', 'used' => 'Units differ inside a service and are not added up.',
                'bill' => 'It is the month of the invoice, not its number.',
            ],
        ],
        'resources' => [
            'ask' => $of('instances', 'machineType'), 'pages' => ['kind' => 'cursor', 'param' => 'pageToken', 'next' => 'nextPageToken'], 'rows' => '', 'one_row' => true, 'must' => ['kind'], 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC', 'shape' => 'google_cloud',
            'map' => [
                'key' => ['id', 'under' => 'instance'], 'kind' => ['is' => 'server'], 'name' => 'name', 'project_key' => $project, 'region' => '@zone', 'made_at' => 'creationTimestamp',
                'state' => ['status', 'one_of' => ['PROVISIONING' => 'on', 'STAGING' => 'on', 'RUNNING' => 'on', 'REPAIRING' => 'on', 'PENDING' => 'on', 'PENDING_STOP' => 'on', 'STOPPING' => 'off', 'SUSPENDING' => 'off', 'SUSPENDED' => 'off', 'TERMINATED' => 'off', 'STOPPED' => 'off', 'DEPROVISIONING' => 'ending']],
            ],
            'parts' => ['disks' => [
                'ask' => $of('disks', 'sizeGb,users'), 'shape' => 'google_cloud',
                'map' => ['key' => ['id', 'under' => 'disk'], 'kind' => ['is' => 'volume'], 'name' => 'name', 'project_key' => $project, 'region' => '@zone', 'made_at' => 'creationTimestamp', 'disk_gb' => 'sizeGb', 'state' => ['@used', 'one_of' => ['used' => 'on', 'free' => 'off']]],
            ]],
            'gaps' => ['cpu' => 'Google tells the type of a machine and not its size.', 'memory_mb' => 'Told only with the type of a machine.', 'price_month' => 'No price stands beside a server. What it costs is in the costs.', 'state' => 'A disk that no server uses is told as off: it still costs.', 'project_key' => 'Read from a label named project or app.'],
        ],
    ],
    'gaps' => [
        'en' => ['Costs begin on the day the export was switched on; Google fills in the month before at most.', 'The costs are those of the whole billing account, servers and disks those of one project.', 'Databases, clusters and buckets are not listed. What they cost stands with the costs.'],
        'ar' => ['تبدأ التكاليف من يوم تفعيل التصدير، وتضيف جوجل الشهر السابق له على الأكثر.', 'التكاليف لحساب الفوترة كله، أما الخوادم والأقراص فلمشروع واحد.', 'لا تُسرد قواعد البيانات ولا العناقيد ولا الحاويات، أما تكلفتها فتظهر مع التكاليف.'],
    ],
    'costs' => null,
];
