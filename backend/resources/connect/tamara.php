<?php

declare(strict_types=1);

/**
 * Tamara. Its interface lists the claims of customers and nothing else: an order is told only to whoever names its
 * number, and money only in the statement of a settlement, which comes as a file.
 */
$at = 'https://docs.tamara.co/reference';

return [
    'key' => 'tamara', 'version' => 1, 'names' => ['en' => 'Tamara', 'ar' => 'تمارا'],
    'area' => 'payments',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => [
        'disputes' => "{$at}/list-claims", 'terms' => "{$at}/relevant-information-claims", 'keys' => 'https://docs.tamara.co/docs/api-token-management', 'payouts' => 'https://docs.tamara.co/docs/pp-settle-invoice-reports',
    ]],
    'settings' => [[
        'key' => 'name', 'names' => ['en' => 'Name of the account', 'ar' => 'اسم الحساب'], 'example' => 'invented-store-sa', 'pattern' => '/^[A-Za-z0-9_-]{1,60}$/',
        'says' => ['en' => 'A short name of your own, such as the store and its country: Tamara tells none.', 'ar' => 'اسم قصير تختاره أنت، كاسم المتجر وبلده، لأن تمارا لا تذكر اسماً.'],
    ]],
    'hosts' => ['api.tamara.co'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'API token', 'ar' => 'رمز الواجهة'], 'says' => ['en' => 'A token of its own for this platform.', 'ar' => 'رمز خاص بهذه المنصة وحدها.']]],
        'reads' => ['claims'],
        'wide' => [
            'en' => 'Tamara gives no token that only reads: whoever holds it could also give money back. The platform asks Tamara for the list of claims only and has no way to send it anything. If you do not want to give this token, bring in the settlement reports as files instead.',
            'ar' => 'لا تتيح تمارا رمزاً للقراءة فقط: من يحمله يستطيع أيضاً إعادة المبالغ. المنصة تطلب من تمارا قائمة المطالبات فقط ولا تملك طريقة لإرسال أي شيء إليها. إن لم ترغب في إعطاء هذا الرمز، فأدخل تقارير التسوية كملفات بدلاً منه.',
        ],
        'how' => [
            'en' => 'In the Tamara Partners Portal, as an admin, open General settings, API tokens, and generate a new token. Tamara asks for the code it sends by e-mail. Make a token for this platform alone, so that it can be taken back without stopping the shop.',
            'ar' => 'في بوابة شركاء تمارا وبصفة مدير افتح General settings ثم API tokens وأنشئ رمزاً جديداً. تطلب تمارا رمز التحقق المرسل بالبريد. أنشئ رمزاً لهذه المنصة وحدها ليمكن إلغاؤه دون إيقاف المتجر.',
        ],
    ],
    'probe' => ['path' => '/claim-management/partner/v1/claims', 'query' => ['page' => 1, 'limit' => 1], 'must' => ['total']],
    'sources' => ['kind' => 'payment_account', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'name'], 'name' => ['setting' => 'name']]],
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After'],
    'errors' => ['status' => []],
    'datasets' => [
        'disputes' => [
            'ask' => ['path' => '/claim-management/partner/v1/claims', 'query' => ['updated_from' => '{since}', 'updated_to' => '{until}', 'sort' => 'asc', 'page' => '{page}', 'limit' => '{size}'], 'size' => 100],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'total', 'of_is' => 'rows'], 'rows' => 'data', 'must' => ['total'],
            'by' => ['kind' => 'changed', 'as' => 'iso', 'overlap_minutes' => 60], 'days' => ['back' => 1_095], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC', 'shape' => 'tamara',
            'map' => [
                'key' => 'claim_id', 'charge_key' => 'order_id', 'currency' => 'claim_amount.currency', 'amount' => ['claim_amount.amount', 'money'], 'reason' => 'claim_reason', 'opened_at' => 'claim_created_at',
                'state' => ['@state', 'one_of' => [
                    'open' => 'open', 'under_review' => 'in_review', 'cancelled' => 'closed', 'closed' => 'closed',
                    'accepted_by_merchant' => 'lost', 'refunded_from_tamara' => 'lost', 'refunded_from_merchant' => 'lost', 'rejected_by_merchant' => 'closed',
                ], 'else' => 'unknown'],
            ],
            'gaps' => [
                'answer_by' => 'Tamara tells the number of days for an answer and no day.', 'closed_at' => 'The list tells the last change, which need not be the end.', 'order_key' => 'The number of the order at Tamara stands in the key of the payment.',
                'state' => 'How a claim ended that the store refused is told only with the claim itself.',
            ],
        ],
    ],
    'gaps' => [
        'en' => ['Tamara has no list of payments, refunds or settlements in its interface. The settlement report holds all three: download it in the Partners Portal under Billings, Settlement Dashboard, and bring it in as a file.', 'Tamara does not say whose a key is. After another key was given, nothing is read until a person gives the source to its company once more.'],
        'ar' => ['لا تتيح تمارا قائمة بالمدفوعات أو المبالغ المعادة أو التسويات عبر واجهتها. تقرير التسوية يضم الثلاثة: نزّله من بوابة الشركاء ضمن Billings ثم Settlement Dashboard وأدخله كملف.', 'لا تذكر تمارا لمن المفتاح. بعد إعطاء مفتاح آخر لا يُقرأ شيء حتى يسند شخصٌ المصدر إلى شركته مرة أخرى.'],
    ],
    'costs' => null,
];
