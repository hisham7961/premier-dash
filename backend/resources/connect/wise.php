<?php

declare(strict_types=1);

/**
 * Wise, for the owner's own business account. Each balance is an account of its own. Amounts are numbers in the main unit,
 * an amount that went out is negative and holds its fee, moments are UTC.
 */
$at = 'https://docs.wise.com/api-reference';
$version = '/2026Q4';

return [
    'key' => 'wise', 'version' => 1, 'names' => ['en' => 'Wise', 'ar' => 'وايز'],
    'area' => 'banking',
    'api' => ['version' => '2026Q4', 'read_on' => '2026-12-26', 'documents' => [
        'movements' => "{$at}/balance-statement/balancestatementget", 'balances' => "{$at}/balance/balanceget", 'accounts' => "{$at}/balance/balancelist",
        'keys' => 'https://docs.wise.com/guides/developer/auth-and-security/personal-api-token', 'second_step' => 'https://docs.wise.com/guides/developer/auth-and-security/sca-and-2fa', 'versions' => 'https://docs.wise.com/guides/developer/global-versioning',
    ]],
    'settings' => [[
        'key' => 'profile', 'names' => ['en' => 'Number of the business profile', 'ar' => 'رقم الملف التجاري'], 'example' => '10000001', 'pattern' => '/^[1-9][0-9]{0,18}$/',
        'says' => ['en' => 'Wise calls it the profile ID of the business. A personal profile of the same person has another number and does not belong here.', 'ar' => 'تسميه وايز معرّف الملف (profile ID) الخاص بالنشاط. للملف الشخصي للشخص نفسه رقم آخر ولا مكان له هنا.'],
    ]],
    'hosts' => ['api.wise.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Personal API token', 'ar' => 'رمز الواجهة الشخصي'], 'says' => ['en' => 'A token made for this platform alone.', 'ar' => 'رمز أُنشئ لهذه المنصة وحدها.']]],
        'reads' => ['balances', 'balance_statements'],
        'wide' => [
            'en' => 'Wise describes no token that only reads: whoever holds this one could also prepare a transfer. The platform asks Wise for balances and statements only and has no way to send it anything. If you do not want to give it, bring in the statement of Wise as a file instead.',
            'ar' => 'لا تصف وايز رمزاً للقراءة فقط: من يحمل هذا الرمز يستطيع أيضاً تجهيز تحويل. المنصة تطلب من وايز الأرصدة وكشوف الحساب فقط ولا تملك طريقة لإرسال أي شيء إليها. إن لم ترغب في إعطائه، فأدخل كشف حساب وايز كملف بدلاً منه.',
        ],
        'how' => [
            'en' => 'Sign in to Wise with the business account and open the settings of the account. Under Accounting integrations scroll to Developer tools, choose API tokens and add a new token. Wise asks for its second step. The token stays valid until you delete it in the same place.',
            'ar' => 'سجّل الدخول إلى وايز بحساب النشاط وافتح إعدادات الحساب. ضمن Accounting integrations انزل إلى Developer tools واختر API tokens ثم أضف رمزاً جديداً. تطلب وايز خطوة التحقق الثانية. يبقى الرمز صالحاً حتى تحذفه من المكان نفسه.',
        ],
    ],
    'probe' => ['path' => $version.'/profiles/{profile}/balances', 'query' => ['types' => 'STANDARD,SAVINGS'], 'must' => ['[0].id']],
    'sources' => ['kind' => 'bank_account', 'is_one_everywhere' => true, 'list' => ['ask' => ['path' => $version.'/profiles/{profile}/balances', 'query' => ['types' => 'STANDARD,SAVINGS']], 'rows' => '', 'key' => 'id', 'name' => 'currency', 'currency' => 'currency', 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['status' => []],
    'datasets' => [
        'movements' => [
            'ask' => ['path' => $version.'/profiles/{profile}/balance-statements/{source}/statement.json', 'query' => ['currency' => '{currency}', 'intervalStart' => '{since}', 'intervalEnd' => '{until}', 'type' => 'COMPACT']],
            'pages' => ['kind' => 'none'], 'rows' => 'transactions', 'must' => ['endOfStatementBalance.value'],
            'by' => ['kind' => 'changed', 'as' => 'iso', 'overlap_minutes' => 4_320], 'days' => ['back' => 2_555, 'at_once' => 365], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC',
            'map' => [
                // A payment that came back carries the number of the one that went out.
                'key' => ['join' => ['referenceNumber', 'type']], 'state' => ['is' => 'booked', 'says' => 'A statement holds what is booked.'], 'booked_on' => ['date', 'moment'], 'currency' => 'amount.currency', 'amount' => ['amount.value', 'money'],
                'fee' => ['totalFees.value', 'money'], 'balance_after' => ['runningBalance.value', 'money'], 'reference' => 'referenceNumber', 'about' => ['first_of' => ['details.paymentReference', 'details.description']],
                'other_side' => ['first_of' => ['details.merchant.name', 'details.senderName'], 'person:party'],
                'kind' => ['details.type', 'one_of' => [
                    'CARD' => 'card', 'CARD_CASHBACK' => 'card', 'CARD_ORDER_CHECKOUT' => 'card', 'CONVERSION' => 'exchange', 'DEPOSIT' => 'transfer', 'TRANSFER' => 'transfer', 'MONEY_ADDED' => 'transfer', 'INCOMING_CROSS_BALANCE' => 'transfer', 'OUTGOING_CROSS_BALANCE' => 'transfer',
                    'DIRECT_DEBIT' => 'transfer', 'BALANCE_INTEREST' => 'interest', 'ACCRUAL_CHARGE' => 'fee', 'ACQUIRING_PAYMENT' => 'payout', 'BALANCE_ADJUSTMENT' => 'other', 'INVESTMENT_TRADE_ORDER' => 'other', 'UNKNOWN' => 'unknown',
                ], 'else' => 'unknown'],
                'original_amount' => ['exchangeDetails.forAmount.value', 'money', 'of' => 'original_currency'], 'original_currency' => 'exchangeDetails.forAmount.currency', 'rate' => ['exchangeDetails.rate', 'decimal'],
            ],
            'gaps' => ['value_on' => 'The statement gives one moment.', 'other_side_kind' => 'Not told.', 'reverses_key' => 'What came back carries the same reference as what went out.'],
        ],
        'balances' => [
            'ask' => ['path' => $version.'/profiles/{profile}/balances/{source}'], 'pages' => ['kind' => 'none'], 'rows' => '', 'one_row' => true, 'must' => ['amount.value'],
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC', 'shape' => 'wise',
            'map' => ['key' => ['join' => ['@kind', 'currency', '@read_on']], 'at' => '@read_at', 'kind' => ['@kind', 'one_of' => ['available' => 'available', 'booked' => 'booked', 'reserved' => 'reserved']], 'currency' => '@amount.currency', 'amount' => ['@amount.value', 'money']],
        ],
    ],
    'gaps' => [
        'en' => [
            'Wise lets the owner of an account read its statement this way only where the business is registered in the United States, Canada, Australia, New Zealand, Singapore or Malaysia. Everywhere else Wise asks for a second step by a person each time: download the statement there and bring it in as a file.',
            'Balances in investments can move by themselves. What they are worth is not read.',
        ],
        'ar' => [
            'تسمح وايز لصاحب الحساب بقراءة كشف حسابه بهذه الطريقة فقط إذا كان النشاط مسجلاً في الولايات المتحدة أو كندا أو أستراليا أو نيوزيلندا أو سنغافورة أو ماليزيا. في غيرها تطلب وايز خطوة تحقق من شخص في كل مرة: نزّل الكشف من هناك وأدخله كملف.',
            'الأرصدة المستثمرة قد تتغيّر قيمتها وحدها، ولا تُقرأ قيمتها.',
        ],
    ],
    'costs' => null,
];
