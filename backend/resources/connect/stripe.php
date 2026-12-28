<?php

declare(strict_types=1);

/**
 * Stripe, read with a key that may only read. Amounts stand in the smallest unit as Stripe counts it, moments are
 * seconds, days begin at midnight UTC. What is told in several places is put together in `Adapters\Shapes\Stripe`.
 */
$api = 'https://docs.stripe.com/api';
$version = ['Stripe-Version' => '2026-12-16.endive'];
$list = static fn (string $path, array $expand = [], int $size = 100): array => [
    'path' => $path, 'headers' => $version, 'size' => $size,
    'query' => ['limit' => '{size}', 'created[gte]' => '{since}', 'created[lte]' => '{until}'] + ($expand === [] ? [] : ['expand[]' => $expand]),
];
// Stripe names no mark for the next page: it is the number of the last row.
$turned = ['kind' => 'cursor', 'param' => 'starting_after', 'next' => 'data[-1].id', 'more' => 'has_more'];
// Asked by the day each was made, though its state changes for days after: a payment is taken, a payout fails, a dispute is lost.
$since = static fn (int $days): array => ['kind' => 'changed', 'as' => 'unix', 'overlap_minutes' => $days * 1_440];
$often = ['least' => 15, 'usual' => 60];
$real = ['livemode' => [true]];

return [
    'key' => 'stripe', 'version' => 1, 'names' => ['en' => 'Stripe', 'ar' => 'سترايب'],
    'area' => 'payments',
    'api' => ['version' => '2026-12-16.endive', 'read_on' => '2026-12-26', 'documents' => [
        'charges' => "{$api}/charges/object", 'refunds' => "{$api}/refunds/object", 'disputes' => "{$api}/disputes/object", 'payouts' => "{$api}/payouts/object",
        'payout_items' => "{$api}/balance_transactions/list", 'kinds_of_items' => 'https://docs.stripe.com/reports/balance-transaction-types', 'balances' => "{$api}/balance/balance_object",
        'currencies' => 'https://docs.stripe.com/currencies', 'rights' => 'https://docs.stripe.com/keys/permissions-reference', 'keys' => 'https://docs.stripe.com/keys/restricted-api-keys', 'limits' => 'https://docs.stripe.com/rate-limits',
    ]],
    'settings' => [[
        'key' => 'account', 'names' => ['en' => 'Account ID', 'ar' => 'معرّف الحساب'], 'example' => 'acct_1Invented0Account', 'pattern' => '/^acct_[A-Za-z0-9]{8,40}$/',
        'says' => ['en' => 'It begins with acct_ and stands in the Stripe Dashboard under Settings, Account details.', 'ar' => 'يبدأ بـ acct_ وتجده في لوحة Stripe ضمن الإعدادات ثم تفاصيل الحساب.'],
    ]],
    'hosts' => ['api.stripe.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'key', 'names' => ['en' => 'Restricted key', 'ar' => 'مفتاح مقيّد'], 'says' => ['en' => 'Begins with rk_live_. A key that begins with sk_ can do everything in the account and does not belong here.', 'ar' => 'يبدأ بـ rk_live_. المفتاح الذي يبدأ بـ sk_ يستطيع فعل كل شيء في الحساب ولا مكان له هنا.']]],
        'reads' => ['charge_read', 'balance_read', 'payout_read', 'dispute_read'], 'refuses' => ['*_write'],
        'how' => [
            'en' => 'In the Stripe Dashboard open Developers, API keys, and create a key with custom permissions. Set Read for charges and refunds, for the balance, for payouts and for disputes. Leave everything else at None and choose Write nowhere. Stripe shows the key once: copy it here. It costs nothing.',
            'ar' => 'في لوحة Stripe افتح Developers ثم API keys وأنشئ مفتاحاً بصلاحيات مخصّصة. اختر Read لعمليات الدفع والاسترداد، وللرصيد، وللتحويلات، وللاعتراضات. اترك ما عدا ذلك على None ولا تختر Write في أي مكان. يعرض Stripe المفتاح مرة واحدة: انسخه إلى هنا. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/v1/balance', 'headers' => $version, 'must' => ['object', 'available']],
    'sources' => ['kind' => 'payment_account', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'account'], 'name' => ['setting' => 'account'], 'currency' => 'available[0].currency']],
    'limits' => ['every_ms' => 50, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.type', 'words' => ['invalid_request_error' => 'bad_question', 'api_error' => 'their_fault']]]],
    'datasets' => [
        'charges' => [
            'ask' => $list('/v1/charges', ['data.balance_transaction']), 'pages' => $turned, 'rows' => 'data',
            'by' => $since(14), 'days' => ['back' => 1_825], 'every_minutes' => $often, 'zone' => 'UTC', 'shape' => 'stripe',
            'map' => [
                'key' => 'id', 'state' => ['@state', 'one_of' => ['authorised' => 'authorised', 'captured' => 'captured', 'partly_captured' => 'partly_captured', 'failed' => 'failed', 'voided' => 'voided', 'unknown' => 'unknown']], 'said_state' => 'status',
                'way' => ['@way', 'one_of' => [
                    'card' => 'card', 'card_present' => 'card', 'interac_present' => 'card', 'card_in_a_wallet' => 'wallet',
                    'link' => 'wallet', 'paypal' => 'wallet', 'alipay' => 'wallet', 'wechat_pay' => 'wallet', 'cashapp' => 'wallet', 'amazon_pay' => 'wallet', 'revolut_pay' => 'wallet', 'grabpay' => 'wallet', 'mobilepay' => 'wallet', 'twint' => 'wallet', 'kakao_pay' => 'wallet', 'naver_pay' => 'wallet', 'samsung_pay' => 'wallet',
                    'klarna' => 'later', 'afterpay_clearpay' => 'later', 'affirm' => 'later', 'zip' => 'later', 'billie' => 'later', 'alma' => 'later',
                    'us_bank_account' => 'bank', 'ach_debit' => 'bank', 'ach_credit_transfer' => 'bank', 'sepa_debit' => 'bank', 'bacs_debit' => 'bank', 'au_becs_debit' => 'bank', 'acss_debit' => 'bank', 'nz_bank_account' => 'bank', 'customer_balance' => 'bank', 'ideal' => 'bank', 'bancontact' => 'bank', 'eps' => 'bank', 'p24' => 'bank', 'giropay' => 'bank', 'sofort' => 'bank', 'blik' => 'bank', 'fpx' => 'bank', 'pay_by_bank' => 'bank',
                    'oxxo' => 'other', 'konbini' => 'other', 'boleto' => 'other', 'multibanco' => 'other', 'crypto' => 'other',
                ]],
                'scheme' => '@scheme', 'currency' => 'currency', 'amount' => ['@amount', 'money'], 'captured' => ['@captured', 'money'], 'refunded' => ['@refunded', 'money'],
                'fee' => ['@fee', 'money'], 'fee_tax' => ['@fee_tax', 'money'], 'net' => ['@net', 'money'], 'failure' => 'failure_code',
                'order_number' => ['first_of' => ['metadata.order_number', 'metadata.order_id']], 'customer' => ['first_of' => ['billing_details.email', 'receipt_email'], 'person:customer'],
                'made_at' => ['created', 'moment:unix'], 'captured_at' => ['@captured_at', 'moment:unix'],
                'paid_currency' => '@paid_currency', 'paid_amount' => ['@paid_amount', 'money', 'of' => 'paid_currency'], 'rate' => '@rate', 'is_test' => ['livemode', 'one_of' => ['true' => false, 'false' => true]],
            ],
            'one' => ['path' => '/v1/charges/{key}', 'headers' => $version, 'query' => ['expand[]' => ['balance_transaction']], 'rows' => ''],
            'gaps' => [
                'order_number' => 'Stripe knows no order. It is read where the shop writes order_number or order_id into the metadata of a payment.',
                'fee' => 'Where the balance has another currency than the payment, the fee is told with the items of the payout, in that currency.',
                'refunded' => 'Of a payment captured in part, what was given back is told by its refunds alone.',
                'payout_key' => 'Which payout a payment went into is told by the items of the payout.',
                'state' => 'What becomes of a payment more than two weeks after it was made is seen when the past is read again.',
                'expected_on' => 'Stripe tells when the money becomes available in its balance, not when it is paid out.',
            ],
        ],
        'refunds' => [
            'ask' => $list('/v1/refunds', ['data.charge']), 'pages' => $turned, 'rows' => 'data',
            'by' => $since(30), 'days' => ['back' => 1_825], 'every_minutes' => $often, 'zone' => 'UTC', 'shape' => 'stripe', 'keep_if' => ['charge.livemode' => [true]],
            'map' => [
                'key' => 'id', 'charge_key' => '@charge', 'currency' => 'currency', 'amount' => ['@amount', 'money'], 'reason' => 'reason', 'made_at' => ['created', 'moment:unix'],
                'state' => ['status', 'one_of' => ['pending' => 'asked', 'requires_action' => 'asked', 'succeeded' => 'done', 'failed' => 'failed', 'canceled' => 'failed']],
            ],
            'one' => ['path' => '/v1/refunds/{key}', 'headers' => $version, 'query' => ['expand[]' => ['charge']], 'rows' => ''],
            'gaps' => ['state' => 'A refund that fails more than 30 days after it was made is seen when the past is read again.'],
        ],
        'disputes' => [
            'ask' => $list('/v1/disputes'), 'pages' => $turned, 'rows' => 'data',
            'by' => $since(180), 'days' => ['back' => 1_825], 'every_minutes' => $often, 'zone' => 'UTC', 'shape' => 'stripe', 'keep_if' => $real,
            'map' => [
                'key' => 'id', 'charge_key' => 'charge', 'currency' => 'currency', 'amount' => ['@amount', 'money'], 'fee' => ['@fee', 'money'], 'recovered' => ['@recovered', 'money'], 'reason' => 'reason',
                'state' => ['status', 'one_of' => ['warning_needs_response' => 'open', 'needs_response' => 'open', 'appeal_needs_response' => 'open', 'warning_under_review' => 'in_review', 'under_review' => 'in_review', 'appeal_under_review' => 'in_review', 'won' => 'won', 'lost' => 'lost', 'warning_closed' => 'closed', 'prevented' => 'closed']],
                'opened_at' => ['created', 'moment:unix'], 'answer_by' => ['evidence_details.due_by', 'moment:unix'],
            ],
            'one' => ['path' => '/v1/disputes/{key}', 'headers' => $version, 'rows' => ''],
            'gaps' => ['state' => 'How a dispute goes on more than 180 days after it was opened is seen when the past is read again.', 'closed_at' => 'Stripe gives no moment at which a dispute ended.', 'fee' => 'Told only where the balance has the currency of the dispute.'],
        ],
        'payouts' => [
            // Few at once: each brings a list of its own, and a busy shop has thousands of movements in one.
            'ask' => $list('/v1/payouts', size: 10), 'pages' => $turned, 'rows' => 'data',
            'by' => $since(14), 'days' => ['back' => 1_825], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC', 'shape' => 'stripe', 'keep_if' => $real,
            // Stripe says what went into a payout only where it made the payout by itself.
            'then' => ['items' => ['path' => '/v1/balance_transactions', 'headers' => $version, 'query' => ['payout' => '{key}', 'limit' => '{size}'], 'size' => 100, 'pages' => $turned, 'rows' => 'data', 'only_if' => 'automatic']],
            'map' => [
                'key' => 'id', 'state' => ['status', 'one_of' => ['pending' => 'planned', 'in_transit' => 'on_the_way', 'paid' => 'paid', 'failed' => 'failed', 'canceled' => 'cancelled']], 'said_state' => 'status',
                'made_on' => ['created', 'moment:unix'], 'expected_on' => ['arrival_date', 'moment:unix'], 'arrived_on' => ['@arrived', 'moment:unix'], 'currency' => 'currency', 'amount' => ['@amount', 'money'],
                'gross' => ['@gross', 'money'], 'fees' => ['@fees', 'money'], 'refunds' => ['@refunds', 'money'], 'held_back' => ['@held_back', 'money'], 'released' => ['@released', 'money'], 'other' => ['@other', 'money'],
                'covers_from' => ['@from', 'moment:unix'], 'covers_to' => ['@to', 'moment:unix'], 'reference' => '@reference',
            ],
            'with' => ['payout_items' => ['rows' => '@items', 'map' => [
                'key' => 'id', 'kind' => ['kind', 'one_of' => array_combine($kinds = ['charge', 'refund', 'dispute', 'fee', 'tax', 'reserve', 'release', 'adjustment', 'other'], $kinds)],
                'for_key' => 'for_key', 'for_kind' => ['for_kind', 'one_of' => ['charge' => 'charge', 'refund' => 'refund', 'dispute' => 'dispute', 'other' => 'other']],
                'currency' => 'currency', 'amount' => ['amount', 'money'], 'fee' => ['fee', 'money'], 'net' => ['net', 'money'], 'on_day' => ['on', 'moment:unix'],
            ]]],
            'one' => ['path' => '/v1/payouts/{key}', 'headers' => $version, 'rows' => ''],
            'gaps' => [
                'payout_items' => 'Of a payout started by hand Stripe does not say what went into it.',
                'state' => 'A payout that fails more than two weeks after it was made is seen when the past is read again.',
                'account_hint' => 'The last digits of the bank account are not in the payout.',
            ],
        ],
        'balances' => [
            'ask' => ['path' => '/v1/balance', 'headers' => $version], 'pages' => ['kind' => 'none'], 'rows' => '', 'one_row' => true, 'must' => ['object', 'available', 'pending'],
            'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 60, 'usual' => 360], 'shape' => 'stripe', 'keep_if' => $real,
            'map' => ['key' => ['join' => ['kind', 'currency', '@read_on']], 'at' => '@read_at', 'kind' => ['kind', 'one_of' => ['available' => 'available', 'pending' => 'pending', 'reserved' => 'reserved']], 'currency' => 'currency', 'amount' => ['amount', 'money']],
        ],
    ],
    'messages' => [
        'signed' => ['kind' => 'hmac_sha256', 'header' => 'Stripe-Signature', 'parts' => ['moment' => 't', 'mark' => 'v1'], 'over' => 't.body', 'as' => 'hex', 'within_minutes' => 5],
        'once' => 'id', 'kind' => 'type', 'takes' => false, 'secrets' => 'theirs',
        'means' => [
            'charge.succeeded' => ['charges', 'data.object.id'], 'charge.captured' => ['charges', 'data.object.id'], 'charge.failed' => ['charges', 'data.object.id'], 'charge.refunded' => ['charges', 'data.object.id'],
            'refund.created' => ['refunds', 'data.object.id'], 'refund.updated' => ['refunds', 'data.object.id'], 'refund.failed' => ['refunds', 'data.object.id'],
            'charge.dispute.created' => ['disputes', 'data.object.id'], 'charge.dispute.updated' => ['disputes', 'data.object.id'], 'charge.dispute.closed' => ['disputes', 'data.object.id'],
            'payout.created' => ['payouts', 'data.object.id'], 'payout.paid' => ['payouts', 'data.object.id'], 'payout.failed' => ['payouts', 'data.object.id'],
        ],
        'how' => ['en' => 'In the Stripe Dashboard open Developers, Webhooks, and add the address shown here for the events of charges, refunds, disputes and payouts. Copy the signing secret that begins with whsec_.', 'ar' => 'في لوحة Stripe افتح Developers ثم Webhooks وأضف العنوان الظاهر هنا لأحداث الدفع والاسترداد والاعتراض والتحويل، ثم انسخ سر التوقيع الذي يبدأ بـ whsec_.'],
    ],
    'gaps' => [
        'en' => ['How far a key reaches is not told by Stripe. Give one that only reads.', 'The address and the full number of a card or of a bank account are never taken in.', 'Stripe does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.'],
        'ar' => ['لا يذكر Stripe مدى صلاحيات المفتاح، فأعطِ مفتاحاً للقراءة فقط.', 'لا يؤخذ العنوان ولا الرقم الكامل للبطاقة أو الحساب البنكي أبداً.', 'لا يذكر Stripe لمن المفتاح. بعد إعطاء مفتاح آخر لا يُقرأ شيء حتى يسند شخصٌ المصدر إلى شركته مرة أخرى.'],
    ],
    'costs' => null,
];
