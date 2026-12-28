<?php

declare(strict_types=1);

/**
 * Shopify, by its graph. Everything is told in the money of the store; what the customer paid in stands beside it at
 * Shopify and is not taken. Amounts of an order are those before returns, because refunds are rows of their own here.
 */
$money = static fn (string $field): string => "{$field} { shopMoney { amount } }";
$line = 'id sku name quantity isGiftCard product { id } variant { id } '.$money('originalUnitPriceSet').' '.$money('originalTotalSet').' taxLines { '.$money('priceSet').' } discountAllocations { '.$money('allocatedAmountSet').' }';
$order = 'id name createdAt updatedAt processedAt cancelledAt cancelReason test currencyCode displayFinancialStatus displayFulfillmentStatus taxesIncluded paymentGatewayNames sourceName discountCodes customer { id } shippingAddress { countryCodeV2 } '
    .implode(' ', array_map($money, ['totalPriceSet', 'subtotalPriceSet', 'totalDiscountsSet', 'totalShippingPriceSet', 'totalTaxSet', 'totalTipReceivedSet'])).' additionalFees { '.$money('price').' } fulfillments(first: 1) { createdAt deliveredAt } '
    .'customerJourneySummary { lastVisit { utmParameters { source medium campaign } } }';
$reading = 'A question of the graph that begins with "query" changes nothing: https://shopify.dev/docs/api/admin-graphql';
$graph = static fn (string $text, array $variables, array $more = []): array => ['method' => 'POST', 'path' => '/admin/api/2026-10/graphql.json', 'reading' => $reading, 'body' => ['query' => $text, 'variables' => $variables]] + $more;
$pages = static fn (string $at): array => ['kind' => 'cursor', 'next' => "{$at}.pageInfo.endCursor", 'more' => "{$at}.pageInfo.hasNextPage"];

return [
    'key' => 'shopify', 'version' => 1, 'names' => ['en' => 'Shopify', 'ar' => 'شوبيفاي'], 'area' => 'commerce',
    'api' => ['version' => '2026-10', 'read_on' => '2026-12-26', 'documents' => [
        'signing_in' => 'https://shopify.dev/docs/apps/build/authentication-authorization/client-credentials-grant', 'scopes' => 'https://shopify.dev/docs/api/usage/access-scopes',
        'orders' => 'https://shopify.dev/docs/api/admin-graphql/latest/queries/orders', 'order' => 'https://shopify.dev/docs/api/admin-graphql/latest/objects/Order', 'refund' => 'https://shopify.dev/docs/api/admin-graphql/latest/objects/Refund',
        'variants' => 'https://shopify.dev/docs/api/admin-graphql/latest/queries/productVariants', 'discounts' => 'https://shopify.dev/docs/api/admin-graphql/latest/queries/discountNodes', 'payouts' => 'https://shopify.dev/docs/api/admin-graphql/latest/objects/ShopifyPaymentsAccount',
        'limits' => 'https://shopify.dev/docs/apps/build/apis/graphql-admin/rate-limits', 'versions' => 'https://shopify.dev/docs/api/usage/versioning', 'webhooks' => 'https://shopify.dev/docs/apps/build/webhooks', 'customers' => 'https://shopify.dev/docs/apps/launch/protected-customer-data',
    ]],
    'settings' => [['key' => 'shop', 'names' => ['en' => 'Name of the store before .myshopify.com', 'ar' => 'اسم المتجر قبل ‎.myshopify.com'], 'example' => 'my-store', 'pattern' => '/^[a-z0-9][a-z0-9-]{1,60}$/']],
    'hosts' => ['{shop}.myshopify.com'],
    'auth' => [
        'kind' => 'client',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'Client ID', 'ar' => 'معرّف التطبيق (Client ID)']],
            ['key' => 'client_secret', 'names' => ['en' => 'Client secret', 'ar' => 'المفتاح السري للتطبيق (Client secret)']],
        ],
        'reads' => ['read_orders', 'read_products', 'read_customers', 'read_inventory', 'read_discounts', 'read_shopify_payments_accounts', 'read_shopify_payments_payouts'], 'refuses' => ['write_*'],
        'ask' => ['host' => '{shop}.myshopify.com', 'path' => '/admin/oauth/access_token', 'body' => ['grant_type' => 'client_credentials', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in', 'scopes' => 'scope'],
        'as' => ['name' => 'X-Shopify-Access-Token', 'before' => ''],
        'ends' => null,
        'how' => [
            'en' => 'In the Shopify Dev Dashboard, in the organisation that owns the store, create an app. Give its version only these scopes: read_orders, read_products, read_customers, read_inventory, read_discounts, read_shopify_payments_accounts, read_shopify_payments_payouts. Add read_all_orders if Shopify allows it to you: without it only the last 60 days of orders can be read. Under Settings, Access requests, ask for protected customer data, for the address too: only the country is read of it. Install the app on the store, then copy the Client ID and the Client secret from its Settings.',
            'ar' => 'في لوحة مطوّري Shopify ‏(Dev Dashboard)، داخل المؤسسة المالكة للمتجر، أنشئ تطبيقاً. امنح نسخته هذه الصلاحيات فقط: read_orders وread_products وread_customers وread_inventory وread_discounts وread_shopify_payments_accounts وread_shopify_payments_payouts. أضف read_all_orders إن أتاحتها لك Shopify، فمن دونها لا تُقرأ إلا طلبات آخر 60 يوماً. من Settings ثم Access requests اطلب الوصول إلى بيانات العملاء المحمية ومنها العنوان، ولا يُقرأ منه إلا البلد. ثبّت التطبيق على المتجر، ثم انسخ Client ID وClient secret من الإعدادات.',
        ],
    ],
    'probe' => $graph('query { shop { id name } }', [], ['must' => ['data.shop.id'], 'name' => 'data.shop.name']),
    'sources' => ['kind' => 'store', 'is_one_everywhere' => true, 'one' => ['ask' => $graph('query { shop { id name currencyCode ianaTimezone taxesIncluded } }', []), 'key' => 'data.shop.id', 'name' => 'data.shop.name', 'currency' => 'data.shop.currencyCode', 'zone' => 'data.shop.ianaTimezone', 'is_tax_inside' => 'data.shop.taxesIncluded']],
    // The store counts points and not questions. A page here asks for less than a second of them gives back.
    'limits' => ['every_ms' => 500, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'errors', 'is' => 'error_inside', 'says' => 'errors[0].extensions.code', 'words' => ['throttled' => 'too_fast', 'access_denied' => 'not_allowed', 'shop_inactive' => 'not_allowed', 'internal_server_error' => 'their_fault', 'max_cost_exceeded' => 'bad_question', 'undefinedfield' => 'bad_question']]]],
    'datasets' => [
        'orders' => [
            'ask' => $graph('query ($after: String, $q: String) { orders(first: 20, after: $after, sortKey: UPDATED_AT, query: $q) { pageInfo { hasNextPage endCursor } nodes { '.$order.' } } }', ['after' => '{cursor}', 'q' => "updated_at:>='{since}'"]),
            'pages' => $pages('data.orders'), 'rows' => 'data.orders.nodes',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60],
            'then' => ['lines' => $graph('query ($id: ID!, $after: String) { order(id: $id) { lineItems(first: 60, after: $after) { pageInfo { hasNextPage endCursor } nodes { '.$line.' } } } }', ['id' => '{key}', 'after' => '{cursor}'], ['rows' => 'data.order.lineItems.nodes', 'pages' => $pages('data.order.lineItems')])],
            'map' => [
                'key' => 'id', 'seen_at' => 'updatedAt', 'number' => 'name', 'placed_at' => 'processedAt',
                // A reason stands there only where the order was cancelled.
                'state' => ['first_of' => ['cancelReason', 'displayFulfillmentStatus'], 'one_of' => ['CUSTOMER' => 'cancelled', 'DECLINED' => 'cancelled', 'FRAUD' => 'cancelled', 'INVENTORY' => 'cancelled', 'OTHER' => 'cancelled', 'STAFF' => 'cancelled',
                    'UNFULFILLED' => 'placed', 'OPEN' => 'placed', 'SCHEDULED' => 'placed', 'ON_HOLD' => 'placed', 'REQUEST_DECLINED' => 'placed', 'PENDING_FULFILLMENT' => 'processing', 'IN_PROGRESS' => 'processing', 'PARTIALLY_FULFILLED' => 'processing', 'FULFILLED' => 'shipped', 'RESTOCKED' => 'returned']],
                'said_state' => 'displayFulfillmentStatus',
                'payment_state' => ['displayFinancialStatus', 'one_of' => ['PENDING' => 'unpaid', 'AUTHORIZED' => 'authorised', 'PAID' => 'paid', 'PARTIALLY_PAID' => 'partly_paid', 'REFUNDED' => 'refunded', 'PARTIALLY_REFUNDED' => 'partly_refunded', 'VOIDED' => 'failed', 'EXPIRED' => 'failed']],
                'pay_way' => ['paymentGatewayNames[0]', 'one_of' => ['Cash on Delivery (COD)' => 'cod', 'Bank Deposit' => 'bank', 'Money Order' => 'bank', 'paypal' => 'wallet', 'Tabby' => 'later', 'Tamara' => 'later', 'gift_card' => 'other'], 'else' => 'unknown'],
                'currency' => 'currencyCode', 'total' => ['totalPriceSet.shopMoney.amount', 'money'], 'goods' => ['sum_of' => ['subtotalPriceSet.shopMoney.amount', 'totalDiscountsSet.shopMoney.amount'], 'money'], 'reduction' => ['totalDiscountsSet.shopMoney.amount', 'money'],
                'shipping' => ['totalShippingPriceSet.shopMoney.amount', 'money'], 'tax' => ['totalTaxSet.shopMoney.amount', 'money'], 'other_charges' => ['sum_of' => ['additionalFees[*].price.shopMoney.amount', 'totalTipReceivedSet.shopMoney.amount'], 'money'], 'is_tax_inside' => 'taxesIncluded',
                'coupon' => 'discountCodes[0]', 'channel' => 'sourceName', 'country' => 'shippingAddress.countryCodeV2', 'customer' => ['customer.id', 'person:customer'],
                'came_source' => 'customerJourneySummary.lastVisit.utmParameters.source', 'came_medium' => 'customerJourneySummary.lastVisit.utmParameters.medium', 'came_campaign' => 'customerJourneySummary.lastVisit.utmParameters.campaign',
                'is_test' => 'test', 'cancelled_at' => 'cancelledAt', 'cancel_reason' => 'cancelReason', 'shipped_at' => 'fulfillments[0].createdAt', 'delivered_at' => 'fulfillments[0].deliveredAt',
            ],
            'with' => ['order_lines' => ['rows' => '@lines', 'map' => [
                'key' => 'id', 'product_key' => 'product.id', 'variant_key' => 'variant.id', 'sku' => 'sku', 'name' => 'name', 'quantity' => 'quantity', 'is_gift' => 'isGiftCard', 'unit_price' => ['originalUnitPriceSet.shopMoney.amount', 'money'],
                'reduction' => ['sum_of' => ['discountAllocations[*].allocatedAmountSet.shopMoney.amount'], 'money'], 'tax' => ['sum_of' => ['taxLines[*].priceSet.shopMoney.amount'], 'money'],
                // Shopify tells no total that has the reductions of the whole order taken off.
                'total' => ['sum_of' => ['originalTotalSet.shopMoney.amount', '-discountAllocations[*].allocatedAmountSet.shopMoney.amount'], 'money'],
            ]]],
            'one' => $graph('query ($id: ID!) { order(id: $id) { '.$order.' } }', ['id' => '{key}'], ['rows' => 'data.order']),
            'gaps' => ['pay_way' => 'Shopify tells the name of the way as the store wrote it. A name nobody knows is unknown.', 'shipped_at' => 'That of the first parcel.', 'other_charges' => 'Duties are not among them.', 'total' => 'Before returns and before lines taken off later.'],
        ],
        'returns' => [
            'ask' => $graph('query ($after: String, $q: String) { orders(first: 20, after: $after, sortKey: UPDATED_AT, query: $q) { pageInfo { hasNextPage endCursor } nodes { id currencyCode } } }', ['after' => '{cursor}', 'q' => "updated_at:>='{since}' AND (financial_status:refunded OR financial_status:partially_refunded)"]),
            'pages' => $pages('data.orders'), 'rows' => 'data.orders.nodes',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 180],
            'then' => ['refunds' => $graph('query ($id: ID!) { order(id: $id) { refunds(first: 10) { id processedAt updatedAt '.$money('totalRefundedSet').' refundLineItems(first: 20) { nodes { id quantity restocked lineItem { id sku } '.$money('subtotalSet').' '.$money('totalTaxSet').' } } } } }', ['id' => '{key}'], ['rows' => 'data.order.refunds'])],
            'shape' => 'shopify_refunds',
            'map' => [
                'key' => 'id', 'seen_at' => 'updatedAt', 'order_key' => 'of.id', 'kind' => ['is' => 'refund'], 'stage' => ['is' => 'refunded'], 'currency' => 'of.currencyCode',
                'amount' => ['totalRefundedSet.shopMoney.amount', 'money'], 'made_at' => 'processedAt', 'is_restocked' => 'refundLineItems.nodes[0].restocked',
            ],
            'with' => ['return_lines' => ['rows' => 'refundLineItems.nodes', 'map' => ['key' => 'id', 'line_key' => 'lineItem.id', 'sku' => 'lineItem.sku', 'quantity' => 'quantity', 'amount' => ['subtotalSet.shopMoney.amount', 'money']]]],
            'gaps' => ['reason' => 'Shopify keeps a note in free words, which is not taken.', 'kind' => 'A refund. Goods on their way back without a refund are not told.', 'return_lines' => 'The first 20 lines of a refund.'],
        ],
        'listings' => [
            'ask' => $graph('query ($after: String) { productVariants(first: 100, after: $after) { pageInfo { hasNextPage endCursor } nodes { id sku barcode displayName price compareAtPrice inventoryQuantity product { id status vendor productType } } } }', ['after' => '{cursor}']),
            'pages' => $pages('data.productVariants'), 'rows' => 'data.productVariants.nodes',
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720],
            'map' => [
                'key' => 'id', 'variant_key' => 'id', 'product_key' => 'product.id', 'sku' => 'sku', 'barcode' => 'barcode', 'name' => 'displayName', 'brand' => 'product.vendor', 'category' => 'product.productType',
                'state' => ['product.status', 'one_of' => ['ACTIVE' => 'live', 'DRAFT' => 'draft', 'UNLISTED' => 'hidden', 'ARCHIVED' => 'ended']], 'price' => ['price', 'money'], 'was_price' => ['compareAtPrice', 'money'], 'currency' => ['source'], 'stock' => 'inventoryQuantity',
            ],
            'gaps' => ['stock' => 'What can be sold in all places together.', 'is_tax_inside' => 'A setting of the store, told with it.'],
        ],
        'promotions' => [
            'ask' => $graph('query ($after: String) { discountNodes(first: 50, after: $after) { pageInfo { hasNextPage endCursor } nodes { id discount { __typename '
                .implode(' ', array_map(static fn (string $of, string $more): string => "... on {$of} { title status startsAt endsAt updatedAt asyncUsageCount {$more} }", ['DiscountCodeBasic', 'DiscountCodeFreeShipping', 'DiscountCodeBxgy', 'DiscountAutomaticBasic', 'DiscountAutomaticFreeShipping', 'DiscountAutomaticBxgy'], [
                    'usageLimit codes(first: 1) { nodes { code } } customerGets { value { __typename ... on DiscountPercentage { percentage } ... on DiscountAmount { amount { amount currencyCode } } } } minimumRequirement { ... on DiscountMinimumSubtotal { greaterThanOrEqualToSubtotal { amount } } }',
                    'usageLimit codes(first: 1) { nodes { code } } minimumRequirement { ... on DiscountMinimumSubtotal { greaterThanOrEqualToSubtotal { amount } } }',
                    'usageLimit codes(first: 1) { nodes { code } }',
                    'customerGets { value { __typename ... on DiscountPercentage { percentage } ... on DiscountAmount { amount { amount currencyCode } } } } minimumRequirement { ... on DiscountMinimumSubtotal { greaterThanOrEqualToSubtotal { amount } } }',
                    'minimumRequirement { ... on DiscountMinimumSubtotal { greaterThanOrEqualToSubtotal { amount } } }', '',
                ])).' } } } }', ['after' => '{cursor}']),
            'pages' => $pages('data.discountNodes'), 'rows' => 'data.discountNodes.nodes',
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 1440],
            'map' => [
                'key' => 'id', 'seen_at' => 'discount.updatedAt', 'name' => 'discount.title', 'code' => 'discount.codes.nodes[0].code',
                'kind' => ['first_of' => ['discount.customerGets.value.__typename', 'discount.__typename'], 'one_of' => ['DiscountPercentage' => 'percent', 'DiscountAmount' => 'amount', 'DiscountCodeFreeShipping' => 'free_shipping', 'DiscountAutomaticFreeShipping' => 'free_shipping', 'DiscountCodeBxgy' => 'bundle', 'DiscountAutomaticBxgy' => 'bundle'], 'else' => 'other'],
                // The graph knows a share of one, or an amount, and never both.
                'value' => ['discount.customerGets.value.percentage', 'decimal:share'], 'currency' => ['source'], 'starts_at' => 'discount.startsAt', 'ends_at' => 'discount.endsAt', 'least_spend' => ['discount.minimumRequirement.greaterThanOrEqualToSubtotal.amount', 'money'],
                'used' => 'discount.asyncUsageCount', 'limit' => 'discount.usageLimit', 'state' => ['discount.status', 'one_of' => ['ACTIVE' => 'running', 'SCHEDULED' => 'planned', 'EXPIRED' => 'ended']],
            ],
            'gaps' => ['value' => 'Only of a reduction in percent. The amount of a fixed one is not told here.', 'code' => 'The first code where a promotion has many.'],
        ],
        'payouts' => [
            'ask' => $graph('query ($after: String, $q: String) { shop { id } shopifyPaymentsAccount { payouts(first: 25, after: $after, query: $q) { pageInfo { hasNextPage endCursor } nodes { legacyResourceId issuedAt status transactionType externalTraceId net { amount currencyCode } summary { chargesGross { amount } refundsFeeGross { amount } reservedFundsGross { amount } chargesFee { amount } refundsFee { amount } adjustmentsFee { amount } } } } } }', ['after' => '{cursor}', 'q' => 'issued_at:>={since}']),
            'pages' => $pages('data.shopifyPaymentsAccount.payouts'), 'rows' => 'data.shopifyPaymentsAccount.payouts.nodes', 'must' => ['data.shop.id'], 'rows_may_miss' => true,
            // A payout goes from planned to paid within days and carries no moment of its change.
            'by' => ['kind' => 'changed', 'overlap_minutes' => 20_160, 'as' => 'day'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 60, 'usual' => 720],
            'then' => ['items' => $graph('query ($q: String, $after: String) { shopifyPaymentsAccount { balanceTransactions(first: 100, after: $after, hideTransfers: true, query: $q) { pageInfo { hasNextPage endCursor } nodes { id type test transactionDate associatedOrder { id } amount { amount currencyCode } fee { amount } net { amount } } } } }', ['q' => 'payments_transfer_id:{key}', 'after' => '{cursor}'], ['rows' => 'data.shopifyPaymentsAccount.balanceTransactions.nodes', 'pages' => $pages('data.shopifyPaymentsAccount.balanceTransactions')])],
            'shape' => 'shopify_payout',
            'map' => [
                'key' => 'legacyResourceId', 'state' => ['status', 'one_of' => ['SCHEDULED' => 'planned', 'IN_TRANSIT' => 'on_the_way', 'PAID' => 'paid', 'FAILED' => 'failed', 'CANCELED' => 'cancelled']], 'said_state' => 'status', 'made_on' => ['issuedAt', 'moment'],
                'amount' => ['net.amount', 'money'], 'currency' => 'net.currencyCode', 'reference' => 'externalTraceId', 'gross' => ['summary.chargesGross.amount', 'money'], 'refunds' => ['summary.refundsFeeGross.amount', 'money'], 'held_back' => ['summary.reservedFundsGross.amount', 'money'],
                'fees' => ['sum_of' => ['summary.chargesFee.amount', 'summary.refundsFee.amount', 'summary.adjustmentsFee.amount'], 'money'],
            ],
            'with' => ['payout_items' => ['rows' => '@items', 'map' => [
                'key' => 'id', 'kind' => ['type', 'one_of' => ['CHARGE' => 'charge', 'REFUND' => 'refund', 'REFUND_FAILURE' => 'refund', 'DISPUTE_WITHDRAWAL' => 'dispute', 'DISPUTE_REVERSAL' => 'dispute', 'CHARGEBACK_FEE' => 'fee', 'RESERVED_FUNDS' => 'reserve', 'RESERVED_FUNDS_WITHDRAWAL' => 'release', 'RESERVED_FUNDS_REVERSAL' => 'release', 'SHIPPING_LABEL' => 'shipping', 'SHOP_CASH_CAMPAIGN_BILLING_DEBIT' => 'advertising', 'REFERRAL_FEE' => 'commission', 'IMPORT_TAX' => 'tax', 'ADJUSTMENT' => 'adjustment', 'CHARGE_ADJUSTMENT' => 'adjustment', 'REFUND_ADJUSTMENT' => 'adjustment'], 'else' => 'other'],
                'for_kind' => ['is' => 'order'], 'for_key' => 'associatedOrder.id', 'amount' => ['amount.amount', 'money'], 'fee' => ['fee.amount', 'money'], 'net' => ['net.amount', 'money'], 'currency' => 'amount.currencyCode', 'on_day' => ['transactionDate', 'moment'],
            ]]],
            'gaps' => ['amount' => 'Below nought where the money was taken from the bank: Shopify names the direction beside the amount.', 'payout_items' => 'What the movements do not explain of a payout stands as one part of its own.', 'arrived_on' => 'Shopify tells that it was paid and not on which day.'],
        ],
    ],
    'messages' => [
        'signed' => ['kind' => 'hmac_sha256', 'header' => 'X-Shopify-Hmac-Sha256', 'over' => 'body', 'as' => 'base64', 'moment' => null, 'within_minutes' => 5],
        'once' => 'X-Shopify-Webhook-Id', 'kind' => 'X-Shopify-Topic', 'means' => ['orders/create' => ['orders', 'admin_graphql_api_id'], 'orders/updated' => ['orders', 'admin_graphql_api_id'], 'orders/cancelled' => ['orders', 'admin_graphql_api_id']], 'takes' => false, 'secrets' => 'theirs',
        // One app can stand in several stores, and all of them send to the one address it knows.
        'source' => ['X-Shopify-Shop-Domain', '{shop}.myshopify.com'],
        'how' => ['en' => 'In the app\'s version in the Dev Dashboard add webhook subscriptions for orders/create, orders/updated and orders/cancelled with the address shown here. The secret of the messages is the Client secret of the app.', 'ar' => 'في نسخة التطبيق داخل Dev Dashboard أضف اشتراكات webhook للأحداث orders/create وorders/updated وorders/cancelled على العنوان الظاهر هنا. المفتاح السري للرسائل هو نفسه Client secret للتطبيق.'],
    ],
    'gaps' => [
        'en' => ['Orders older than 60 days, unless Shopify allows read_all_orders', 'What goods cost', 'What other payment companies pay out', 'Goods on their way back without a refund'],
        'ar' => ['الطلبات الأقدم من 60 يوماً ما لم تتح Shopify صلاحية read_all_orders', 'تكلفة البضاعة', 'ما تحوّله شركات الدفع الأخرى', 'البضاعة المرتجعة التي لم يُردّ ثمنها بعد'],
    ],
    'costs' => null,
];
