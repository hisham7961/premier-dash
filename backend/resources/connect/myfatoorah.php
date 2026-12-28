<?php

declare(strict_types=1);

/**
 * MyFatoorah, by its reports, which only read. Amounts are texts in the main unit, with three places where the account
 * is in dinars or rials of Oman; days and moments are UTC. Each country has an address and a key of its own.
 */
$at = 'https://docs.myfatoorah.com/reference';
$list = static fn (string $path, array $query, int $size): array => ['path' => $path, 'query' => $query + ['page' => '{page}', 'pageSize' => '{size}'], 'size' => $size];
$pages = ['kind' => 'number', 'from' => 1, 'of' => 'Data.Pagination.PagesCount', 'of_is' => 'pages'];
$span = ['fromDate' => '{since}', 'toDate' => '{until}'];
// The span is that of the tries to pay, not of the invoice.
$by = ['kind' => 'changed', 'as' => 'iso', 'overlap_minutes' => 4_320];
// A payment that was only authorised is taken days later, without another day to ask for it by.
$long = ['overlap_minutes' => 20_160] + $by;
$often = ['least' => 30, 'usual' => 60];
$entry = static fn (string $for, string $moment, array $map, array $gaps): array => [
    'ask' => $list('/v3/reports/accountStatement', ['entryFor' => $for] + $span, 500), 'pages' => $pages, 'rows' => 'Data.Items', 'must' => ['IsSuccess'],
    'by' => $by, 'days' => ['back' => 1_095], 'every_minutes' => $often, 'zone' => 'UTC',
    'map' => ['key' => 'Entry.Id', 'currency' => 'Amount.BaseCurrency', 'amount' => ['Amount.Value', 'money'], $moment => 'Entry.Date'] + $map, 'gaps' => $gaps,
];

return [
    'key' => 'myfatoorah', 'version' => 1, 'names' => ['en' => 'MyFatoorah', 'ar' => 'ماي فاتورة'],
    'area' => 'payments',
    'api' => ['version' => 'v3', 'read_on' => '2026-12-26', 'documents' => [
        'reports' => 'https://docs.myfatoorah.com/docs/reports', 'charges' => "{$at}/get-invoices-report", 'payouts' => "{$at}/get-deposits-report", 'payout_items' => "{$at}/get-deposited-invoices-report", 'statement' => "{$at}/get-account-statement", 'keys' => 'https://docs.myfatoorah.com/docs/api-key',
    ]],
    'settings' => [[
        'key' => 'country', 'names' => ['en' => 'Where the account is', 'ar' => 'بلد الحساب'], 'one_of' => ['api', 'api-sa', 'api-ae', 'api-qa', 'api-eg'],
        'says' => ['en' => 'api for Kuwait, Bahrain, Jordan and Oman, api-sa for Saudi Arabia, api-ae for the Emirates, api-qa for Qatar, api-eg for Egypt. An account with several countries has a key for each: connect each by itself.', 'ar' => 'api للكويت والبحرين والأردن وعُمان، وapi-sa للسعودية، وapi-ae للإمارات، وapi-qa لقطر، وapi-eg لمصر. للحساب الذي يشمل عدة دول مفتاح لكل دولة: اربط كل واحدة على حدة.'],
    ], [
        'key' => 'name', 'names' => ['en' => 'Name of the account', 'ar' => 'اسم الحساب'], 'example' => 'invented-store-kw', 'pattern' => '/^[A-Za-z0-9_-]{1,60}$/',
        'says' => ['en' => 'A short name of your own, such as the shop and its country: MyFatoorah tells none.', 'ar' => 'اسم قصير تختاره أنت، كاسم المتجر وبلده، لأن ماي فاتورة لا تذكر اسماً.'],
    ]],
    'hosts' => ['{country}.myfatoorah.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'API key', 'ar' => 'مفتاح الواجهة'], 'says' => ['en' => 'A key with the four rights for reports and no other.', 'ar' => 'مفتاح بصلاحيات التقارير الأربع دون غيرها.']]],
        'reads' => ['GetInvoicesReport', 'GetDepositsReport', 'GetDepositedInvoicesReport', 'GetAccountStatementReport'], 'refuses' => ['*Refund', '*Payment', '*Supplier', 'Transfer*', 'Super*'],
        'how' => [
            'en' => 'In the MyFatoorah portal, with the main account, open Integration Settings, API Key, and add a key. Under Permissions tick only GetInvoicesReport, GetDepositsReport, GetDepositedInvoicesReport and GetAccountStatementReport. Never tick a permission that creates or changes payments, refunds or suppliers. Choose a day on which it ends and note it here. The user who made the key has to stay active, or the key ends with that user.',
            'ar' => 'في بوابة ماي فاتورة وبالحساب الرئيسي افتح Integration Settings ثم API Key وأضف مفتاحاً. حدّد من Permissions هذه الأربع فقط: GetInvoicesReport وGetDepositsReport وGetDepositedInvoicesReport وGetAccountStatementReport. لا تحدّد أبداً صلاحية تنشئ أو تغيّر مدفوعات أو مبالغ معادة أو موردين. اختر تاريخ انتهاء وسجّله هنا. يجب أن يبقى المستخدم الذي أنشأ المفتاح مفعّلاً، وإلا توقف المفتاح معه.',
        ],
    ],
    'probe' => ['path' => '/v3/reports/accountStatement', 'query' => ['page' => 1, 'pageSize' => 1], 'must' => ['Data.Pagination.PagesCount']],
    'sources' => ['kind' => 'payment_account', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'country'], 'name' => ['setting' => 'name'], 'currency' => 'Data.Items[0].Amount.BaseCurrency']],
    'limits' => ['every_ms' => 250, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'IsSuccess', 'in' => [false], 'is' => 'error_inside', 'says' => 'Message']]],
    'datasets' => [
        'charges' => [
            'ask' => $list('/v3/reports/invoices', ['status' => 'ALL'] + $span, 500), 'pages' => $pages, 'rows' => 'Data.Items', 'must' => ['IsSuccess'],
            'by' => $long, 'days' => ['back' => 1_095, 'at_once' => 31], 'every_minutes' => $often, 'zone' => 'UTC', 'shape' => 'myfatoorah',
            'map' => [
                'key' => 'Transaction.PaymentId', 'state' => ['Transaction.Status', 'one_of' => ['SUCCESS' => 'captured', 'AUTHORIZE' => 'authorised', 'FAILED' => 'failed', 'CANCELED' => 'voided', 'INPROGRESS' => 'unknown']], 'said_state' => 'Transaction.Status',
                'way' => ['Transaction.PaymentMethod', 'one_of' => ['KNET' => 'card', 'VISA/MASTER' => 'card', 'AMEX' => 'card', 'mada' => 'card', 'Benefit' => 'card', 'NAPS' => 'card', 'UAE Debit Cards' => 'card', 'Meeza' => 'card', 'Apple Pay' => 'wallet', 'Apple Pay (mada)' => 'wallet', 'Google Pay' => 'wallet', 'STC Pay' => 'wallet', 'Tabby' => 'later', 'Tamara' => 'later'], 'else' => 'unknown'],
                'scheme' => 'Transaction.Card.Brand', 'currency' => 'Amount.PayCurrency', 'amount' => ['Amount.ValueInPayCurrency', 'money'], 'captured' => ['@captured', 'money'],
                'fee' => ['@fee', 'money'], 'fee_tax' => ['@fee_tax', 'money'], 'net' => ['@net', 'money'], 'failure' => 'Transaction.Error.Code',
                'order_number' => 'Invoice.ExternalIdentifier', 'invoice_number' => 'Invoice.Reference', 'customer' => ['@who', 'person:customer'], 'made_at' => 'Transaction.TransactionDate', 'captured_at' => '@taken_at',
                'paid_currency' => '@paid_currency', 'paid_amount' => ['@paid_amount', 'money', 'of' => 'paid_currency'], 'is_test' => ['is' => false, 'says' => 'Invented payments of MyFatoorah stand at another address, which is not asked.'],
            ],
            'gaps' => [
                'state' => 'What becomes of a payment more than two weeks after it was tried is seen when the past is read again.',
                'order_number' => 'Read from the external identifier the shop sends with an invoice, where it sends one.',
                'fee' => 'Where the customer paid in another currency than that of the account, the fee is told with the items of the deposit.',
                'refunded' => 'What was given back is told by the refunds.', 'rate' => 'MyFatoorah tells both amounts and no rate.',
                'payout_key' => 'Which deposit a payment went into is told by the items of the deposit.',
            ],
        ],
        'refunds' => $entry('REFUND', 'made_at', ['state' => ['is' => 'done', 'says' => 'The statement holds a refund once the money was taken from the account.']], [
            'charge_key' => 'The statement gives the number of the refund and not of the payment.',
            'state' => 'A refund that was taken back later stands in the statement as an entry of its own and is not joined to it.',
        ]),
        'disputes' => $entry('CHARGEBACK', 'opened_at', ['state' => ['is' => 'unknown', 'says' => 'The statement says that the money was taken back, not how the dispute stands.']], [
            'charge_key' => 'The statement does not name the payment.', 'state' => 'Only that the money was taken back is known.',
        ]),
        'payouts' => [
            'ask' => $list('/v3/reports/deposits', $span, 10), 'pages' => $pages, 'rows' => 'Data.Items', 'must' => ['IsSuccess'],
            'by' => $by, 'days' => ['back' => 1_095, 'at_once' => 92], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC', 'shape' => 'myfatoorah', 'keep_if' => ['Deposit.Type' => ['VENDOR']],
            'then' => ['items' => ['path' => '/v3/reports/depositedInvoices', 'query' => ['depositReference' => '{key}', 'page' => '{page}', 'pageSize' => '{size}'], 'size' => 500, 'pages' => $pages, 'rows' => 'Data.Items', 'must' => ['IsSuccess']]],
            'map' => [
                'key' => 'Deposit.Reference', 'state' => ['is' => 'paid', 'says' => 'The report lists what was transferred to the bank.'], 'made_on' => ['Deposit.DepositDate', 'moment'], 'currency' => 'Amount.BaseCurrency', 'amount' => ['Amount.TotalValue', 'money'],
                'gross' => ['@gross', 'money'], 'fees' => ['@fees', 'money'], 'covers_from' => ['@from', 'moment'], 'covers_to' => ['@to', 'moment'], 'reference' => 'Deposit.Reference', 'account_hint' => ['BankAccount.Iban', 'last:4'],
            ],
            'with' => ['payout_items' => ['rows' => '@items', 'map' => [
                'key' => 'id', 'kind' => ['kind', 'one_of' => ['charge' => 'charge']], 'for_kind' => ['is' => 'charge'], 'for_key' => 'payment', 'currency' => 'currency', 'amount' => ['amount', 'money'], 'fee' => ['fee', 'money'], 'net' => ['net', 'money'], 'on_day' => ['on', 'moment'],
            ]]],
            'gaps' => ['payout_items' => 'Where fewer payments are listed for a deposit than MyFatoorah counts in it, none of them is taken and its parts are not known.', 'other' => 'What MyFatoorah kept from a deposit besides its charge for each payment, such as refunds or a subscription, is not among the items of the deposit.', 'arrived_on' => 'MyFatoorah tells when it transferred the money. That it arrived is said by the bank.'],
        ],
        'balances' => [
            // The newest entry comes first and holds what the account came to after it.
            'ask' => ['path' => '/v3/reports/accountStatement', 'query' => ['page' => 1, 'pageSize' => 1]], 'pages' => ['kind' => 'none'], 'rows' => 'Data.Items', 'must' => ['IsSuccess'],
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC',
            'map' => ['key' => ['join' => ['Amount.BaseCurrency', '@read_on']], 'at' => '@read_at', 'kind' => ['is' => 'booked'], 'currency' => 'Amount.BaseCurrency', 'amount' => ['Amount.Balance', 'money']],
        ],
    ],
    'gaps' => [
        'en' => ['Fees that are not charged for a single payment, such as a subscription or the fee of a deposit, are in the statement of the account and are not read.', 'How far a key reaches is not told by MyFatoorah. Give one that only reads reports.', 'MyFatoorah does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.'],
        'ar' => ['الرسوم غير المرتبطة بدفعة واحدة، كالاشتراك أو رسوم الإيداع، موجودة في كشف الحساب ولا تُقرأ.', 'لا تذكر ماي فاتورة مدى صلاحيات المفتاح، فأعطِ مفتاحاً يقرأ التقارير فقط.', 'لا تذكر ماي فاتورة لمن المفتاح. بعد إعطاء مفتاح آخر لا يُقرأ شيء حتى يسند شخصٌ المصدر إلى شركته مرة أخرى.'],
    ],
    'costs' => null,
];
