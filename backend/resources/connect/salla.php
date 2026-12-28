<?php

declare(strict_types=1);

/**
 * Salla. A list of orders tells little, so each order is asked for its amounts and once more for its lines. A list can
 * be asked from a day of creation on and not from a day of change, so the last two weeks are read again each time.
 */
return [
    'key' => 'salla', 'version' => 1, 'names' => ['en' => 'Salla', 'ar' => 'سلة'], 'area' => 'commerce',
    'api' => ['version' => 'admin/v2', 'read_on' => '2026-12-26', 'documents' => [
        'authorization' => 'https://docs.salla.dev/authorization', 'orders' => 'https://docs.salla.dev/orders/list', 'order' => 'https://docs.salla.dev/orders/details', 'lines' => 'https://docs.salla.dev/order-items/list',
        'products' => 'https://docs.salla.dev/product/list-product', 'coupons' => 'https://docs.salla.dev/coupon/list', 'store' => 'https://docs.salla.dev/merchants/store-info', 'pages' => 'https://docs.salla.dev/pagination',
        'limits' => 'https://docs.salla.dev/rate-limiting', 'errors' => 'https://docs.salla.dev/responses', 'settlements' => 'https://docs.salla.dev/settlements/list',
    ]],
    'settings' => [],
    'hosts' => ['api.salla.dev', 'accounts.salla.sa'],
    'auth' => [
        'kind' => 'refresh',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'Client ID of the application', 'ar' => 'معرّف التطبيق (Client ID)']],
            ['key' => 'client_secret', 'names' => ['en' => 'Client secret of the application', 'ar' => 'المفتاح السري للتطبيق (Client Secret)']],
            ['key' => 'lasting', 'names' => ['en' => 'Refresh token', 'ar' => 'رمز التحديث (Refresh Token)'], 'says' => ['en' => 'Comes by itself once the store allowed reading. It ends after a month without use.', 'ar' => 'يصل تلقائياً بعد موافقة المتجر، وينتهي بعد شهر من دون استخدام.']],
        ],
        'reads' => ['orders.read', 'products.read', 'marketing.read', 'settings.read', 'offline_access'], 'refuses' => ['*.read_write'],
        'ask' => ['host' => 'accounts.salla.sa', 'path' => '/oauth2/token', 'body' => ['grant_type' => 'refresh_token', 'refresh_token' => '{secret:lasting}', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires', 'lasting' => 'refresh_token', 'scopes' => 'scope'],
        'rotates' => 'lasting',
        'consent' => [
            'address' => 'https://accounts.salla.sa/oauth2/auth', 'client' => 'client_id',
            'ask' => ['host' => 'accounts.salla.sa', 'path' => '/oauth2/token', 'body' => ['grant_type' => 'authorization_code', 'code' => '{code}', 'redirect_uri' => '{back}', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
            'gives' => ['lasting' => 'refresh_token', 'token' => 'access_token', 'lasts' => 'expires', 'scopes' => 'scope'],
        ],
        'ends' => null,
        'how' => [
            'en' => 'In Salla Partners create a private application with Custom Mode authorization. Enter the address of return shown here as its callback URL. Under the scopes choose Read Only for orders, products, marketing and settings, and nothing that says Read and Write. Copy the client ID and the client secret into the fields, then sign in as the owner of the store and allow reading.',
            'ar' => 'في منصة شركاء سلة أنشئ تطبيقاً خاصاً بنمط الربط المخصص (Custom Mode). أدخل عنوان العودة الظاهر هنا في خانة Callback URL. من الصلاحيات اختر القراءة فقط للطلبات والمنتجات والتسويق والإعدادات، ولا تختر أي صلاحية قراءة وكتابة. انسخ معرّف التطبيق ومفتاحه السري إلى الحقول، ثم سجّل الدخول بحساب مالك المتجر ووافق على القراءة.',
        ],
    ],
    'probe' => ['path' => '/admin/v2/store/info', 'must' => ['data.id'], 'name' => 'data.name'],
    'sources' => ['kind' => 'store', 'is_one_everywhere' => true, 'one' => ['key' => 'data.id', 'name' => 'data.name', 'currency' => 'data.currency', 'zone' => ['is' => 'Asia/Riyadh'], 'is_tax_inside' => ['is' => false]]],
    // 120 a minute on the smallest plan that has an interface.
    'limits' => ['every_ms' => 550, 'left' => ['header' => 'X-RateLimit-Remaining', 'as' => 'left', 'resets' => 'X-RateLimit-Reset', 'resets_as' => 'unix'], 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'success', 'in' => [false], 'is' => 'error_inside', 'says' => 'error.code', 'words' => ['unauthorized' => 'authority_ended', 'forbidden' => 'not_allowed', 'too_many_requests' => 'too_fast', 'not_found' => 'gone', 'bad_request' => 'bad_question', 'server_error' => 'their_fault']]]],
    'datasets' => [
        'orders' => [
            'ask' => ['path' => '/admin/v2/orders', 'query' => ['from_date' => '{since}', 'per_page' => '{size}', 'page' => '{page}'], 'size' => 30],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'pagination.total'],
            'rows' => 'data', 'must' => ['success', 'pagination'],
            'by' => ['kind' => 'changed', 'overlap_minutes' => 20_160, 'as' => 'day'], 'days' => ['back' => 3650], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'Asia/Riyadh',
            'keep_if' => ['draft' => [false]],
            'then' => [
                'more' => ['path' => '/admin/v2/orders/{key}', 'rows' => 'data', 'one_row' => true, 'must' => ['data.amounts.total']],
                'lines' => ['path' => '/admin/v2/orders/items', 'query' => ['order_id' => '{key}'], 'rows' => 'data'],
            ],
            'map' => [
                'key' => 'id', 'seen_at' => ['@more.updated_at', 'moment:zoned'], 'number' => 'reference_id', 'placed_at' => ['date', 'moment:zoned'],
                'state' => ['status.slug', 'one_of' => ['payment_pending' => 'placed', 'under_review' => 'placed', 'in_progress' => 'processing', 'completed' => 'completed', 'delivering' => 'shipped', 'shipped' => 'shipped', 'delivered' => 'delivered', 'canceled' => 'cancelled', 'cancelled' => 'cancelled', 'restoring' => 'delivered', 'restored' => 'returned']],
                'said_state' => 'status.slug',
                // Only that a payment is waited for is told for sure.
                'payment_state' => ['is_pending_payment', 'one_of' => ['true' => 'unpaid', 'false' => 'unknown']],
                'pay_way' => ['payment_method', 'one_of' => ['credit_card' => 'card', 'mada' => 'card', 'knet' => 'card', 'apple_pay' => 'wallet', 'google_pay' => 'wallet', 'stc_pay' => 'wallet', 'paypal' => 'wallet', 'cod' => 'cod', 'bank' => 'bank', 'tabby_installment' => 'later', 'tamara_installment' => 'later', 'spotii_pay' => 'later', 'free' => 'other', 'waiting' => 'unknown']],
                'currency' => ['first_of' => ['total.currency', '@more.amounts.total.currency']], 'total' => ['first_of' => ['total.amount', '@more.amounts.total.amount'], 'money'],
                'goods' => ['@more.amounts.sub_total.amount', 'money'], 'shipping' => ['@more.amounts.shipping_cost.amount', 'money'], 'other_charges' => ['@more.amounts.cash_on_delivery.amount', 'money'],
                'tax' => ['@more.amounts.tax.amount.amount', 'money'], 'reduction' => ['sum_of' => ['@more.amounts.discounts[*].discount'], 'money'], 'is_tax_inside' => ['is' => false],
                'coupon' => '@more.amounts.discounts[0].code', 'channel' => ['first_of' => ['source', '@more.source']], 'country' => 'customer.country_code', 'customer' => ['first_of' => ['customer.email', 'customer.id'], 'person:customer'],
                'came_source' => ['first_of' => ['@more.source_details.utm_source', '@more.campaign.source']], 'came_medium' => ['first_of' => ['@more.source_details.utm_medium', '@more.campaign.medium']], 'came_campaign' => ['first_of' => ['@more.source_details.utm_campaign', '@more.campaign.campaign']],
            ],
            'with' => ['order_lines' => ['rows' => '@lines', 'map' => [
                'key' => 'id', 'sku' => 'sku', 'name' => 'name', 'quantity' => 'quantity', 'unit_price' => ['amounts.price_without_tax.amount', 'money'],
                'reduction' => ['amounts.total_discount.amount', 'money'], 'tax' => ['amounts.tax.amount.amount', 'money'], 'total' => ['amounts.total.amount', 'money'],
            ]]],
            'one' => ['path' => '/admin/v2/orders/{key}', 'rows' => 'data'],
            'gaps' => ['payment_state' => 'Salla tells only that a payment is waited for. Whether an order is paid comes from the payment company.', 'product_key' => 'A line carries the SKU and no number of the product.', 'is_test' => 'Salla marks no order as a test; a demo store is one as a whole.', 'country' => 'That of the customer and not of the parcel.'],
        ],
        'listings' => [
            'ask' => ['path' => '/admin/v2/products', 'query' => ['per_page' => '{size}', 'page' => '{page}'], 'size' => 60],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'pagination.total'],
            'rows' => 'data', 'must' => ['success', 'pagination'],
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720], 'zone' => 'Asia/Riyadh',
            'map' => [
                'key' => 'id', 'product_key' => 'id', 'sku' => 'sku', 'barcode' => 'gtin', 'name' => 'name', 'state' => ['status', 'one_of' => ['sale' => 'live', 'out' => 'live', 'hidden' => 'hidden', 'deleted' => 'ended']],
                'price' => ['price.amount', 'money'], 'was_price' => ['regular_price.amount', 'money'], 'currency' => 'price.currency', 'stock' => 'quantity', 'category' => 'categories[0].name',
            ],
            'gaps' => ['variant_key' => 'A product is one row; its variants are not told apart.', 'is_tax_inside' => 'Depends on the settings of the store.', 'stock' => 'Empty where the quantity is unlimited.'],
        ],
        'promotions' => [
            'ask' => ['path' => '/admin/v2/coupons', 'query' => ['page' => '{page}'], 'size' => 15],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'pagination.total'],
            'rows' => 'data', 'must' => ['success', 'pagination'],
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 1440], 'zone' => 'Asia/Riyadh',
            'map' => [
                'key' => 'id', 'seen_at' => ['updated_at', 'moment:zoned'], 'code' => 'code', 'kind' => ['type', 'one_of' => ['percentage' => 'percent', 'p' => 'percent', 'fixed' => 'amount', 'f' => 'amount'], 'else' => 'other'],
                'value' => 'amount.amount', 'currency' => 'amount.currency', 'starts_at' => 'start_date', 'ends_at' => 'expiry_date', 'least_spend' => ['minimum_amount.amount', 'money'], 'limit' => 'usage_limit',
                'state' => ['status', 'one_of' => ['active' => 'running', 'inactive' => 'off', 'deleted' => 'ended']],
            ],
            'gaps' => ['used' => 'Told with each coupon alone and not in the list.'],
        ],
    ],
    'gaps' => [
        'en' => ['Whether an order is paid, and what was paid back: ask the payment company', 'What Salla pays out: its list of settlements is open to dropshipping applications only', 'What Salla keeps of a sale', 'A change of an order older than two weeks'],
        'ar' => ['هل دُفع الطلب وما الذي أُعيد منه: يُعرف من شركة الدفع', 'ما تحوّله سلة للتاجر: قائمة التسويات متاحة لتطبيقات الدروبشيبنغ فقط', 'ما تقتطعه سلة من البيع', 'أي تغيير على طلب مضى عليه أكثر من أسبوعين'],
    ],
    'costs' => null,
];
