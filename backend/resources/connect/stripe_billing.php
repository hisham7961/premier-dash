<?php

declare(strict_types=1);

/**
 * Stripe Billing: subscriptions, their plans and bills, for a product the company sells by subscription. Payments, fees and
 * payouts of the same account are read by the connector stripe. All subscriptions are read each time, since Stripe does not
 * say which ones have changed: what moved is told by the revisions of the row.
 */
$api = 'https://docs.stripe.com/api';
$version = ['Stripe-Version' => '2026-12-16.endive'];
$turned = ['kind' => 'cursor', 'param' => 'starting_after', 'next' => 'data[-1].id', 'more' => 'has_more'];
$all = ['by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC', 'shape' => 'stripe_billing', 'keep_if' => ['livemode' => [true]]];
$every = ['one_of' => ['day' => 'day', 'week' => 'week', 'month' => 'month', 'year' => 'year']];

return [
    'key' => 'stripe_billing', 'version' => 1, 'names' => ['en' => 'Stripe Billing', 'ar' => 'سترايب للاشتراكات'],
    'area' => 'technology',
    'api' => ['version' => '2026-12-16.endive', 'read_on' => '2026-12-27', 'documents' => [
        'subscriptions' => "{$api}/subscriptions/object", 'list' => "{$api}/subscriptions/list", 'plans' => "{$api}/prices/object", 'bills' => "{$api}/invoices/object", 'reductions' => "{$api}/discounts/object",
        'states' => 'https://docs.stripe.com/billing/subscriptions/overview', 'rights' => 'https://docs.stripe.com/keys/permissions-reference', 'keys' => 'https://docs.stripe.com/keys/restricted-api-keys',
    ]],
    'settings' => [[
        'key' => 'account', 'names' => ['en' => 'Account ID', 'ar' => 'معرّف الحساب'], 'example' => 'acct_1Invented0Account', 'pattern' => '/^acct_[A-Za-z0-9]{8,40}$/',
        'says' => ['en' => 'It begins with acct_ and stands in the Stripe Dashboard under Settings, Account details.', 'ar' => 'يبدأ بـ acct_ وتجده في لوحة Stripe ضمن الإعدادات ثم تفاصيل الحساب.'],
    ]],
    'hosts' => ['api.stripe.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'key', 'names' => ['en' => 'Restricted key', 'ar' => 'مفتاح مقيّد'], 'says' => ['en' => 'Begins with rk_live_. A key that begins with sk_ can do everything in the account and does not belong here.', 'ar' => 'يبدأ بـ rk_live_. المفتاح الذي يبدأ بـ sk_ يستطيع فعل كل شيء في الحساب ولا مكان له هنا.']]],
        'reads' => ['subscription_read', 'invoice_read', 'plan_read', 'product_read', 'coupon_read'], 'refuses' => ['*_write'],
        'how' => [
            'en' => 'In the Stripe Dashboard open Developers, API keys, and create a key with custom permissions. Set Read for subscriptions, invoices, prices, products and coupons. Leave everything else at None and choose Write nowhere. Stripe shows the key once: copy it here. It costs nothing.',
            'ar' => 'في لوحة Stripe افتح Developers ثم API keys وأنشئ مفتاحاً بصلاحيات مخصّصة. اختر Read للاشتراكات والفواتير والأسعار والمنتجات والقسائم. اترك ما عدا ذلك على None ولا تختر Write في أي مكان. يعرض Stripe المفتاح مرة واحدة: انسخه إلى هنا. لا رسوم على ذلك.',
        ],
    ],
    'probe' => ['path' => '/v1/subscriptions', 'query' => ['limit' => '1', 'status' => 'all'], 'headers' => $version, 'must' => ['object', 'data']],
    'sources' => ['kind' => 'app', 'is_one_everywhere' => false, 'one' => ['key' => ['setting' => 'account'], 'name' => ['setting' => 'account'], 'zone' => ['is' => 'UTC']]],
    'limits' => ['every_ms' => 100, 'again_after' => 'Retry-After'],
    'errors' => ['body' => [['when' => 'error', 'is' => 'error_inside', 'says' => 'error.type', 'words' => ['invalid_request_error' => 'bad_question', 'api_error' => 'their_fault']]]],
    'datasets' => [
        'subscriptions' => [
            'ask' => ['path' => '/v1/subscriptions', 'headers' => $version, 'size' => 100, 'query' => ['limit' => '{size}', 'status' => 'all', 'expand[]' => ['data.discounts.source.coupon']]], 'pages' => $turned, 'rows' => 'data',
            'map' => [
                'key' => 'id', 'said_state' => 'status', 'plan_key' => '@plan', 'project_key' => ['first_of' => ['metadata.project', '@product']],
                'state' => ['@state', 'one_of' => ['trialing' => 'trial', 'active' => 'active', 'past_due' => 'overdue', 'unpaid' => 'overdue', 'paused' => 'paused', 'ending' => 'ending', 'canceled' => 'ended', 'incomplete_expired' => 'ended', 'incomplete' => 'unknown']],
                'started_at' => ['start_date', 'moment:unix'], 'trial_ends_at' => ['trial_end', 'moment:unix'], 'from_at' => ['@from', 'moment:unix'], 'to_at' => ['@to', 'moment:unix'], 'ends_at' => ['@ends', 'moment:unix'], 'ended_at' => ['ended_at', 'moment:unix'], 'end_reason' => 'cancellation_details.reason',
                'seats' => '@seats', 'price' => ['@price', 'money'], 'currency' => 'currency', 'every' => ['@every.interval'] + $every, 'every_count' => '@every.interval_count', 'is_tax_inside' => '@inside',
                'reduction' => ['@reduction', 'money'], 'reduction_ends_at' => ['@reduction_ends', 'moment:unix'],
            ],
            'gaps' => [
                'price' => 'All items together, for one period, before what is taken off. Not told where an item is charged by use or by steps, or where items are charged in different rhythms.', 'plan_key' => 'Where there are several items, that of the one that costs the most.',
                'reduction' => 'What is taken off each period now, a nought where nothing is. One that is given once ends with the period that runs. Not known where a reduction is for one item alone or the price is not told. A reduction given to the customer and not to the subscription is not told here.', 'customer' => 'Told with the bills.', 'state' => 'One whose first payment never came is told as unknown until Stripe ends it.',
            ],
        ] + $all,
        'plans' => [
            'ask' => ['path' => '/v1/prices', 'headers' => $version, 'size' => 100, 'query' => ['limit' => '{size}', 'type' => 'recurring', 'expand[]' => ['data.product']]], 'pages' => $turned, 'rows' => 'data',
            'map' => ['key' => 'id', 'name' => ['first_of' => ['nickname', 'product.name']], 'project_key' => ['first_of' => ['metadata.project', 'product.id']], 'price' => ['@price', 'money'], 'currency' => 'currency', 'every' => ['recurring.interval'] + $every, 'every_count' => 'recurring.interval_count', 'state' => ['active', 'one_of' => ['true' => 'on', 'false' => 'off']]],
            'gaps' => ['price' => 'Not told where it is charged by use or by steps.', 'limits' => 'What a plan contains is a text for customers and is not read.'],
        ] + $all,
        'bills' => [
            'ask' => ['path' => '/v1/invoices', 'headers' => $version, 'size' => 100, 'query' => ['limit' => '{size}', 'created[gte]' => '{since}', 'created[lte]' => '{until}']], 'pages' => $turned, 'rows' => 'data',
            // A bill can be paid, void or given up long after it was written: the last 60 days are read again.
            'by' => ['kind' => 'changed', 'as' => 'unix', 'overlap_minutes' => 86_400], 'days' => ['back' => 1_825], 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'UTC', 'shape' => 'stripe_billing', 'keep_if' => ['livemode' => [true]],
            'map' => [
                'key' => 'id', 'subscription_key' => 'parent.subscription_details.subscription', 'customer' => ['customer_email', 'person:customer'], 'number' => 'number',
                'state' => ['status', 'one_of' => ['draft' => 'draft', 'open' => 'open', 'paid' => 'paid', 'uncollectible' => 'written_off', 'void' => 'void']],
                'issued_at' => ['@issued', 'moment:unix'], 'due_on' => ['due_date', 'moment:unix'], 'paid_at' => ['status_transitions.paid_at', 'moment:unix'], 'total' => ['@total', 'money'], 'tax' => ['@tax', 'money'], 'paid' => ['@paid', 'money'], 'credit' => ['@credit', 'money'], 'currency' => 'currency',
                'from_day' => ['period_start', 'moment:unix'], 'to_day' => ['period_end', 'moment:unix'],
            ],
            'one' => ['path' => '/v1/invoices/{key}', 'headers' => $version, 'rows' => ''],
            'gaps' => ['state' => 'A bill older than 60 days that is paid later is found again only when the time it was written in is read once more.', 'credit' => 'What was taken back by credit notes.', 'from_day' => 'The time Stripe looked at for this bill. What was paid in advance stands with the subscription.'],
        ],
    ],
    'gaps' => [
        'en' => ['Attempts to pay, fees and payouts are read by the connector for payments of the same account.', 'Steps and use of a price are not read, so such a subscription has no price here.', 'Names, addresses and cards of customers are never kept.'],
        'ar' => ['محاولات الدفع والرسوم والتحويلات يقرؤها موصّل المدفوعات للحساب نفسه.', 'لا تُقرأ الشرائح ولا الاستخدام في السعر، لذلك لا سعر هنا لاشتراك كهذا.', 'لا تُحفظ أبداً أسماء العملاء ولا عناوينهم ولا بطاقاتهم.'],
    ],
    'costs' => null,
];
