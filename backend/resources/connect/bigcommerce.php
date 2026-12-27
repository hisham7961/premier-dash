<?php

declare(strict_types=1);

/** BigCommerce, with a token of the store itself. The older interface answers an empty page with a status and no words. */
$told = 'moment:D, d M Y H:i:s O';

return [
    'key' => 'bigcommerce', 'version' => 1, 'names' => ['en' => 'BigCommerce', 'ar' => 'بيغ كومرس'], 'area' => 'commerce',
    'api' => ['version' => 'v2/v3', 'read_on' => '2026-12-26', 'documents' => [
        'signing_in' => 'https://docs.bigcommerce.com/developer/docs/overview/api-fundamentals/api-accounts', 'limits' => 'https://docs.bigcommerce.com/developer/docs/overview/api-fundamentals/rate-limits', 'store' => 'https://docs.bigcommerce.com/openapi/management/store-information.v2.yaml',
        'orders' => 'https://docs.bigcommerce.com/openapi/management/orders.v2.yaml', 'refunds' => 'https://docs.bigcommerce.com/openapi/management/orders.v3.yaml', 'products' => 'https://docs.bigcommerce.com/openapi/catalog-products/products.v3.yaml', 'promotions' => 'https://docs.bigcommerce.com/openapi/management/promotions.v3.yaml',
    ]],
    'settings' => [['key' => 'store', 'names' => ['en' => 'Store hash', 'ar' => 'معرّف المتجر (store hash)'], 'says' => ['en' => 'What follows /stores/ in the API path that BigCommerce shows with the token.', 'ar' => 'ما يلي ‎/stores/ في مسار API الذي تعرضه بيغ كومرس مع الرمز.'], 'example' => 'abc123xyz', 'pattern' => '/^[a-z0-9]{4,20}$/']],
    'hosts' => ['api.bigcommerce.com'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [['key' => 'token', 'names' => ['en' => 'Access token', 'ar' => 'رمز الوصول (Access token)']]],
        'reads' => ['store_v2_orders_read_only', 'store_v2_transactions_read_only', 'store_v2_products_read_only', 'store_v2_marketing_read_only', 'store_v2_information_read_only'],
        'as' => ['name' => 'X-Auth-Token', 'before' => ''],
        'ends' => null,
        'how' => [
            'en' => 'As the owner of the store open Settings, Store-level API accounts and create a V2/V3 API token. Set Orders, Order Transactions, Products, Marketing and Information & Settings to read-only and leave all else at none: BigCommerce does not tell us how far a token reaches. The token is shown once. Copy it, and the store hash from the API path.',
            'ar' => 'بحساب مالك المتجر افتح Settings ثم Store-level API accounts وأنشئ رمز V2/V3. اجعل Orders وOrder Transactions وProducts وMarketing وInformation & Settings على read-only، واترك الباقي على none، فبيغ كومرس لا تخبرنا بمدى صلاحية الرمز. يظهر الرمز مرة واحدة، فانسخه وانسخ معرّف المتجر من مسار API.',
        ],
    ],
    'probe' => ['path' => '/stores/{store}/v2/store', 'must' => ['id'], 'name' => 'name'],
    'sources' => ['kind' => 'store', 'is_one_everywhere' => true, 'one' => ['key' => 'id', 'name' => 'name', 'currency' => 'currency', 'zone' => 'timezone.name']],
    // The smallest plan allows 150 questions in half a minute.
    'limits' => ['every_ms' => 250, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => [],
    'datasets' => [
        'orders' => [
            'ask' => ['path' => '/stores/{store}/v2/orders', 'query' => ['min_date_modified' => '{since}', 'sort' => 'date_modified:asc', 'include' => 'consignments,fees', 'consignment_structure' => 'object', 'page' => '{page}', 'limit' => '{size}'], 'size' => 100, 'nothing' => 204],
            'pages' => ['kind' => 'number', 'from' => 1, 'sorted_by' => ['date_modified', $told]], 'rows' => '',
            // At the checkout and not through it: nobody ordered yet. Once somebody did, it has another state and comes.
            'keep_if' => ['status_id' => ['not' => [0, 1]]],
            'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 15, 'usual' => 60], 'zone' => 'UTC',
            'then' => ['lines' => ['path' => '/stores/{store}/v2/orders/{key}/products', 'query' => ['limit' => '{size}', 'page' => '{page}'], 'size' => 250, 'rows' => '', 'nothing' => 204, 'pages' => ['kind' => 'number', 'from' => 1]]],
            'map' => [
                'key' => 'id', 'seen_at' => ['date_modified', $told], 'number' => 'id', 'placed_at' => ['date_created', $told],
                'state' => ['status_id', 'one_of' => ['2' => 'shipped', '3' => 'processing', '4' => 'returned', '5' => 'cancelled', '6' => 'cancelled', '7' => 'placed', '8' => 'processing', '9' => 'processing', '10' => 'completed', '11' => 'confirmed', '12' => 'placed', '13' => 'confirmed', '14' => 'completed'], 'else' => 'unknown'],
                'said_state' => 'status',
                'payment_state' => ['payment_status', 'one_of' => ['authorized' => 'authorised', 'capture pending' => 'authorised', 'captured' => 'paid', 'paid' => 'paid', 'partially refunded' => 'partly_refunded', 'refunded' => 'refunded', 'pending' => 'unpaid', 'held for review' => 'unpaid', 'additional action required' => 'unpaid', 'declined' => 'failed', 'void' => 'failed', 'void pending' => 'failed'], 'else' => 'unknown'],
                'pay_way' => ['payment_method', 'one_of' => ['Cash on Delivery' => 'cod', 'Credit Card' => 'card', 'Bank Deposit' => 'bank', 'cash' => 'other'], 'else' => 'unknown'],
                // The one the buyer pays in; `currency_code` is only the one the prices were shown in.
                'currency' => 'default_currency_code', 'goods' => ['subtotal_ex_tax', 'money'], 'reduction' => ['sum_of' => ['discount_amount', 'coupon_discount'], 'money'], 'shipping' => ['shipping_cost_ex_tax', 'money'],
                'other_charges' => ['sum_of' => ['handling_cost_ex_tax', 'wrapping_cost_ex_tax', 'fees[*].cost_ex_tax'], 'money'], 'tax' => ['total_tax', 'money'], 'total' => ['first_of' => ['gross_total.inc_tax', 'total_inc_tax'], 'money'], 'is_tax_inside' => ['is' => false],
                'channel' => 'order_source', 'country' => 'billing_address.country_iso2', 'city' => 'billing_address.city', 'customer' => ['billing_address.email', 'person:customer'], 'shipped_at' => ['date_shipped', $told],
            ],
            'with' => ['order_lines' => ['rows' => '@lines', 'map' => [
                'key' => 'id', 'product_key' => 'product_id', 'variant_key' => 'variant_id', 'sku' => 'sku', 'barcode' => 'upc', 'name' => 'name', 'quantity' => 'quantity', 'returned_quantity' => 'quantity_refunded', 'unit_price' => ['price_ex_tax', 'money'],
                'reduction' => ['sum_of' => ['applied_discounts[*].amount'], 'money'], 'tax' => ['total_tax', 'money'], 'total' => ['sum_of' => ['total_ex_tax', '-applied_discounts[*].amount'], 'money'],
            ]]],
            'one' => ['path' => '/stores/{store}/v2/orders/{key}', 'query' => ['include' => 'consignments,fees', 'consignment_structure' => 'object'], 'rows' => '', 'one_row' => true],
            'gaps' => ['state' => 'A checkout that was begun and left (Incomplete, Pending) is no order and is not taken.', 'pay_way' => 'The name the store gave the way to pay; only the usual ones are known.', 'is_test' => 'Only the name of the test payment method tells one.', 'coupon' => 'Stands on the lines of the order at BigCommerce, by line.', 'total' => 'Before a gift certificate or a credit of the store was used.'],
        ],
        'returns' => [
            // A refund does not say its currency and its order does, so the orders that gave money back are asked for theirs.
            'ask' => ['path' => '/stores/{store}/v2/orders', 'query' => ['min_date_modified' => '{since}', 'sort' => 'date_modified:asc', 'page' => '{page}', 'limit' => '{size}'], 'size' => 100, 'nothing' => 204],
            'pages' => ['kind' => 'number', 'from' => 1, 'sorted_by' => ['date_modified', $told]], 'rows' => '', 'keep_if' => ['payment_status' => ['refunded', 'partially refunded']],
            'by' => ['kind' => 'changed', 'overlap_minutes' => 60, 'as' => 'iso'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'UTC',
            'then' => ['refunds' => ['path' => '/stores/{store}/v3/orders/{key}/payment_actions/refunds', 'rows' => 'data']], 'shape' => 'bigcommerce_refunds',
            'map' => [
                'key' => 'id', 'order_key' => 'of.id', 'kind' => ['is' => 'refund'], 'stage' => ['payments[0].is_declined', 'one_of' => ['true' => 'refused', 'false' => 'refunded'], 'else' => 'unknown'],
                'currency' => ['first_of' => ['of.default_currency_code', 'default_currency_code']], 'amount' => ['total_amount', 'money'], 'made_at' => 'created',
            ],
            'with' => ['return_lines' => ['rows' => 'items', 'map' => ['key' => ['join' => ['item_type', 'item_id']], 'line_key' => 'item_id', 'quantity' => 'quantity', 'amount' => ['requested_amount', 'money']]]],
            'gaps' => ['stage' => 'By its first payment.', 'reason' => 'A note in free words, which is not taken.'],
        ],
        'listings' => [
            'ask' => ['path' => '/stores/{store}/v3/catalog/products', 'query' => ['include' => 'variants', 'include_fields' => 'name,type,is_visible,price,sale_price,inventory_level', 'page' => '{page}', 'limit' => '{size}'], 'size' => 100],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'meta.pagination.total_pages', 'of_is' => 'pages'], 'rows' => 'data', 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 180, 'usual' => 1440],
            'shape' => 'bigcommerce_variants',
            'map' => [
                'key' => 'id', 'product_key' => 'of.id', 'variant_key' => 'id', 'sku' => 'sku', 'barcode' => 'upc', 'name' => 'of.name', 'state' => ['of.is_visible', 'one_of' => ['true' => 'live', 'false' => 'hidden']],
                'price' => ['first_of' => ['calculated_price', 'price', 'of.price'], 'money'], 'was_price' => ['first_of' => ['price', 'of.price'], 'money'], 'currency' => ['source'], 'stock' => 'inventory_level',
            ],
            'gaps' => ['price' => 'In the currency of the store; prices for groups of customers and other currencies are not read.'],
        ],
        'promotions' => [
            'ask' => ['path' => '/stores/{store}/v3/promotions', 'query' => ['page' => '{page}', 'limit' => '{size}'], 'size' => 50],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'meta.pagination.total_pages', 'of_is' => 'pages'], 'rows' => 'data', 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 1440],
            'map' => [
                'key' => 'id', 'name' => 'name', 'kind' => ['redemption_type', 'one_of' => ['AUTOMATIC' => 'other', 'COUPON' => 'other'], 'else' => 'other'], 'currency' => 'currency_code', 'starts_at' => 'start_date', 'ends_at' => 'end_date', 'used' => 'current_uses', 'limit' => 'max_uses',
                'state' => ['status', 'one_of' => ['ENABLED' => 'running', 'DISABLED' => 'off', 'INVALID' => 'off'], 'else' => 'unknown'],
            ],
            'gaps' => ['kind' => 'What it gives is a rule of several parts, which is not taken apart.', 'value' => 'As with the kind.', 'code' => 'One promotion may have many codes; they are not read.', 'state' => 'Whether it is switched on; its days stand beside it.'],
        ],
    ],
    'gaps' => [
        'en' => ['What the payment company keeps and pays out: connect that company', 'What a promotion gives, and its codes'],
        'ar' => ['ما تقتطعه شركة الدفع وما تحوّله: اربط تلك الشركة', 'قيمة العرض ورموزه'],
    ],
    'costs' => null,
];
