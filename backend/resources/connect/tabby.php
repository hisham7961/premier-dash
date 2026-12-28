<?php

declare(strict_types=1);

/**
 * Tabby. Amounts are texts in the main unit, moments are UTC. A capture and a refund stand inside the payment and move no
 * date of it that could be asked for, so the payments of the last weeks are read again each time.
 */
$at = 'https://docs.tabby.ai/api-reference';
$payments = static fn (array $query): array => ['path' => '/api/v2/payments', 'query' => $query + ['created_at__gte' => '{since}', 'created_at__lte' => '{until}', 'limit' => '{size}', 'offset' => '{offset}'], 'size' => 20];
$pages = ['kind' => 'offset', 'of' => 'pagination.total_count'];
$by = static fn (int $days): array => ['kind' => 'changed', 'as' => 'iso', 'overlap_minutes' => $days * 1_440];
$real = ['is_test' => [false]];

return [
    'key' => 'tabby', 'version' => 1, 'names' => ['en' => 'Tabby', 'ar' => 'تابي'],
    'area' => 'payments',
    'api' => ['version' => 'v2', 'read_on' => '2026-12-26', 'documents' => [
        'charges' => "{$at}/payments/list-of-all-payments", 'disputes' => "{$at}/disputes/get-disputes-list", 'addresses' => "{$at}/overview",
        'states' => 'https://docs.tabby.ai/pay-in-4-custom-integration/payment-statuses', 'keys' => 'https://docs.tabby.ai/merchant-dashboard/stores-and-listing', 'payouts' => 'https://docs.tabby.ai/merchant-dashboard/payouts-and-settlements/settlement-reports',
    ]],
    'settings' => [[
        'key' => 'country', 'names' => ['en' => 'Country of the store', 'ar' => 'بلد المتجر'], 'one_of' => ['api.tabby.ai', 'api.tabby.sa'],
        'says' => ['en' => 'api.tabby.ai for the Emirates (the dashboard is at merchant.tabby.ai), api.tabby.sa for Saudi Arabia (merchant.tabby.sa). Connect each country by itself.', 'ar' => 'api.tabby.ai للإمارات (اللوحة على merchant.tabby.ai)، وapi.tabby.sa للسعودية (merchant.tabby.sa). اربط كل دولة على حدة.'],
    ], [
        'key' => 'store', 'names' => ['en' => 'Merchant code', 'ar' => 'رمز التاجر'], 'example' => 'invented_store', 'pattern' => '/^[A-Za-z0-9_-]{1,60}$/',
        'says' => ['en' => 'It stands beside the keys in the dashboard.', 'ar' => 'تجده بجانب المفاتيح في اللوحة.'],
    ]],
    'hosts' => ['{country}'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'key', 'names' => ['en' => 'Live secret key', 'ar' => 'المفتاح السري المباشر'], 'says' => ['en' => 'Begins with sk_. The public key reads nothing.', 'ar' => 'يبدأ بـ sk_. المفتاح العام لا يقرأ شيئاً.']]],
        'reads' => ['payments', 'disputes'],
        'wide' => [
            'en' => 'Tabby gives a store one secret key and no key that only reads: whoever holds it could also give money back. The platform asks Tabby questions only and has no way to send it anything. If you do not want to give this key, bring in the settlement reports as files instead.',
            'ar' => 'تمنح تابي المتجر مفتاحاً سرياً واحداً ولا تتيح مفتاحاً للقراءة فقط: من يحمله يستطيع أيضاً إعادة المبالغ. المنصة تقرأ من تابي فقط ولا تملك طريقة لإرسال أي شيء إليها. إن لم ترغب في إعطاء هذا المفتاح، فأدخل تقارير التسوية كملفات بدلاً منه.',
        ],
        'how' => [
            'en' => 'In the Tabby dashboard, as the admin of the workspace, open Sales, Stores, and choose Integrations under the store. Copy the live secret key and the merchant code. A key can only be taken back by Tabby: write to partner support if it was ever seen by somebody else.',
            'ar' => 'في لوحة تابي وبصفة مدير مساحة العمل افتح Sales ثم Stores واختر Integrations تحت المتجر. انسخ المفتاح السري المباشر ورمز التاجر. لا تُلغي المفتاح إلا تابي: راسل دعم الشركاء إن اطّلع عليه شخص آخر.',
        ],
    ],
    'probe' => ['path' => '/api/v2/payments', 'query' => ['limit' => 1, 'offset' => 0], 'must' => ['pagination.total_count']],
    'sources' => ['kind' => 'payment_account', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'store'], 'name' => ['setting' => 'store']]],
    'limits' => ['every_ms' => 250, 'again_after' => 'Retry-After'],
    'errors' => ['status' => []],
    'datasets' => [
        'charges' => [
            'ask' => $payments([]), 'pages' => $pages, 'rows' => 'payments',
            'by' => $by(14), 'days' => ['back' => 1_095, 'at_once' => 31], 'every_minutes' => ['least' => 30, 'usual' => 60], 'zone' => 'UTC', 'shape' => 'tabby',
            'map' => [
                'key' => 'id', 'state' => ['@state', 'one_of' => ['authorised' => 'authorised', 'captured' => 'captured', 'partly_captured' => 'partly_captured', 'voided' => 'voided', 'CREATED' => 'unknown', 'REJECTED' => 'failed', 'EXPIRED' => 'expired']], 'said_state' => 'status', 'way' => ['is' => 'later'],
                'currency' => 'currency', 'amount' => ['amount', 'money'], 'captured' => ['@captured', 'money'], 'refunded' => ['@refunded', 'money'], 'order_number' => 'order.reference_id', 'customer' => ['first_of' => ['buyer.email', 'buyer.phone'], 'person:customer'],
                'made_at' => 'created_at', 'captured_at' => '@captured_at', 'is_test' => 'is_test',
            ],
            'gaps' => [
                'fee' => 'Tabby tells its fees in the settlement report only: bring it in as a file.', 'net' => 'Told in the settlement report only.', 'payout_key' => 'Told in the settlement report only.', 'expected_on' => 'Not told.',
                'captured' => 'What was captured more than two weeks after the order is seen with the next reading of the past.',
            ],
        ],
        'refunds' => [
            'ask' => $payments(['status' => 'closed']), 'pages' => $pages, 'rows' => 'payments',
            'by' => $by(60), 'days' => ['back' => 1_095, 'at_once' => 92], 'every_minutes' => ['least' => 180, 'usual' => 1_440], 'zone' => 'UTC', 'shape' => 'tabby', 'keep_if' => $real,
            'map' => ['key' => 'id', 'charge_key' => '@payment.id', 'currency' => '@payment.currency', 'amount' => ['amount', 'money'], 'state' => ['is' => 'done', 'says' => 'Tabby lists a refund in the payment once it was made.'], 'made_at' => 'created_at'],
            'gaps' => ['fee_back' => 'What of the fee comes back is told in the settlement report only.', 'reason' => 'A free text that can hold a name. It is not taken in.'],
        ],
        'disputes' => [
            'ask' => ['path' => '/api/v1/disputes', 'query' => ['created_at_gte' => '{since}', 'created_at_lte' => '{until}', 'page_token' => '{cursor}'], 'size' => 100], 'pages' => ['kind' => 'cursor', 'param' => 'page_token', 'next' => 'next_page_token'], 'rows' => 'disputes',
            'by' => $by(90), 'days' => ['back' => 1_095], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'charge_key' => 'payment_id', 'currency' => 'currency', 'amount' => ['amount', 'money'], 'reason' => 'reason', 'opened_at' => 'created_at', 'answer_by' => 'expired_at',
                'state' => ['status', 'one_of' => ['new' => 'open', 'evidence_merchant' => 'open', 'evidence_customer' => 'in_review', 'in_progress' => 'in_review', 'declined' => 'won', 'refunded' => 'lost', 'cancelled' => 'closed']],
            ],
            'gaps' => ['closed_at' => 'The list does not tell when a dispute ended.', 'fee' => 'Told in the settlement report only.', 'order_key' => 'Known by the payment.'],
        ],
    ],
    'gaps' => [
        'en' => ['Payouts, fees and VAT are not in the interface of Tabby. They stand in the settlement report, which Tabby sends by e-mail and offers in the dashboard under Money: bring it in as a file.', 'Tabby does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.'],
        'ar' => ['لا تتيح واجهة تابي الدفعات المحوّلة ولا الرسوم ولا الضريبة. تجدها في تقرير التسوية الذي ترسله تابي بالبريد وتتيحه في اللوحة ضمن Money: أدخله كملف.', 'لا تذكر تابي لمن المفتاح. بعد إعطاء مفتاح آخر لا يُقرأ شيء حتى يسند شخصٌ المصدر إلى شركته مرة أخرى.'],
    ],
    'costs' => null,
];
