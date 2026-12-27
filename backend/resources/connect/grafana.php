<?php

declare(strict_types=1);

/** Grafana on the owner's own server: when a rule for alerts began to alert and when it stopped, out of the steps Grafana keeps of it. */
$docs = 'https://grafana.com/docs/grafana/latest';

return [
    'key' => 'grafana', 'version' => 1, 'names' => ['en' => 'Grafana', 'ar' => 'جرافانا'],
    'area' => 'technology',
    'api' => ['version' => '1', 'read_on' => '2026-12-27', 'documents' => [
        'steps' => "{$docs}/developer-resources/api-reference/http-api/api-legacy/annotations/", 'history' => "{$docs}/alerting/monitor-status/view-alert-state-history/", 'keys' => "{$docs}/administration/service-accounts/", 'rights' => "{$docs}/administration/roles-and-permissions/",
    ]],
    'settings' => [['key' => 'server', 'is' => 'host', 'names' => ['en' => 'Name of the server Grafana runs on', 'ar' => 'اسم الخادم الذي يعمل عليه Grafana'], 'says' => ['en' => 'Without https:// and without a port. It must answer over https at port 443.', 'ar' => 'من دون https:// ومن دون منفذ. يجب أن يجيب عبر https على المنفذ 443.'], 'example' => 'grafana.my-company.example']],
    'hosts' => ['{own:server}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Token of a service account', 'ar' => 'رمز حساب خدمة'], 'says' => ['en' => 'Begins with glsa_.', 'ar' => 'يبدأ بـ glsa_.']]],
        'reads' => ['annotations:read'], 'refuses' => ['*:write', '*:create', '*:delete', 'Editor', 'Admin'],
        'how' => [
            'en' => 'In Grafana open Administration, Users and access, Service accounts, and add one with the role Viewer. Where Grafana offers single permissions, choose the role None and give it only annotations:read. Add a token with an end and copy it. It costs nothing. A second person approves the name of the server here.',
            'ar' => 'في Grafana افتح Administration ثم Users and access ثم Service accounts وأضف حسابًا بدور Viewer. حيث يتيح Grafana صلاحيات مفردة اختر الدور None وامنحه annotations:read فقط. أضف رمزًا له تاريخ انتهاء وانسخه. لا رسوم على ذلك. يعتمد شخص ثانٍ اسم الخادم هنا.',
        ],
    ],
    'probe' => ['path' => '/api/org', 'must' => ['id', 'name'], 'name' => 'name'],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'server'], 'name' => 'name', 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 1_000, 'again_after' => 'Retry-After'],
    // Grafana has no pages here. An answer that is as long as it may be is not whole, and is told as such.
    'errors' => ['body' => [['when' => '[4999].id', 'is' => 'error_inside'], ['when' => 'messageId', 'is' => 'error_inside', 'says' => 'messageId']]],
    'datasets' => [
        'incidents' => [
            'ask' => ['path' => '/api/annotations', 'query' => ['type' => 'alert', 'from' => '{since}', 'to' => '{until}', 'limit' => '{size}'], 'size' => 5_000], 'pages' => ['kind' => 'none'], 'rows' => '', 'one_row' => 'list',
            // The end of an incident is of use only with its beginning: the last 30 days are read again each time.
            'by' => ['kind' => 'changed', 'as' => 'ms', 'overlap_minutes' => 43_200], 'days' => ['back' => 60], 'every_minutes' => ['least' => 15, 'usual' => 60], 'zone' => 'UTC', 'shape' => 'grafana',
            'map' => [
                'key' => ['join' => ['uid', 'began']], 'kind' => ['is' => 'other'], 'severity' => ['is' => 'unknown'], 'state' => ['state', 'one_of' => ['open' => 'open', 'closed' => 'closed']],
                'service_key' => 'uid', 'code' => 'name', 'opened_at' => ['began', 'moment:ms'], 'closed_at' => ['ended', 'moment:ms'], 'count' => 'count',
            ],
            'gaps' => [
                'kind' => 'Grafana does not say what a rule is about: its name stands as the code.', 'severity' => 'The labels of a rule are not told with its steps.', 'closed_at' => 'An incident that lasts longer than 30 days stays open until its time is read once more.',
                'count' => 'How many things under the rule alerted before all were well again.',
            ],
        ],
    ],
    'gaps' => [
        'en' => ['Only where Grafana writes the steps of its alerts as annotations. Where it is set to keep them in Loki alone, there is nothing to read here.', 'A step to no data or to an error is no incident: then nobody was watching.', 'Dashboards and what they show are not read. Connect Prometheus for how long a service was up.'],
        'ar' => ['فقط حيث يكتب Grafana خطوات تنبيهاته كتعليقات. إن كان يحفظها في Loki وحده فلا شيء يُقرأ هنا.', 'الانتقال إلى انعدام البيانات أو إلى خطأ ليس حادثًا، فعندها لم يكن أحد يراقب.', 'لا تُقرأ لوحات المتابعة ولا ما تعرضه. اربط Prometheus لمعرفة مدة عمل الخدمة.'],
    ],
    'costs' => null,
];
