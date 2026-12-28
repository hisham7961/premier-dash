<?php

declare(strict_types=1);

/**
 * LiteLLM on the owner's own server: what each model was used for by day, and what LiteLLM itself reckons it cost. The
 * same use is billed by the provider of the model, so these costs are estimates and never stand beside that bill as more money.
 */
$docs = 'https://docs.litellm.ai/docs/proxy';
$common = [
    // One answer for the whole span. The other address parts a day over several pages, each with a share of its sums.
    'ask' => ['path' => '/user/daily/activity/aggregated', 'query' => ['start_date' => '{since}', 'end_date' => '{until}']], 'pages' => ['kind' => 'none'], 'rows' => 'results', 'must' => ['results', 'metadata'],
    'by' => ['kind' => 'day', 'overlap_days' => 3], 'whole' => true, 'days' => ['back' => 730, 'at_once' => 14], 'every_minutes' => ['least' => 60, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'litellm',
];

return [
    'key' => 'litellm', 'version' => 1, 'names' => ['en' => 'LiteLLM', 'ar' => 'لايت إل إل إم'],
    'area' => 'technology',
    'api' => ['version' => '1', 'read_on' => '2026-12-27', 'documents' => ['usage' => "{$docs}/cost_tracking", 'roles' => "{$docs}/access_control", 'keys' => "{$docs}/virtual_keys", 'fields' => 'https://raw.githubusercontent.com/BerriAI/litellm/main/litellm/types/proxy/management_endpoints/common_daily_activity.py']],
    'settings' => [['key' => 'server', 'is' => 'host', 'names' => ['en' => 'Name of the server LiteLLM runs on', 'ar' => 'اسم الخادم الذي يعمل عليه LiteLLM'], 'says' => ['en' => 'Without https:// and without a port. It must answer over https at port 443.', 'ar' => 'من دون https:// ومن دون منفذ. يجب أن يجيب عبر https على المنفذ 443.'], 'example' => 'models.my-company.example']],
    'hosts' => ['{own:server}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'key', 'names' => ['en' => 'Virtual key', 'ar' => 'مفتاح افتراضي'], 'says' => ['en' => 'The key of a user with the role proxy_admin_viewer. Never the master key.', 'ar' => 'مفتاح مستخدم بدور proxy_admin_viewer، لا المفتاح الرئيسي أبداً.']]],
        'reads' => ['/user/daily/activity/aggregated'], 'refuses' => ['proxy_admin'],
        'how' => [
            'en' => 'In the LiteLLM dashboard make a user of its own with the role proxy_admin_viewer: it sees all spend and cannot make or delete keys or users. Make a virtual key for that user and allow it only the route /user/daily/activity/aggregated. Give the key an end and write it down. It costs nothing. A second person approves the name of the server here.',
            'ar' => 'في لوحة LiteLLM أنشئ مستخدماً مستقلاً بدور proxy_admin_viewer، فهو يرى الإنفاق كله ولا يستطيع إنشاء المفاتيح أو المستخدمين ولا حذفهم. أنشئ له مفتاحاً افتراضياً ولا تسمح له إلا بالمسار ‎/user/daily/activity/aggregated. حدّد للمفتاح تاريخ انتهاء ودوّنه. لا رسوم على ذلك. يعتمد شخص ثانٍ اسم الخادم هنا.',
        ],
    ],
    'probe' => ['path' => '/user/daily/activity/aggregated', 'query' => ['start_date' => '{lately}', 'end_date' => '{lately}'], 'must' => ['results', 'metadata']],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'server'], 'name' => ['setting' => 'server'], 'currency' => ['is' => 'USD'], 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 1_000, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.type', 'words' => ['auth_error' => 'authority_ended', 'expired_key' => 'authority_ended', 'no_db_connection' => 'their_fault']], ['when' => 'metadata.has_more', 'in' => [true], 'is' => 'error_inside']]],
    'datasets' => [
        'cost_lines' => $common + [
            'map' => ['key' => ['join' => ['date', '@what']], 'on_day' => ['date', 'day'], 'service' => 'name', 'category' => ['is' => 'ai'], 'amount' => ['spend', 'money'], 'currency' => ['is' => 'USD'], 'kind' => ['is' => 'usage'], 'is_estimate' => ['is' => true]],
            'gaps' => ['is_estimate' => 'LiteLLM reckons with its own list of prices. What is truly charged stands on the bill of the provider of the model, and the two are the same money.', 'project_key' => 'Keys and teams are told by LiteLLM with names and addresses of people, so they are not read.', 'bill' => 'LiteLLM writes none.'],
        ],
        'usage_days' => $common + [
            'map' => ['key' => ['join' => ['date', '@what', '@measure']], 'on_day' => ['date', 'day'], 'measure' => '@measure', 'value' => '@value', 'unit' => '@unit', 'model' => 'model'],
            'gaps' => ['limit' => 'Not told with the usage.', 'measure' => 'LiteLLM does not say whether tokens from the cache are inside prompt_tokens, so they are never added up.', 'project_key' => 'Keys and teams are not read.'],
        ],
    ],
    'gaps' => [
        'en' => ['Every amount is reckoned by LiteLLM and stands on the bill of a provider too. Never add the two.', 'LiteLLM calls this interface a beta that can change.', 'A server that answers only inside a network or at another port cannot be read.'],
        'ar' => ['كل مبلغ هنا حسبه LiteLLM وهو موجود أيضاً في فاتورة المزوّد. لا تجمع الاثنين أبداً.', 'يصف LiteLLM هذه الواجهة بأنها تجريبية وقد تتغير.', 'لا يمكن قراءة خادم لا يجيب إلا داخل شبكة أو على منفذ آخر.'],
    ],
    'costs' => null,
];
