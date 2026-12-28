<?php

declare(strict_types=1);

/**
 * PayPal, by the list of what happened in the account. One list tells sales, refunds, chargebacks and withdrawals by
 * their code, so each dataset reads it with codes of its own. The list of disputes itself needs a right that can also
 * answer them, and is not read.
 */
$codes = 'https://developer.paypal.com/reports/reference/t-codes';
$spec = 'https://developer.paypal.com/api/transaction-search/v1/search-get/';
$iso = ['PayPal-Enforce-ISO8601-Format' => 'true'];
$told = static fn (string $fields, array $by, array $map, array $gaps): array => [
    'ask' => ['path' => '/v1/reporting/transactions', 'headers' => $iso, 'size' => 100, 'query' => ['start_date' => '{since}', 'end_date' => '{until}', 'fields' => $fields, 'balance_affecting_records_only' => 'Y', 'page_size' => '{size}', 'page' => '{page}']],
    'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'total_pages', 'of_is' => 'pages'], 'rows' => 'transaction_details', 'must' => ['account_number'],
    'by' => ['kind' => 'changed', 'as' => 'iso', 'overlap_minutes' => 17_280], 'days' => ['back' => 1_094, 'at_once' => 14], 'every_minutes' => ['least' => 60, 'usual' => 180], 'zone' => 'UTC', 'shape' => 'paypal',
    'keep_if' => ['transaction_info.transaction_event_code' => $by],
    // Whether the days asked for are those a transaction was made or changed on is not said. So no moment of a change is told:
    // by one, a transaction that was not named would be taken as gone.
    'map' => ['key' => 'transaction_info.transaction_id', 'currency' => 'transaction_info.transaction_amount.currency_code', 'amount' => ['@size', 'money']] + $map,
    'gaps' => $gaps,
];
$at = 'transaction_info.transaction_initiation_date';
$status = 'transaction_info.transaction_status';

return [
    'key' => 'paypal', 'version' => 1, 'names' => ['en' => 'PayPal', 'ar' => 'باي بال'],
    'area' => 'payments',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => ['transactions' => $spec, 'codes' => $codes, 'balances' => 'https://developer.paypal.com/api/transaction-search/v1', 'signing_in' => 'https://developer.paypal.com/api/rest/authentication/']],
    'hosts' => ['api-m.paypal.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [['key' => 'client_id', 'names' => ['en' => 'Client ID', 'ar' => 'معرّف التطبيق']], ['key' => 'client_secret', 'names' => ['en' => 'Secret', 'ar' => 'سر التطبيق']]],
        'ask' => ['path' => '/v1/oauth2/token', 'basic' => ['client_id', 'client_secret'], 'body' => ['grant_type' => 'client_credentials']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in', 'scopes' => 'scope'],
        'reads' => ['https://uri.paypal.com/services/reporting/search/read', 'https://uri.paypal.com/services/reporting/balances/read'],
        'refuses' => ['*/services/payments/*', '*/payments/payouts*', '*/services/disputes/update*', '*/services/invoicing*', '*/services/vault/*', '*/services/subscriptions*'],
        'how' => [
            'en' => 'With the business account open developer.paypal.com, Apps & Credentials, switch to Live and create an app only for this platform. Under its features switch on Transaction search and switch off everything else, above all accepting payments, payouts, invoicing and disputes: this platform refuses an app that can move money. Copy the client ID and the secret. It can take some hours until PayPal gives the right to search.',
            'ar' => 'افتح developer.paypal.com بحساب الأعمال، ثم Apps & Credentials، وانتقل إلى Live وأنشئ تطبيقاً لهذه المنصة فقط. فعّل من ميزاته Transaction search وأوقف ما عداها، وخصوصاً استقبال المدفوعات والتحويلات والفواتير والاعتراضات: ترفض هذه المنصة أي تطبيق يستطيع تحريك الأموال. انسخ معرّف التطبيق وسره. قد تمر ساعات حتى يمنح PayPal صلاحية البحث.',
        ],
    ],
    'probe' => ['path' => '/v1/reporting/balances', 'headers' => $iso, 'must' => ['account_id', 'balances'], 'name' => 'account_id'],
    'sources' => ['kind' => 'payment_account', 'is_one_everywhere' => true, 'one' => ['key' => 'account_id', 'name' => 'account_id', 'currency' => 'balances[0].currency']],
    'limits' => ['every_ms' => 250, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'name', 'is' => 'error_inside', 'says' => 'name', 'words' => ['NOT_AUTHORIZED' => 'not_allowed', 'INVALID_REQUEST' => 'bad_question', 'RATE_LIMIT_REACHED' => 'too_fast', 'INTERNAL_SERVICE_ERROR' => 'their_fault']]]],
    'datasets' => [
        'charges' => $told('transaction_info,payer_info', ['T0000', 'T0002', 'T0003', 'T0004', 'T0005', 'T0006', 'T0007', 'T0010', 'T0011', 'T0012', 'T0013', 'T0018', 'T0019', 'T0023'], [
            'state' => [$status, 'one_of' => ['S' => 'captured', 'V' => 'captured', 'P' => 'unknown', 'D' => 'failed']], 'said_state' => $status,
            'way' => ['transaction_info.instrument_type', 'one_of' => ['PayPal' => 'wallet', 'Venmo' => 'wallet', 'Credit Card' => 'card', 'Debit Card' => 'card'], 'else' => 'unknown'],
            'captured' => ['@captured', 'money'], 'refunded' => ['@refunded', 'money'], 'fee' => ['@fee', 'money'], 'net' => ['@net', 'money'],
            'order_number' => 'transaction_info.invoice_id', 'invoice_number' => 'transaction_info.invoice_id', 'customer' => ['payer_info.email_address', 'person:customer'],
            'made_at' => $at, 'captured_at' => '@taken_at', 'is_test' => ['is' => false, 'says' => 'The invented payments of PayPal stand at another address, which is not asked.'],
        ], [
            'state' => 'Only what moved the balance is read. An authorisation that was not captured is not among it.',
            'order_number' => 'PayPal passes on one number, called the invoice ID, which the shop chooses. It is read as the number of the order too.',
            'refunded' => 'What was given back is told by the refunds. Only a payment that was reversed says it by itself.',
            'fee_tax' => 'PayPal does not divide its fee into fee and tax.',
            'payout_key' => 'A withdrawal takes a part of the balance. PayPal does not say which payments are in it.',
        ]),
        'refunds' => $told('transaction_info', ['T1107', 'T1120'], [
            'state' => [$status, 'one_of' => ['S' => 'done', 'P' => 'asked', 'D' => 'failed', 'V' => 'failed']], 'charge_key' => '@about', 'fee_back' => ['@fee_back', 'money'], 'made_at' => $at,
        ], ['reason' => 'PayPal gives no reason with a refund.']),
        'disputes' => $told('transaction_info', ['T1106', 'T1201'], [
            'state' => ['is' => 'unknown', 'says' => 'How it ended stands in a list that needs a right which could also answer a dispute.'], 'charge_key' => '@about', 'opened_at' => $at,
        ], [
            'state' => 'Only that the money was taken back is known, not how the dispute stands.',
            'fee' => 'The fee of a chargeback is a movement of its own and is not joined to it.',
            'recovered' => 'What came back of a chargeback is not joined to it.',
        ]),
        'payouts' => $told('transaction_info', ['T0400', 'T0401', 'T0403'], [
            'state' => [$status, 'one_of' => ['S' => 'paid', 'P' => 'on_the_way', 'D' => 'failed', 'V' => 'failed']], 'said_state' => $status, 'made_on' => [$at, 'moment'], 'fees' => ['@fee', 'money'], 'reference' => 'transaction_info.bank_reference_id',
        ], [
            'payout_items' => 'PayPal does not say which payments are in a withdrawal.',
            'arrived_on' => 'PayPal tells when it sent the money, not when it arrived. The bank says that.',
            'account_hint' => 'PayPal does not tell the bank account.',
        ]),
        'balances' => [
            'ask' => ['path' => '/v1/reporting/balances', 'headers' => $iso], 'pages' => ['kind' => 'none'], 'rows' => '', 'one_row' => true, 'must' => ['account_id', 'balances'],
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC', 'shape' => 'paypal',
            'map' => ['key' => ['join' => ['kind', 'currency', '@read_on']], 'at' => 'at', 'kind' => ['kind', 'one_of' => ['booked' => 'booked', 'available' => 'available', 'reserved' => 'reserved']], 'currency' => 'currency', 'amount' => ['amount', 'money']],
        ],
    ],
    'gaps' => [
        'en' => ['A transaction can take three hours until PayPal lists it.', 'PayPal does not say whether it lists a transaction by the day it was made or the day it changed. The last twelve days are read again each time, a later change may be seen only when the past is read again, and no transaction is taken as gone.', 'Payments the company itself makes with PayPal, and exchanges between its currencies, are not read. They can be brought in as a file.'],
        'ar' => ['قد تتأخر المعاملة حتى ثلاث ساعات قبل أن يدرجها PayPal.', 'لا يذكر PayPal هل يدرج المعاملة بيوم إجرائها أم بيوم تغيّرها. لذلك تُعاد قراءة آخر اثني عشر يوماً في كل مرة، وقد لا يظهر تغيير لاحق إلا عند إعادة قراءة الماضي، ولا تُعدّ أي معاملة محذوفة.', 'لا تُقرأ المدفوعات التي تدفعها الشركة نفسها عبر PayPal ولا التحويل بين عملاتها، ويمكن إدخالها من ملف.'],
    ],
    'costs' => null,
];
