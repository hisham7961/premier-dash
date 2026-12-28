<?php

declare(strict_types=1);

/**
 * Amazon Web Services: what an account costs, by day and service, and which servers, disks and databases stand in one of
 * its regions. Every service has a host of its own; the older ones answer in XML. Each question for costs is billed.
 */
$b = 'https://docs.aws.amazon.com';
$ask = static fn (string $service, string $version, string $action, array $query = []): array => [
    'host' => $service.'.{region}.amazonaws.com', 'path' => '/', 'query' => ['Action' => $action, 'Version' => $version] + $query, 'answer' => 'xml', 'size' => 100,
];
$ec2 = static fn (string $action): array => $ask('ec2', '2016-11-15', $action, ['MaxResults' => '{size}', 'NextToken' => '{cursor}']);
$project = ['first_of' => ['tagSet[key=project].value', 'tagSet[key=Project].value']];

return [
    'key' => 'aws', 'version' => 1, 'names' => ['en' => 'Amazon Web Services', 'ar' => 'خدمات أمازون السحابية'],
    'area' => 'technology',
    'api' => ['version' => '2016-11-15', 'read_on' => '2026-12-27', 'documents' => [
        'costs' => "{$b}/aws-cost-management/latest/APIReference/API_GetCostAndUsage.html", 'price_of_asking' => 'https://aws.amazon.com/aws-cost-management/aws-cost-explorer/pricing/', 'kinds_of_charges' => "{$b}/cur/latest/userguide/Lineitem-columns.html",
        'servers' => "{$b}/AWSEC2/latest/APIReference/API_DescribeInstances.html", 'disks' => "{$b}/AWSEC2/latest/APIReference/API_DescribeVolumes.html", 'databases' => "{$b}/AmazonRDS/latest/APIReference/API_DescribeDBInstances.html",
        'who' => "{$b}/STS/latest/APIReference/API_GetCallerIdentity.html", 'signature' => "{$b}/IAM/latest/UserGuide/reference_sigv-create-signed-request.html",
    ]],
    'settings' => [[
        'key' => 'region', 'names' => ['en' => 'Region', 'ar' => 'المنطقة'], 'example' => 'eu-west-1', 'pattern' => '/^[a-z]{2}-[a-z]{4,9}-[1-9]$/',
        'says' => ['en' => 'Where the servers stand, such as eu-west-1. It is shown at the top right of the AWS console.', 'ar' => 'المنطقة التي توجد فيها الخوادم مثل eu-west-1، وتظهر أعلى يمين لوحة AWS.'],
    ]],
    'hosts' => ['sts.{region}.amazonaws.com', 'ec2.{region}.amazonaws.com', 'rds.{region}.amazonaws.com', 'ce.us-east-1.amazonaws.com'],
    'auth' => [
        'kind' => 'signed', 'by' => 'sigv4',
        'secrets' => [
            ['key' => 'access_key', 'names' => ['en' => 'Access key ID', 'ar' => 'معرّف مفتاح الوصول'], 'says' => ['en' => 'Begins with AKIA. It belongs to the user made for this platform.', 'ar' => 'يبدأ بـ AKIA ويخص المستخدم المنشأ لهذه المنصة.']],
            ['key' => 'secret_key', 'names' => ['en' => 'Secret access key', 'ar' => 'مفتاح الوصول السري'], 'says' => ['en' => 'AWS shows it once, when the key is made.', 'ar' => 'يعرضه AWS مرة واحدة عند إنشاء المفتاح.']],
        ],
        'reads' => ['ce:GetCostAndUsage', 'ec2:DescribeInstances', 'ec2:DescribeVolumes', 'rds:DescribeDBInstances'], 'refuses' => ['iam:*', 'ec2:Run*', 'ec2:Terminate*', 'ec2:Stop*', 'rds:Delete*', 'organizations:*'],
        'how' => [
            'en' => 'In the AWS console open IAM, Policies, and create a policy that allows only ce:GetCostAndUsage, ec2:DescribeInstances, ec2:DescribeVolumes and rds:DescribeDBInstances. Create a user without console access, attach this policy and nothing else, and create an access key for it. Never use the key of the root user. Asking for costs is billed by AWS at 0.01 US dollars for each question and stays off until a budget for it is approved; the rest costs nothing.',
            'ar' => 'في لوحة AWS افتح IAM ثم Policies وأنشئ سياسة تسمح فقط بـ ce:GetCostAndUsage وec2:DescribeInstances وec2:DescribeVolumes وrds:DescribeDBInstances. أنشئ مستخدماً بلا دخول إلى اللوحة وأرفق به هذه السياسة وحدها، ثم أنشئ له مفتاح وصول. لا تستخدم مفتاح المستخدم الجذر أبداً. تحتسب AWS على السؤال عن التكاليف 0.01 دولار أمريكي لكل سؤال، ويبقى متوقفاً حتى تُعتمد له ميزانية، وما عدا ذلك بلا رسوم.',
        ],
    ],
    'probe' => ['host' => 'sts.{region}.amazonaws.com', 'path' => '/', 'query' => ['Action' => 'GetCallerIdentity', 'Version' => '2011-06-15'], 'answer' => 'xml', 'must' => ['GetCallerIdentityResult.Account']],
    'sources' => ['kind' => 'system', 'is_one_everywhere' => false, 'one' => ['key' => 'GetCallerIdentityResult.Account', 'name' => 'GetCallerIdentityResult.Account', 'currency' => ['is' => 'USD'], 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [
        ['when' => '__type', 'is' => 'error_inside', 'says' => '__type', 'words' => ['LimitExceededException' => 'too_fast', 'ThrottlingException' => 'too_fast', 'DataUnavailableException' => 'their_fault', 'AccessDeniedException' => 'not_allowed', 'UnrecognizedClientException' => 'authority_ended', 'ExpiredTokenException' => 'authority_ended', 'ValidationException' => 'bad_question']],
        ['when' => 'Errors[0].Code', 'is' => 'error_inside', 'says' => 'Errors[0].Code', 'words' => ['RequestLimitExceeded' => 'too_fast', 'UnauthorizedOperation' => 'not_allowed', 'AuthFailure' => 'authority_ended']],
        ['when' => 'Error.Code', 'is' => 'error_inside', 'says' => 'Error.Code', 'words' => ['Throttling' => 'too_fast', 'AccessDenied' => 'not_allowed', 'InvalidClientTokenId' => 'authority_ended', 'SignatureDoesNotMatch' => 'authority_ended']],
    ]],
    'datasets' => [
        'cost_lines' => [
            'ask' => [
                'method' => 'POST', 'host' => 'ce.us-east-1.amazonaws.com', 'path' => '/', 'headers' => ['X-Amz-Target' => 'AWSInsightsIndexService.GetCostAndUsage'], 'content' => 'application/x-amz-json-1.1',
                'reading' => 'It answers a question about costs and changes nothing: https://docs.aws.amazon.com/aws-cost-management/latest/APIReference/API_GetCostAndUsage.html',
                // The key of the account that pays for an organisation is answered for all of its accounts.
                'body' => ['TimePeriod' => ['Start' => '{since}', 'End' => '{until}'], 'Filter' => ['Dimensions' => ['Key' => 'LINKED_ACCOUNT', 'Values' => ['{source}']]], 'Granularity' => 'DAILY', 'Metrics' => ['UnblendedCost'], 'GroupBy' => [['Type' => 'DIMENSION', 'Key' => 'SERVICE'], ['Type' => 'DIMENSION', 'Key' => 'RECORD_TYPE']], 'NextPageToken' => '{cursor}'],
            ],
            'pages' => ['kind' => 'cursor', 'param' => 'NextPageToken', 'next' => 'NextPageToken'], 'rows' => 'ResultsByTime[*].Groups', 'must' => ['ResultsByTime'],
            // The end is the day after the last one. A month is worked over until its bill is written, so it is read again.
            'by' => ['kind' => 'day', 'overlap_days' => 35, 'until' => 'after'], 'whole' => true, 'days' => ['back' => 390], 'every_minutes' => ['least' => 1_440, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'aws',
            'costs' => ['each' => ['amount' => '0.01', 'currency' => 'USD'], 'en' => 'AWS bills 0.01 US dollars for each question about costs, and each further page is one.', 'ar' => 'تحتسب AWS 0.01 دولار أمريكي لكل سؤال عن التكاليف، وكل صفحة إضافية سؤال.'],
            'map' => [
                'key' => ['join' => ['^.TimePeriod.Start', 'Keys[0]', 'Keys[1]']], 'on_day' => ['^.TimePeriod.Start', 'day'], 'service' => 'Keys[0]',
                'category' => ['@category', 'one_of' => array_combine($categories = ['compute', 'storage', 'network', 'database', 'ai', 'tool', 'support', 'platform', 'tax', 'credit', 'other'], $categories)],
                'kind' => ['@kind', 'one_of' => ['usage' => 'usage', 'fixed' => 'fixed', 'credit' => 'credit', 'tax' => 'tax', 'refund' => 'refund'], 'else' => 'usage'],
                'amount' => ['Metrics.UnblendedCost.Amount', 'money'], 'currency' => 'Metrics.UnblendedCost.Unit', 'is_estimate' => ['^.Estimated', 'flag'],
            ],
            'gaps' => [
                'used' => 'How much was used is added up over units that differ and would say nothing.', 'resource_key' => 'What a single server cost is billed apart by AWS and not asked for.', 'project_key' => 'By project only where the costs are tagged at AWS: not read.',
                'bill' => 'The number of the invoice is not told with the costs.',
            ],
        ],
        'resources' => [
            'ask' => $ec2('DescribeInstances'), 'pages' => $cursor = ['kind' => 'cursor', 'param' => 'NextToken', 'next' => 'nextToken'], 'rows' => 'reservationSet[*].instancesSet', 'must' => ['requestId'], 'rows_may_miss' => true,
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC',
            'map' => [
                'key' => 'instanceId', 'kind' => ['is' => 'server'], 'name' => ['first_of' => ['tagSet[key=Name].value', 'instanceId']], 'project_key' => $project, 'region' => 'placement.availabilityZone',
                'state' => ['instanceState.name', 'one_of' => ['pending' => 'on', 'running' => 'on', 'stopping' => 'off', 'stopped' => 'off', 'shutting-down' => 'ending', 'terminated' => 'ended']],
            ],
            'parts' => [
                'disks' => [
                    'ask' => $ec2('DescribeVolumes'), 'rows' => 'volumeSet',
                    // Bound to no server it still costs.
                    'map' => ['key' => 'volumeId', 'kind' => ['is' => 'volume'], 'name' => ['first_of' => ['tagSet[key=Name].value', 'volumeId']], 'project_key' => $project, 'region' => 'availabilityZone', 'disk_gb' => 'size', 'made_at' => 'createTime', 'state' => ['status', 'one_of' => ['creating' => 'on', 'in-use' => 'on', 'available' => 'off', 'deleting' => 'ending', 'deleted' => 'ended', 'error' => 'unknown']]],
                ],
                'databases' => [
                    'ask' => $ask('rds', '2014-10-31', 'DescribeDBInstances', ['MaxRecords' => '{size}', 'Marker' => '{cursor}']), 'pages' => ['kind' => 'cursor', 'param' => 'Marker', 'next' => 'DescribeDBInstancesResult.Marker'], 'rows' => 'DescribeDBInstancesResult.DBInstances', 'must' => ['ResponseMetadata.RequestId'],
                    'map' => [
                        'key' => 'DBInstanceArn', 'kind' => ['is' => 'database'], 'name' => 'DBInstanceIdentifier', 'region' => 'AvailabilityZone', 'disk_gb' => 'AllocatedStorage', 'made_at' => 'InstanceCreateTime',
                        'state' => ['DBInstanceStatus', 'one_of' => ['available' => 'on', 'backing-up' => 'on', 'creating' => 'on', 'maintenance' => 'on', 'modifying' => 'on', 'rebooting' => 'on', 'starting' => 'on', 'storage-full' => 'on', 'storage-optimization' => 'on', 'upgrading' => 'on', 'stopping' => 'off', 'stopped' => 'off', 'deleting' => 'ending']],
                    ],
                ],
            ],
            'gaps' => [
                'cpu' => 'AWS tells the type of a server and not its size in one number.', 'memory_mb' => 'Told only with the type of a server.', 'price_month' => 'AWS tells no price beside a server. What it costs is in the costs.',
                'made_at' => 'Of a server only when it was last started is told, and that is not when it was made.',
            ],
        ],
    ],
    'gaps' => [
        'en' => ['Servers, disks and databases are those of one region. For another region connect the account once more and leave its costs off, or they are there twice.', 'The costs are those before any division of a yearly payment over its months: such a payment stands on the day it was billed. Credits, refunds and taxes stand apart.', 'Only the costs of this one account are asked for, also where it pays for an organisation. Connect each other account on its own.', 'Until the bill of a month is written its days are an estimate and are told as one.', 'How far a key reaches is not told by AWS. Give one with the four rights named above and no other.'],
        'ar' => ['الخوادم والأقراص وقواعد البيانات هي ما في منطقة واحدة. لمنطقة أخرى اربط الحساب مرة ثانية واترك تكاليفه متوقفة حتى لا تُحسب مرتين.', 'التكاليف قبل توزيع أي دفعة سنوية على أشهرها، فالدفعة تظهر في يوم احتسابها. الأرصدة الدائنة والمبالغ المعادة والضرائب منفصلة.', 'لا يُسأل إلا عن تكاليف هذا الحساب وحده، حتى لو كان يدفع عن مؤسسة كاملة. اربط كل حساب آخر على حدة.', 'أيام الشهر تقديرية حتى تصدر فاتورته، وتُذكر على أنها كذلك.', 'لا يذكر AWS مدى صلاحيات المفتاح، فأعطِ مفتاحاً بالصلاحيات الأربع المذكورة أعلاه دون غيرها.'],
    ],
    'costs' => null,
];
