<?php

declare(strict_types=1);

/** Microsoft Azure: what one subscription costs by day and service, and what stands in it. The costs are as charged and never spread. */
$m = 'https://learn.microsoft.com/en-us';
$why = 'It answers one question about what stands there and has no way to change it: https://learn.microsoft.com/en-us/azure/governance/resource-graph/overview';

return [
    'key' => 'azure', 'version' => 1, 'names' => ['en' => 'Microsoft Azure', 'ar' => 'مايكروسوفت أزور'],
    'area' => 'technology',
    'api' => ['version' => '2026-06-01', 'read_on' => '2026-12-27', 'documents' => [
        'costs' => "{$m}/rest/api/cost-management/query/usage", 'what_costs_hold' => "{$m}/azure/cost-management-billing/costs/understand-cost-mgt-data", 'charge_types' => "{$m}/azure/cost-management-billing/automate/understand-usage-details-fields", 'limits' => "{$m}/azure/cost-management-billing/costs/manage-automation",
        'resources' => "{$m}/rest/api/azureresourcegraph/resourcegraph/resources/resources", 'pages' => "{$m}/azure/governance/resource-graph/concepts/work-with-data", 'subscription' => "{$m}/rest/api/resources/subscriptions/get", 'token' => "{$m}/entra/identity-platform/v2-oauth2-client-creds-grant-flow",
    ]],
    'settings' => [
        ['key' => 'tenant', 'names' => ['en' => 'Directory (tenant) ID', 'ar' => 'معرّف الدليل (المستأجر)'], 'example' => '00000000-0000-4000-8000-000000000001', 'pattern' => '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', 'says' => ['en' => 'On the page of the registered application.', 'ar' => 'في صفحة التطبيق المسجّل.']],
        ['key' => 'subscription', 'names' => ['en' => 'Subscription ID', 'ar' => 'معرّف الاشتراك'], 'example' => '00000000-0000-4000-8000-000000000002', 'pattern' => '/^[0-9a-f]{8}(?:-[0-9a-f]{4}){3}-[0-9a-f]{12}$/', 'says' => ['en' => 'Each subscription is connected by itself.', 'ar' => 'يُربط كل اشتراك وحده.']],
    ],
    'hosts' => ['management.azure.com', 'login.microsoftonline.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'Application (client) ID', 'ar' => 'معرّف التطبيق (العميل)']],
            ['key' => 'client_secret', 'names' => ['en' => 'Value of the client secret', 'ar' => 'قيمة سر العميل'], 'says' => ['en' => 'The value, not its ID. Azure shows it once.', 'ar' => 'القيمة لا المعرّف، ويعرضها أزور مرة واحدة.']],
        ],
        'reads' => ['https://management.azure.com/.default'],
        'wide' => ['en' => 'Azure knows one scope here. What it may do is decided by the roles on the subscription: give Reader and Cost Management Reader only. Nothing is written from here.', 'ar' => 'لا يعرف أزور هنا إلا نطاقاً واحداً، وما يسمح به تحدده الأدوار على الاشتراك: امنح دوري Reader وCost Management Reader فقط. لا شيء يُكتب من هنا.'],
        'ask' => ['host' => 'login.microsoftonline.com', 'path' => '/{tenant}/oauth2/v2.0/token', 'body' => ['grant_type' => 'client_credentials', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}', 'scope' => 'https://management.azure.com/.default']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'how' => [
            'en' => 'In the Azure portal open Microsoft Entra ID, App registrations, and register an application without a redirect address. Under Certificates & secrets make a client secret and copy its value. Then open the subscription, Access control (IAM), and give this application the roles Reader and Cost Management Reader, no other. Write down when the secret ends. It costs nothing.',
            'ar' => 'في بوابة أزور افتح Microsoft Entra ID ثم App registrations وسجّل تطبيقاً بلا عنوان إعادة توجيه. ضمن Certificates & secrets أنشئ سر عميل وانسخ قيمته. ثم افتح الاشتراك ثم Access control (IAM) وامنح هذا التطبيق دوري Reader وCost Management Reader دون غيرهما. دوّن تاريخ انتهاء السر. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/subscriptions/{subscription}', 'query' => ['api-version' => '2022-12-01'], 'must' => ['subscriptionId'], 'name' => 'displayName'],
    'sources' => ['kind' => 'project', 'is_one_everywhere' => true, 'one' => ['key' => 'subscriptionId', 'name' => 'displayName', 'zone' => ['is' => 'UTC']]],
    // Costs: 12 months asked in ten seconds, 60 in a minute, 600 in an hour, and a part of a month counts as one.
    'limits' => ['every_ms' => 1_500, 'again_after' => 'x-ms-ratelimit-microsoft.costmanagement-qpu-retry-after'],
    'errors' => ['body' => [['when' => 'error.code', 'is' => 'error_inside', 'says' => 'error.code', 'words' => ['ExpiredAuthenticationToken' => 'authority_ended', 'InvalidAuthenticationToken' => 'authority_ended', 'AuthorizationFailed' => 'not_allowed', 'RBACAccessDenied' => 'not_allowed', 'TooManyRequests' => 'too_fast', 'RateLimiting' => 'too_fast', 'BadRequest' => 'bad_question', 'SubscriptionNotFound' => 'gone', 'ServiceUnavailable' => 'their_fault']]]],
    'datasets' => [
        'cost_lines' => [
            'ask' => [
                'method' => 'POST', 'path' => '/subscriptions/{subscription}/providers/Microsoft.CostManagement/query', 'query' => ['api-version' => '2026-06-01'], 'reading' => 'It adds up costs and answers with a table: https://learn.microsoft.com/en-us/rest/api/cost-management/query/usage',
                'body' => [
                    'type' => 'ActualCost', 'timeframe' => 'Custom', 'timePeriod' => ['from' => '{since}T00:00:00Z', 'to' => '{until}T23:59:59Z'],
                    'dataset' => ['granularity' => 'Daily', 'aggregation' => ['totalCost' => ['name' => 'Cost', 'function' => 'Sum']], 'grouping' => [['type' => 'Dimension', 'name' => 'ServiceName'], ['type' => 'Dimension', 'name' => 'ChargeType']]],
                ],
            ],
            'pages' => ['kind' => 'address', 'next' => 'properties.nextLink', 'words' => ['api-version', '$skiptoken']], 'rows' => 'properties', 'one_row' => true, 'must' => ['properties.columns', 'properties.rows'],
            // A month stays an estimate until its invoice stands.
            'by' => ['kind' => 'day', 'overlap_days' => 40], 'whole' => true, 'days' => ['back' => 390, 'at_once' => 28], 'every_minutes' => ['least' => 360, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'azure',
            'map' => [
                'key' => ['join' => ['UsageDate', 'service', 'ChargeType', 'Currency']], 'on_day' => ['UsageDate', 'day:Ymd'], 'service' => 'service', 'is_estimate' => ['UsageDate', 'day:Ymd', 'younger_than' => 39], 'amount' => ['Cost', 'money'], 'currency' => 'Currency',
                'category' => ['category', 'one_of' => array_combine($categories = ['compute', 'storage', 'network', 'database', 'ai', 'tool', 'support', 'other'], $categories)],
                'kind' => ['ChargeType', 'one_of' => ['Usage' => 'usage', 'Purchase' => 'fixed', 'Refund' => 'refund', 'Adjustment' => 'refund', 'Tax' => 'tax', 'Credit' => 'credit']],
            ],
            'gaps' => ['is_estimate' => 'Azure does not mark a day as final. A day is told as an estimate for 39 days, by when the invoice of its month is written.', 'project_key' => 'A question can group by two things only, here the service and the kind of charge.', 'used' => 'Units differ inside a service and are not added up.', 'bill' => 'The number of the invoice is not told with the costs of a day.'],
        ],
        'resources' => [
            'ask' => [
                'method' => 'POST', 'path' => '/providers/Microsoft.ResourceGraph/resources', 'query' => ['api-version' => '2024-04-01'], 'size' => 1_000, 'reading' => $why,
                'body' => [
                    'subscriptions' => ['{subscription}'],
                    'query' => "Resources | where type in~ ('microsoft.compute/virtualmachines', 'microsoft.compute/disks', 'microsoft.network/publicipaddresses', 'microsoft.sql/servers/databases', 'microsoft.storage/storageaccounts')"
                        .' | project id = tolower(id), name, type = tolower(type), location, project = tostring(coalesce(tags.project, tags.app)), made = tostring(properties.timeCreated), gb = toint(properties.diskSizeGB),'
                        ." state = case(type =~ 'microsoft.compute/virtualmachines', tostring(properties.extended.instanceView.powerState.code), type =~ 'microsoft.compute/disks', tostring(properties.diskState),"
                        ." type =~ 'microsoft.sql/servers/databases', tostring(properties.status), type =~ 'microsoft.network/publicipaddresses', iff(isnull(properties.ipConfiguration), 'free', 'used'), 'there') | order by id asc",
                    'options' => ['resultFormat' => 'objectArray', '$top' => '{size}', '$skipToken' => '{cursor}'],
                ],
            ],
            'pages' => ['kind' => 'cursor', 'param' => '$skipToken', 'next' => '$skipToken', 'of' => 'totalRecords', 'of_is' => 'rows'], 'rows' => 'data', 'must' => ['totalRecords'], 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'name' => 'name', 'region' => 'location', 'project_key' => 'project', 'made_at' => 'made', 'disk_gb' => 'gb',
                'kind' => ['type', 'one_of' => ['microsoft.compute/virtualmachines' => 'server', 'microsoft.compute/disks' => 'volume', 'microsoft.network/publicipaddresses' => 'network', 'microsoft.sql/servers/databases' => 'database', 'microsoft.storage/storageaccounts' => 'bucket']],
                'state' => ['state', 'one_of' => [
                    'PowerState/running' => 'on', 'PowerState/starting' => 'on', 'PowerState/stopping' => 'off', 'PowerState/stopped' => 'off', 'PowerState/deallocating' => 'off', 'PowerState/deallocated' => 'off', 'PowerState/unknown' => 'unknown',
                    'Attached' => 'on', 'Reserved' => 'on', 'ActiveSAS' => 'on', 'ActiveSASFrozen' => 'on', 'ReadyToUpload' => 'on', 'ActiveUpload' => 'on', 'Frozen' => 'on', 'Unattached' => 'off', 'used' => 'on', 'free' => 'off', 'there' => 'on', 'Online' => 'on', 'Paused' => 'off', 'Pausing' => 'off', 'Resuming' => 'on', 'Creating' => 'on', 'Disabled' => 'off',
                ]],
            ],
            'gaps' => ['cpu' => 'Azure tells the type of a machine and not its size.', 'memory_mb' => 'Told only with the type of a machine.', 'price_month' => 'No price stands beside a resource.', 'state' => 'A disk or an address that nothing uses is told as off: it still costs. A machine that is stopped but not deallocated costs too.', 'project_key' => 'Read from a tag named project or app.'],
        ],
    ],
    'gaps' => [
        'en' => ['Costs are estimates until the invoice, without prepaid credits, taxes and support charges.', 'The first costs of a new subscription can take up to 48 hours to be told.', 'Of resources, machines, disks, public addresses, SQL databases and storage accounts are listed.'],
        'ar' => ['التكاليف تقديرية حتى صدور الفاتورة، ولا تشمل الأرصدة المدفوعة مقدماً ولا الضرائب ولا رسوم الدعم.', 'قد تتأخر التكاليف الأولى لاشتراك جديد حتى 48 ساعة.', 'تُسرد من الموارد الأجهزة والأقراص والعناوين العامة وقواعد SQL وحسابات التخزين.'],
    ],
    'costs' => null,
];
