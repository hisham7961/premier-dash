<?php

declare(strict_types=1);

/** Mercury. Its accounts are in dollars. Amounts are numbers in the main unit, negative where money went out, moments are UTC. */
$at = 'https://docs.mercury.com/reference';
$dollars = ['is' => 'USD', 'says' => 'Mercury tells no currency: its accounts are held in dollars.'];

return [
    'key' => 'mercury', 'version' => 1, 'names' => ['en' => 'Mercury', 'ar' => 'ميركوري'],
    'area' => 'banking',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => [
        'accounts' => "{$at}/getaccounts", 'balances' => "{$at}/getaccount", 'movements' => "{$at}/listaccounttransactions", 'keys' => 'https://docs.mercury.com/docs/getting-started', 'rights' => 'https://docs.mercury.com/docs/api-token-security-policies',
    ]],
    'settings' => [],
    'hosts' => ['api.mercury.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Read-only API token', 'ar' => 'رمز واجهة للقراءة فقط'], 'says' => ['en' => 'Begins with secret-token:. Copy all of it.', 'ar' => 'يبدأ بـ secret-token:. انسخه كاملاً.']]],
        'reads' => ['read_only'], 'refuses' => ['*Write*', 'RequestSendMoney'],
        'how' => [
            'en' => 'In Mercury open All Settings, Tokens, and create an API token of the kind Read Only. It can send no money and needs no list of addresses. Never choose Read and Write. Mercury shows the token once. It deletes a token nobody used for 45 days, which does not happen while this connection is on.',
            'ar' => 'في Mercury افتح All Settings ثم Tokens وأنشئ رمزاً من نوع Read Only. لا يستطيع إرسال أموال ولا يحتاج إلى قائمة عناوين. لا تختر Read and Write أبداً. يظهر الرمز مرة واحدة. تحذف ميركوري الرمز الذي لم يُستخدم 45 يوماً، ولا يحدث ذلك ما دام هذا الربط يعمل.',
        ],
    ],
    'probe' => ['path' => '/api/v1/accounts', 'query' => ['limit' => 1], 'must' => ['accounts']],
    'sources' => ['kind' => 'bank_account', 'is_one_everywhere' => true, 'list' => [
        'ask' => ['path' => '/api/v1/accounts', 'query' => ['limit' => '{size}', 'order' => 'asc', 'start_after' => '{cursor}'], 'size' => 500], 'pages' => ['kind' => 'cursor', 'param' => 'start_after', 'next' => 'page.nextPage'], 'rows' => 'accounts',
        'key' => 'id', 'name' => 'name', 'currency' => ['is' => 'USD'], 'zone' => ['is' => 'UTC'],
    ]],
    'limits' => ['every_ms' => 300, 'again_after' => 'Retry-After'],
    'errors' => ['status' => []],
    'datasets' => [
        'movements' => [
            'ask' => ['path' => '/api/v1/account/{source}/transactions', 'query' => ['start' => '{since}', 'end' => '{until}', 'order' => 'asc', 'limit' => '{size}', 'offset' => '{offset}'], 'size' => 500],
            'pages' => ['kind' => 'offset', 'of' => 'total'], 'rows' => 'transactions', 'must' => ['total'],
            // What is pending is booked, sent back or falls away some days later, and moves no date that could be asked for.
            'by' => ['kind' => 'changed', 'as' => 'iso', 'overlap_minutes' => 20_160], 'days' => ['back' => 2_555, 'at_once' => 92], 'every_minutes' => ['least' => 30, 'usual' => 120], 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'state' => ['status', 'one_of' => ['pending' => 'pending', 'sent' => 'booked', 'reversed' => 'reversed', 'cancelled' => 'reversed', 'failed' => 'reversed', 'blocked' => 'reversed']],
                // Of these three no money ever moved.
                'is_gone' => ['status', 'one_of' => ['pending' => false, 'sent' => false, 'reversed' => false, 'cancelled' => true, 'failed' => true, 'blocked' => true]],
                'booked_on' => ['first_of' => ['postedAt', 'createdAt'], 'moment'], 'currency' => $dollars, 'amount' => ['amount', 'money'],
                'kind' => ['kind', 'one_of' => [
                    'externalTransfer' => 'transfer', 'internalTransfer' => 'transfer', 'outgoingPayment' => 'transfer', 'incomingDomesticWire' => 'transfer', 'incomingInternationalWire' => 'transfer', 'treasuryTransfer' => 'transfer', 'expenseReimbursement' => 'transfer', 'currencyCloudReturn' => 'transfer', 'exogenousWireDrawdown' => 'transfer',
                    'checkDeposit' => 'other', 'creditCardCredit' => 'card', 'creditCardTransaction' => 'card', 'debitCardCredit' => 'card', 'debitCardTransaction' => 'card',
                    'cardInternationalTransactionFee' => 'fee', 'cardInternationalTransactionFeeRebate' => 'fee', 'cardInternationalTransactionFeeReversal' => 'fee', 'cardInternationalTransactionFeeRebateReversal' => 'fee', 'wireFee' => 'fee', 'personalBankingSubscriptionFee' => 'fee', 'billingEngineSubscriptionFee' => 'fee',
                    'interestPayment' => 'interest', 'other' => 'other',
                ], 'else' => 'unknown'],
                'reference' => 'trackingNumber', 'about' => 'bankDescription', 'other_side' => ['counterpartyName', 'person:party'],
                'original_amount' => ['merchant.amount', 'money:minor', 'of' => 'original_currency'], 'original_currency' => 'merchant.currency',
            ],
            'one' => ['path' => '/api/v1/account/{source}/transaction/{key}', 'rows' => ''],
            'gaps' => ['balance_after' => 'Mercury does not tell what stood on the account after a movement.', 'fee' => 'A fee is a movement of its own.', 'value_on' => 'Not told.', 'other_side_kind' => 'Not told.', 'reverses_key' => 'The list of related transactions names several kinds of relation and is not taken in.'],
        ],
        'balances' => [
            'ask' => ['path' => '/api/v1/account/{source}'], 'pages' => ['kind' => 'none'], 'rows' => '', 'one_row' => true, 'must' => ['currentBalance', 'availableBalance'],
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC', 'shape' => 'mercury',
            'map' => ['key' => ['join' => ['@kind', '@read_on']], 'at' => '@read_at', 'kind' => ['@kind', 'one_of' => ['available' => 'available', 'booked' => 'booked']], 'currency' => $dollars, 'amount' => ['@amount', 'money']],
        ],
    ],
    'gaps' => [
        'en' => ['Read are the checking and savings accounts. The credit card account and Treasury have lists of their own at Mercury and are not read. Bring in their statements as files.'],
        'ar' => ['تُقرأ الحسابات الجارية وحسابات التوفير. لحساب البطاقة الائتمانية وTreasury قوائم خاصة لدى ميركوري ولا تُقرأ: أدخل كشوفها كملفات.'],
    ],
    'costs' => null,
];
