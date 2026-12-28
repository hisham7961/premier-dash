<?php

declare(strict_types=1);

/**
 * Telemetry of one's own, read from a Prometheus on the owner's own server: how many minutes of a day each thing was
 * watched, and in how many of them it answered. Where the blackbox exporter looks at it from outside, that is what counts;
 * and what an Uptime Kuma tells this Prometheus is read with it, but for the minutes it calls pending or maintenance.
 */
$docs = 'https://prometheus.io/docs';
$by = '(job, instance, monitor_name, project)';
// Midnight itself and every minute up to the next one, in every version of Prometheus: 1,440 looks.
$seen = "(min by {$by} ((up unless on (job, instance) probe_success) or probe_success or (monitor_status < 2)))[1d:1m] offset -86399s";

return [
    'key' => 'own_telemetry', 'version' => 1, 'names' => ['en' => 'Own telemetry (Prometheus)', 'ar' => 'القياس الخاص (Prometheus)'],
    'area' => 'technology',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-27', 'documents' => [
        'asking' => "{$docs}/prometheus/latest/querying/api/", 'words' => "{$docs}/prometheus/latest/querying/basics/", 'functions' => "{$docs}/prometheus/latest/querying/functions/", 'up' => "{$docs}/concepts/jobs_instances/", 'from_outside' => "{$docs}/guides/multi-target-exporter/", 'right' => "{$docs}/guides/basic-auth/",
        'uptime_kuma' => 'https://raw.githubusercontent.com/louislam/uptime-kuma/master/server/prometheus.js',
    ]],
    'settings' => [['key' => 'server', 'is' => 'host', 'names' => ['en' => 'Name of the server Prometheus runs on', 'ar' => 'اسم الخادم الذي يعمل عليه Prometheus'], 'says' => ['en' => 'Without https:// and without a port. It must answer over https at port 443.', 'ar' => 'من دون https:// ومن دون منفذ. يجب أن يجيب عبر https على المنفذ 443.'], 'example' => 'metrics.my-company.example']],
    'hosts' => ['{own:server}'],
    'auth' => [
        'kind' => 'basic',
        'secrets' => [['key' => 'user', 'names' => ['en' => 'User name', 'ar' => 'اسم المستخدم']], ['key' => 'password', 'names' => ['en' => 'Password', 'ar' => 'كلمة المرور']]],
        'reads' => ['query'], 'refuses' => ['web.enable-admin-api', 'web.enable-lifecycle'],
        'how' => [
            'en' => 'In the web configuration file of Prometheus add a user for this platform under basic_auth_users, with a long password of its own, and serve it over https. Leave --web.enable-admin-api and --web.enable-lifecycle switched off, as they are from the start: without them this interface can only be asked. It costs nothing. A second person approves the name of the server here.',
            'ar' => 'في ملف إعداد الويب لـ Prometheus أضف مستخدماً لهذه المنصة ضمن basic_auth_users بكلمة مرور طويلة خاصة به، وقدّم الخدمة عبر https. اترك ‎--web.enable-admin-api و‎--web.enable-lifecycle معطّلين كما هما افتراضياً، فمن دونهما لا يمكن إلا سؤال هذه الواجهة. لا رسوم على ذلك. يعتمد شخص ثانٍ اسم الخادم هنا.',
        ],
    ],
    'probe' => ['path' => '/api/v1/query', 'query' => ['query' => 'count(up)'], 'must' => ['status', 'data.resultType']],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'server'], 'name' => ['setting' => 'server'], 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 1_000, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'errorType', 'is' => 'error_inside', 'says' => 'errorType', 'words' => ['bad_data' => 'bad_question', 'timeout' => 'their_fault', 'canceled' => 'their_fault', 'execution' => 'their_fault', 'internal' => 'their_fault', 'unavailable' => 'their_fault']]]],
    'datasets' => [
        'service_checks' => [
            // One question a day: how many of its minutes hold a value at all, and in how many it is 1.
            'ask' => ['path' => '/api/v1/query', 'query' => ['time' => '{since}', 'query' => 'label_replace(count_over_time('.$seen.'), "told", "watched", "", "") or label_replace(sum_over_time('.$seen.'), "told", "up", "", "")']],
            'pages' => ['kind' => 'none'], 'rows' => 'data', 'one_row' => true, 'must' => ['data.result'],
            'by' => ['kind' => 'day', 'as' => 'unix', 'overlap_days' => 2], 'keeps' => true, 'days' => ['back' => 90, 'at_once' => 1], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC', 'shape' => 'own_telemetry',
            'map' => [
                'key' => ['join' => ['at', 'service']], 'on_day' => ['at', 'moment:unix'], 'service_key' => 'service', 'name' => 'name', 'project_key' => 'project',
                'watched_seconds' => 'watched_seconds', 'up_seconds' => 'up_seconds', 'down_seconds' => 'down_seconds', 'checks' => 'checks', 'failed' => 'failed',
            ],
            'gaps' => [
                'watched_seconds' => 'Counted by the minute. Minutes in which Prometheus has no value are in neither: nobody was watching.', 'p50_ms' => 'How long an answer took is called differently in each program and is not guessed.', 'p95_ms' => 'How long an answer took is called differently in each program and is not guessed.',
                'errors' => 'Not asked, for the same reason.', 'calls' => 'Not asked, for the same reason.', 'project_key' => 'Read from the label project where Prometheus has it.',
            ],
        ],
    ],
    'gaps' => [
        'en' => ['Prometheus keeps 15 days unless it was told otherwise. A day it no longer holds comes back empty, and is not a day without faults.', 'That something answered Prometheus does not say that it answered its customers. The blackbox exporter and Uptime Kuma look from outside; where this Prometheus asks an Uptime Kuma for its /metrics, each of its monitors is read here.', 'A server that answers only inside a network or at another port cannot be read.'],
        'ar' => ['يحتفظ Prometheus بـ 15 يوماً ما لم يُضبط غير ذلك. اليوم الذي لم يعد لديه يعود فارغاً، وليس يوماً بلا أعطال.', 'أن يجيب شيء Prometheus لا يعني أنه أجاب عملاءه. أداتا blackbox exporter وUptime Kuma تنظران من الخارج، وحيث يسأل Prometheus هذا أداة Uptime Kuma عن /metrics تُقرأ كل مراقبة فيها هنا.', 'لا يمكن قراءة خادم لا يجيب إلا داخل شبكة أو على منفذ آخر.'],
    ],
    'costs' => null,
];
