<?php

declare(strict_types=1);

/** Microsoft Advertising. Its days come in a report that is made first, by campaign; its campaigns are asked for as they stand. */
$docs = 'https://learn.microsoft.com/en-us/advertising/';
$v = '?view=bingads-13';
$campaigns = 'campaign.api.bingads.microsoft.com';
$reports = 'reporting.api.bingads.microsoft.com';
$who = ['CustomerId' => '{customer}', 'CustomerAccountId' => '{source}'];
$client = ['client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}'];
$scope = 'https://ads.microsoft.com/msads.manage';
$exchange = ['host' => 'login.microsoftonline.com', 'path' => '/common/oauth2/v2.0/token'];
$columns = ['TimePeriod', 'CampaignId', 'CurrencyCode', 'Impressions', 'Clicks', 'Spend', 'Conversions', 'Revenue', 'AllConversions', 'AllRevenue'];
$accounts = [
    'method' => 'POST', 'path' => '/CustomerManagement/v13/Accounts/Search', 'reading' => "It searches the accounts of a customer and changes nothing: {$docs}customer-management-service/searchaccounts{$v}",
    'body' => ['Predicates' => [['Field' => 'CustomerId', 'Operator' => 'Equals', 'Value' => '{customer}']], 'PageInfo' => ['Index' => '{page}', 'Size' => '{size}']], 'size' => 100,
];
$errors = [
    '100' => 'authority_ended', '105' => 'authority_ended', '109' => 'authority_ended', '106' => 'not_allowed', '117' => 'too_fast', '207' => 'too_fast', '0' => 'their_fault', '2004' => 'their_fault',
];

return [
    'key' => 'microsoft_ads', 'version' => 1, 'names' => ['en' => 'Microsoft Advertising', 'ar' => 'إعلانات مايكروسوفت'], 'area' => 'marketing',
    'api' => ['version' => 'v13', 'read_on' => '2026-12-27', 'documents' => [
        'rights' => "{$docs}guides/authentication-oauth{$v}", 'ids' => "{$docs}guides/get-started{$v}", 'accounts' => "{$docs}customer-management-service/searchaccounts{$v}", 'campaigns' => "{$docs}campaign-management-service/getcampaignsbyaccountid{$v}",
        'days' => "{$docs}reporting-service/campaignperformancereportrequest{$v}", 'columns' => "{$docs}reporting-service/campaignperformancereportcolumn{$v}", 'steps' => "{$docs}guides/request-download-report{$v}", 'reports' => "{$docs}guides/reports{$v}", 'errors' => "{$docs}guides/handle-service-errors-exceptions{$v}",
    ]],
    'settings' => [['key' => 'customer', 'names' => ['en' => 'Customer ID (cid)', 'ar' => 'رقم العميل (cid)'], 'says' => [
        'en' => 'Open the Campaigns page of Microsoft Advertising: it is the number after cid= in the address of that page. It is not the account number that begins with letters.',
        'ar' => 'افتح صفحة الحملات في إعلانات مايكروسوفت، وستجد الرقم بعد cid= في عنوان الصفحة. وهو غير رقم الحساب الذي يبدأ بأحرف.',
    ], 'example' => '555000123', 'pattern' => '/^\d{1,18}$/']],
    'hosts' => [$campaigns, $reports, 'clientcenter.api.bingads.microsoft.com', 'login.microsoftonline.com'],
    'auth' => [
        'kind' => 'refresh',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'Client ID of the application', 'ar' => 'معرّف التطبيق (Client ID)']],
            ['key' => 'client_secret', 'names' => ['en' => 'Client secret of the application', 'ar' => 'المفتاح السري للتطبيق (Client Secret)']],
            ['key' => 'developer', 'names' => ['en' => 'Developer token', 'ar' => 'رمز المطوّر (Developer Token)']],
            ['key' => 'lasting', 'names' => ['en' => 'Refresh token', 'ar' => 'رمز التحديث (Refresh Token)'], 'says' => ['en' => 'Comes by itself once reading was allowed at Microsoft.', 'ar' => 'يصل تلقائياً بعد الموافقة على القراءة لدى مايكروسوفت.']],
        ],
        'reads' => [$scope], 'refuses' => ['https://ads.microsoft.com/ads.manage'],
        'wide' => [
            'en' => 'Microsoft knows one right for all of its advertising. It reaches as far as the user who allows it, so let a user with the role Viewer do it. Nothing is written from here.',
            'ar' => 'لدى مايكروسوفت صلاحية واحدة لكل ما يخص الإعلانات، وحدودها حدود المستخدم الذي يمنحها. لذا دع مستخدماً دوره «مشاهد» (Viewer) يمنحها. لا نكتب شيئاً من هنا.',
        ],
        'also' => ['DeveloperToken' => '{secret:developer}'],
        'ask' => $exchange + ['body' => ['grant_type' => 'refresh_token', 'refresh_token' => '{secret:lasting}', 'scope' => $scope, ...$client]],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in', 'lasting' => 'refresh_token', 'scopes' => 'scope'],
        'rotates' => 'lasting',
        'consent' => [
            'address' => 'https://login.microsoftonline.com/common/oauth2/v2.0/authorize', 'client' => 'client_id', 'harmless' => ['openid', 'offline_access'],
            'ask' => $exchange + ['body' => ['grant_type' => 'authorization_code', 'code' => '{code}', 'redirect_uri' => '{back}', 'code_verifier' => '{verifier}', 'scope' => $scope, ...$client]],
            'gives' => ['lasting' => 'refresh_token', 'token' => 'access_token', 'lasts' => 'expires_in'],
        ],
        'ends' => null,
        'how' => [
            'en' => 'Register an application in the Azure portal under App registrations, for accounts in any organisation and personal Microsoft accounts. Enter the address of return shown here as its redirect URI for the web, and create a client secret: it is shown only once. The developer token is requested by a super admin in the Microsoft Advertising Developer Portal under Account. Then a user with the role Viewer allows the reading.',
            'ar' => 'سجّل تطبيقاً في بوابة Azure من قسم App registrations، واختر الحسابات في أي مؤسسة والحسابات الشخصية لدى مايكروسوفت. أدخل عنوان العودة الظاهر هنا في خانة Redirect URI من نوع Web، ثم أنشئ مفتاحاً سرياً (Client Secret)، وهو يظهر مرة واحدة فقط. أما رمز المطوّر فيطلبه المشرف العام (Super Admin) من بوابة المطوّرين لدى إعلانات مايكروسوفت، من تبويب الحساب. بعد ذلك يوافق على القراءة مستخدم دوره «مشاهد» (Viewer).',
        ],
    ],
    'probe' => ['host' => 'clientcenter.api.bingads.microsoft.com', 'must' => ['Accounts'], 'name' => 'Accounts[0].Name', 'body' => ['PageInfo' => ['Index' => 0, 'Size' => 1]] + $accounts['body']] + array_diff_key($accounts, ['size' => 1]),
    'sources' => ['kind' => 'ad_account', 'is_one_everywhere' => true, 'list' => [
        'ask' => ['host' => 'clientcenter.api.bingads.microsoft.com'] + $accounts, 'pages' => ['kind' => 'number', 'from' => 0], 'must' => ['Accounts'],
        'rows' => 'Accounts', 'key' => 'Id', 'name' => 'Name', 'currency' => 'CurrencyCode',
    ]],
    // How often is not said in numbers: whoever asks too often is told so (117) and is to wait a minute.
    'limits' => ['every_ms' => 500],
    'errors' => ['body' => [
        ['when' => 'Errors[0].Code', 'is' => 'error_inside', 'says' => 'Errors[0].Code', 'words' => $errors],
        ['when' => 'OperationErrors[0].Code', 'is' => 'error_inside', 'says' => 'OperationErrors[0].Code', 'words' => $errors],
        ['when' => 'error', 'is' => 'error_inside', 'says' => 'error', 'words' => ['invalid_grant' => 'authority_ended', 'interaction_required' => 'authority_ended', 'invalid_client' => 'not_allowed', 'temporarily_unavailable' => 'their_fault']],
    ]],
    'datasets' => [
        'ad_days' => [
            'made' => [
                'asks' => ['number' => 'ReportRequestId', 'ask' => [
                    'host' => $reports, 'method' => 'POST', 'path' => '/Reporting/v13/GenerateReport/Submit', 'headers' => $who, 'reading' => "It asks for a report of days and changes nothing in the account: {$docs}reporting-service/submitgeneratereport{$v}",
                    'body' => ['ReportRequest' => [
                        'Type' => 'CampaignPerformanceReportRequest', 'ReportName' => 'Days by campaign', 'Format' => 'Csv', 'FormatVersion' => '2.0', 'Aggregation' => 'Daily', 'ReturnOnlyCompleteData' => false,
                        'ExcludeColumnHeaders' => false, 'ExcludeReportHeader' => true, 'ExcludeReportFooter' => true, 'Columns' => $columns, 'Scope' => ['AccountIds' => ['{source}']],
                        // The clock of this zone is that of UTC, in which the days of a report are told.
                        'Time' => [
                            'CustomDateRangeStart' => ['Day' => '{since_day}', 'Month' => '{since_month}', 'Year' => '{since_year}'], 'CustomDateRangeEnd' => ['Day' => '{until_day}', 'Month' => '{until_month}', 'Year' => '{until_year}'], 'ReportTimeZone' => 'CasablancaMonrovia',
                        ],
                    ]],
                ]],
                'waits' => [
                    'ask' => ['host' => $reports, 'method' => 'POST', 'path' => '/Reporting/v13/GenerateReport/Poll', 'headers' => $who, 'reading' => "It looks whether a report is ready: {$docs}reporting-service/pollgeneratereport{$v}", 'body' => ['ReportRequestId' => '{report}']],
                    'state' => 'ReportRequestStatus.Status', 'ready' => ['Success'], 'works' => ['Pending'], 'failed' => ['Error'], 'again_after' => 120, 'most_minutes' => 720,
                ],
                'lies_at' => [
                    'address' => 'ReportRequestStatus.ReportDownloadUrl', 'may_be_none' => true, 'family' => ['blob.core.windows.net' => 'https://learn.microsoft.com/en-us/azure/storage/common/storage-account-overview'],
                    'packed' => 'zip', 'as' => 'csv', 'columns' => $columns, 'day' => 'TimePeriod',
                ],
            ],
            'zone' => 'UTC', 'by' => ['kind' => 'day', 'overlap_days' => 31, 'as' => 'day'], 'days' => ['back' => 730, 'at_once' => 90], 'every_minutes' => ['least' => 180, 'usual' => 720], 'keeps' => true,
            'map' => [
                'key' => ['join' => ['TimePeriod', 'CampaignId']], 'on_day' => 'TimePeriod', 'campaign_key' => 'CampaignId', 'currency' => 'CurrencyCode', 'spend' => ['Spend', 'money'],
                'shown' => 'Impressions', 'clicks' => 'Clicks', 'is_final' => ['TimePeriod', 'older_than' => 30],
            ],
            'with' => ['ad_claims' => ['each' => [
                ['key' => ['is' => 'counted'], 'action' => ['is' => 'other'], 'model' => ['is' => 'conversions'], 'is_counted' => ['is' => true], 'number' => 'Conversions', 'value' => ['Revenue', 'money'], 'currency' => 'CurrencyCode'],
                ['key' => ['is' => 'all'], 'action' => ['is' => 'other'], 'model' => ['is' => 'all_conversions'], 'is_counted' => ['is' => false], 'number' => 'AllConversions', 'value' => ['AllRevenue', 'money'], 'currency' => 'CurrencyCode'],
            ]]],
            'gaps' => [
                'on_day' => 'Microsoft always tells a report in UTC, whatever zone the account stands in. A day here begins at three in the morning in Kuwait. How far back a report reaches is not said: two years are asked for.',
                'ad_claims' => 'A report does not say which conversions are purchases: the name of a goal is what somebody called it. They are told as they come and not as purchases. Those a goal leaves out of bidding are told beside and not counted.',
                'window' => 'Each goal has a window of its own, up to 90 days after the click, and the report does not name it.',
                'is_final' => 'Microsoft says that adjustments can take a week or more. After thirty days they are taken as over.',
                'ad_key' => 'Days are asked for by campaign.', 'reached' => 'Not told by a report of campaigns.',
            ],
        ],
        'campaigns' => [
            'ask' => [
                'host' => $campaigns, 'method' => 'POST', 'path' => '/CampaignManagement/v13/Campaigns/QueryByAccountId', 'headers' => $who, 'reading' => "It lists the campaigns of an account: {$docs}campaign-management-service/getcampaignsbyaccountid{$v}",
                'body' => ['AccountId' => '{source}', 'CampaignType' => 'Search Shopping DynamicSearchAds Audience Hotel PerformanceMax App ObjectiveBased'],
            ],
            'pages' => ['kind' => 'none'], 'must' => ['Campaigns'], 'rows' => 'Campaigns', 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'whole' => true, 'shape' => 'microsoft_ads',
            'map' => [
                'key' => 'Id', 'level' => ['is' => 'campaign'], 'name' => 'Name', 'said_state' => 'Status',
                'state' => ['Status', 'one_of' => ['Active' => 'on', 'Paused' => 'paused', 'BudgetPaused' => 'paused', 'BudgetAndManualPaused' => 'paused', 'Suspended' => 'refused', 'Deleted' => 'ended'], 'else' => 'unknown'],
                'purpose' => 'CampaignType', 'kind' => ['CampaignType', 'one_of' => ['Search' => 'search', 'DynamicSearchAds' => 'search', 'Shopping' => 'shopping', 'Audience' => 'display', 'App' => 'app', 'Hotel' => 'other', 'PerformanceMax' => 'other', 'ObjectiveBased' => 'other'], 'else' => 'other'],
                'currency' => ['source'], 'budget_day' => ['@of_a_day', 'money'], 'budget_all' => ['@of_all', 'money'], 'bidding' => 'BiddingScheme.Type',
            ],
            'gaps' => [
                'budget_day' => 'A budget that several campaigns share is told whole with each of them, so it is left out.', 'starts_on' => 'Kept by Microsoft for audience campaigns only, and not taken.', 'ends_on' => 'As the first day.',
                'countries' => 'Stand with the targets, which are not asked for.', 'learning' => 'Not told.',
            ],
        ],
    ],
    'costs' => null,
    'gaps' => [
        'en' => [
            'Microsoft tells its days in UTC, so a day begins at three in the morning in Kuwait and differs a little from the page of Microsoft Advertising.',
            'Microsoft does not say which conversions are purchases. Their number and value are shown as its own claim and not as purchases.',
            'The first reading of days waits until somebody confirms the name of the storage in which Microsoft puts its reports. Should Microsoft move them, it asks again.',
            'A daily budget that several campaigns share is not shown.',
        ],
        'ar' => [
            'تحسب مايكروسوفت أيام تقاريرها بالتوقيت العالمي (UTC)، فيبدأ اليوم عند الثالثة فجراً بتوقيت الكويت، وقد تختلف الأرقام قليلاً عمّا تراه في صفحة إعلانات مايكروسوفت.',
            'لا تذكر مايكروسوفت أي التحويلات عملية شراء، لذلك نعرض عددها وقيمتها كما تقولها هي ولا نعدّها مشتريات.',
            'تنتظر القراءة الأولى للأيام أن يؤكد أحدكم اسم المخزن الذي تضع فيه مايكروسوفت تقاريرها. وإن نقلتها إلى مخزن آخر سنسأل من جديد.',
            'لا تظهر الميزانية اليومية المشتركة بين عدة حملات.',
        ],
    ],
];
