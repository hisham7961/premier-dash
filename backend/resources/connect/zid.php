<?php

declare(strict_types=1);

/**
 * Zid. Amounts of an order stand in a list under their codes, each with up to fourteen places, in the currency of the
 * order. A refund changes neither the state of payment nor the total, so it is asked of the orders that came back.
 */
return [
    'key' => 'zid', 'version' => 1, 'names' => ['en' => 'Zid', 'ar' => 'زد'], 'area' => 'commerce',
    'api' => ['version' => 'v1', 'read_on' => '2026-12-26', 'documents' => [
        'authorization' => 'https://docs.zid.sa/authorization-2536541m0', 'private_app' => 'https://docs.zid.sa/zid-bridge-tool-2536546m0', 'headers' => 'https://docs.zid.sa/credentials-and-headers-2537308m0',
        'orders' => 'https://docs.zid.sa/list-orders-47478075e0', 'order' => 'https://docs.zid.sa/view-order-47478076e0', 'fields' => 'https://docs.zid.sa/order-fields-reference-2537236m0', 'money' => 'https://docs.zid.sa/money-vat-and-currency-2537234m0',
        'refunds' => 'https://docs.zid.sa/returns-credit-notes-and-refunds-2537243m0', 'products' => 'https://docs.zid.sa/list-products-47478287e0', 'coupons' => 'https://docs.zid.sa/list-coupons-47478023e0',
        'limits' => 'https://docs.zid.sa/rate-limits-2537305m0', 'rights' => 'https://docs.zid.sa/scopes-and-permissions-2537307m0',
    ]],
    'settings' => [
        ['key' => 'store', 'names' => ['en' => 'Number of the store', 'ar' => 'رقم المتجر'], 'says' => ['en' => 'Stands beside the tokens when they are handed out.', 'ar' => 'يظهر بجانب الرموز عند إصدارها.'], 'example' => '100200', 'pattern' => '/^[0-9]{1,12}$/'],
        ['key' => 'store_currency', 'names' => ['en' => 'Currency of the store', 'ar' => 'عملة المتجر'], 'says' => ['en' => 'The one its products are priced in. Orders tell their own.', 'ar' => 'العملة التي تُسعَّر بها المنتجات. أما الطلبات فتذكر عملتها بنفسها.'], 'example' => 'SAR', 'is' => 'currency'],
    ],
    'hosts' => ['api.zid.sa'],
    'auth' => [
        'kind' => 'bearer',
        'secrets' => [
            ['key' => 'authorization', 'names' => ['en' => 'Authorization token', 'ar' => 'رمز Authorization'], 'says' => ['en' => 'The long one, called "authorization". It holds for about three years.', 'ar' => 'الرمز الطويل المسمّى authorization، ويبقى صالحاً نحو ثلاث سنوات.']],
            ['key' => 'manager', 'names' => ['en' => 'Manager token', 'ar' => 'رمز المدير'], 'says' => ['en' => 'The one called "access_token" or X-Manager-Token.', 'ar' => 'الرمز المسمّى access_token أو X-Manager-Token.']],
        ],
        'also' => ['X-Manager-Token' => '{secret:manager}', 'Store-Id' => '{store}'],
        'reads' => ['third_order_read', 'third_coupons_read'], 'refuses' => ['*_write'],
        'ends' => null,
        'how' => [
            'en' => 'In the partner dashboard of Zid create a private application (Apps, All Apps, Create application). Under General settings choose the scopes Orders (Read), Coupons (Read) and Store Core (Read), and none that says Read and Write. Activate the application on your store and take the two tokens and the number of the store: Zid Bridge hands them out, and shows them once. The store may need the add-on Direct Integration (APIs). Zid does not tell here how far a token reaches, so choose the scopes with care.',
            'ar' => 'في لوحة شركاء زد أنشئ تطبيقاً خاصاً (التطبيقات، كل التطبيقات، إنشاء تطبيق). من الإعدادات العامة اختر صلاحيات الطلبات (قراءة) وقسائم التخفيض (قراءة) وبيانات المتجر الأساسية (قراءة)، ولا تختر أي صلاحية قراءة وكتابة. فعّل التطبيق على متجرك وخذ الرمزين ورقم المتجر: تسلّمها أداة Zid Bridge وتعرضها مرة واحدة فقط. قد يحتاج المتجر إلى إضافة الربط المباشر (APIs). لا تخبر زد بحدود الرمز، فاختر الصلاحيات بعناية.',
        ],
    ],
    'probe' => ['path' => '/v1/managers/account/store', 'must' => ['store.id'], 'name' => 'store.title'],
    'sources' => ['kind' => 'store', 'is_one_everywhere' => true, 'one' => ['key' => 'store.id', 'name' => 'store.title', 'currency' => ['setting' => 'store_currency'], 'zone' => 'store.timezone']],
    // Sixty questions a minute for each application on each store.
    'limits' => ['every_ms' => 1050, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [
        // A right that is missing comes as 401 like one that ended, and is another thing.
        ['when' => 'status', 'in' => ['error'], 'is' => 'error_inside', 'says' => 'message.description', 'words' => ['invalid scope(s) provided.' => 'not_allowed', 'subscription is not active.' => 'not_allowed']],
    ]],
    'datasets' => [
        'orders' => [
            'ask' => ['path' => '/v1/managers/store/orders', 'headers' => ['Accept-Language' => 'en', 'Role' => 'Manager'], 'query' => ['payload_type' => 'default', 'date_attribute' => 'updated_at', 'date_from' => '{since}', 'date_to' => '{until}', 'per_page' => '{size}', 'cursor' => ''], 'size' => 50],
            'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next_cursor'],
            'rows' => 'orders', 'must' => ['total_order_count'],
            'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650],
            'every_minutes' => ['least' => 10, 'usual' => 60], 'zone' => 'UTC',
            'map' => [
                'key' => 'id', 'seen_at' => 'updated_at', 'number' => 'code', 'placed_at' => 'created_at',
                'state' => ['order_status.code', 'one_of' => ['new' => 'placed', 'preparing' => 'processing', 'ready' => 'processing', 'indelivery' => 'shipped', 'delivered' => 'delivered', 'cancelled' => 'cancelled', 'reverse_in_progress' => 'delivered', 'partially_reversed' => 'delivered', 'reversed' => 'returned']],
                'said_state' => 'order_status.code',
                'payment_state' => ['payment_status', 'one_of' => ['pending' => 'unpaid', 'paid' => 'paid', 'partially_paid' => 'partly_paid', 'refunded' => 'refunded', 'voided' => 'failed']],
                'pay_way' => ['payment.method.code', 'one_of' => [
                    'zidpay' => 'card', 'hyperpay' => 'card', 'payfort' => 'card', 'paytabs' => 'card', 'moyasar' => 'card', 'tap' => 'card', 'payment_link.zidpay' => 'card',
                    'tamara' => 'later', 'tabby' => 'later', 'mispay' => 'later', 'madfu' => 'later', 'emkan' => 'later', 'zid_cod' => 'cod', 'zid_bank_transfer' => 'bank', 'zid_cop' => 'other', 'manual' => 'other',
                    'POS-CASH' => 'other', 'POS-SPLIT' => 'other', 'POS-CC' => 'card', 'POS-NEARPAY' => 'card', 'POS-TERMINAL-SUREPAY' => 'card', 'POS-PAYMENT-LINK' => 'card', 'POS-TAMARA' => 'later', 'POS-TABBY' => 'later',
                ]],
                'currency' => 'currency_code', 'total' => ['order_total', 'money'], 'tax' => ['payment.invoice[code=vat].value', 'money'],
                'shipping' => ['payment.invoice[code=shipping].value', 'money'], 'other_charges' => ['payment.invoice[code=zid_cod].value', 'money'],
                'is_tax_inside' => ['is' => true], 'coupon' => 'coupons[0].code', 'channel' => 'source_code', 'city' => 'shipping.address.city.name',
                'customer' => ['first_of' => ['customer.email', 'customer.mobile', 'customer.id'], 'person:customer'],
                'came_source' => ['first_of' => ['marketing_source.utm_source', 'marketing_source.referer']], 'came_medium' => 'marketing_source.utm_medium', 'came_campaign' => 'marketing_source.utm_campaign',
                'delivered_at' => 'delivered_at',
            ],
            'with' => ['order_lines' => ['rows' => 'products', 'map' => [
                'key' => 'order_product_id', 'product_key' => ['first_of' => ['parent_id', 'id']], 'variant_key' => 'id', 'sku' => 'sku', 'barcode' => 'barcode', 'name' => 'name',
                'quantity' => 'quantity', 'unit_price' => ['price_with_additions', 'money'], 'tax' => ['discounted_tax_amount', 'money'], 'total' => ['discounted_total', 'money'],
            ]]],
            'one' => ['path' => '/v1/managers/store/orders/{key}/view', 'headers' => ['Accept-Language' => 'en', 'Role' => 'Manager'], 'rows' => 'order'],
            'gaps' => [
                'country' => 'Zid gives the name of a country and no code.', 'is_test' => 'Zid marks no order as a test.', 'reduction' => 'Zid tells reductions under many codes and not whether they are written with a sign.',
                'shipping' => 'Without tax, while the lines are told with it. A nought is left out and stays unknown.', 'coupon' => 'The first one, where an order had several.',
            ],
        ],
        'returns' => [
            'ask' => ['path' => '/v1/managers/store/orders', 'headers' => ['Accept-Language' => 'en', 'Role' => 'Manager'], 'query' => ['status' => 'reverse_in_progress,partially_reversed,reversed', 'date_attribute' => 'updated_at', 'date_from' => '{since}', 'date_to' => '{until}', 'per_page' => '{size}', 'cursor' => ''], 'size' => 50],
            'pages' => ['kind' => 'cursor', 'param' => 'cursor', 'next' => 'next_cursor'],
            'rows' => 'orders', 'must' => ['total_order_count'],
            'by' => ['kind' => 'changed', 'overlap_minutes' => 10, 'as' => 'iso'], 'days' => ['back' => 3650],
            'every_minutes' => ['least' => 30, 'usual' => 240], 'zone' => 'UTC',
            'then' => ['refunds' => ['path' => '/v1/managers/store/orders/{key}/view', 'headers' => ['Accept-Language' => 'en', 'Role' => 'Manager'], 'rows' => 'order.refunds']],
            'shape' => 'zid_refunds',
            'map' => [
                'key' => 'id', 'order_key' => 'of.id', 'kind' => ['source', 'one_of' => ['order_reverse' => 'refund', 'direct' => 'refund', 'pos_return' => 'refund', 'pos_exchange' => 'exchange'], 'else' => 'refund'],
                // It stands in the list only once the payment company took it, or a person wrote down that it was paid.
                'stage' => ['is' => 'refunded'], 'currency' => ['first_of' => ['currency_code', 'of.currency_code']], 'amount' => ['amount', 'money'], 'made_at' => 'created_at',
            ],
            'gaps' => ['reason' => 'Told with the request for a return and not with the refund.', 'order_key' => 'A refund made at the payment company alone does not mark the order, so it is not found this way.'],
        ],
        'listings' => [
            'ask' => ['path' => '/v1/products/', 'headers' => ['Accept-Language' => 'en', 'Role' => 'Manager'], 'query' => ['is_purchasable' => 'true', 'page' => '{page}', 'page_size' => '{size}'], 'size' => 100],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'count'],
            'rows' => 'results', 'must' => ['count'],
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 720],
            'map' => [
                'key' => 'id', 'seen_at' => 'updated_at', 'product_key' => ['first_of' => ['parent_id', 'id']], 'variant_key' => 'id', 'sku' => 'sku', 'barcode' => 'barcode',
                'name' => ['first_of' => ['name.ar', 'name.en']], 'brand' => 'brand.name', 'category' => 'categories[0].name',
                'state' => ['is_published', 'one_of' => ['true' => 'live', 'false' => 'hidden']], 'price' => ['price', 'money'], 'currency' => ['source'], 'stock' => 'quantity',
            ],
            'gaps' => ['price' => 'As stored. A sale price has days of its own that are not told, so it is not taken for the price of today.', 'is_tax_inside' => 'Stands in the tax settings of the store and not with a product.', 'stock' => 'Empty means unlimited.'],
        ],
        'promotions' => [
            'ask' => ['path' => '/v1/managers/store/coupons', 'headers' => ['Accept-Language' => 'en', 'Role' => 'Manager'], 'query' => ['page' => '{page}', 'per_page' => '{size}'], 'size' => 50],
            'pages' => ['kind' => 'number', 'from' => 1, 'of' => 'pagination.result_count'],
            'rows' => 'coupons', 'must' => ['pagination'],
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 60, 'usual' => 1440],
            'map' => [
                'key' => 'id', 'code' => 'code', 'name' => 'name', 'kind' => ['discount_type', 'one_of' => ['f' => 'amount', 'p' => 'percent', 'n' => 'other'], 'else' => 'other'], 'value' => 'discount', 'currency' => ['source'],
                'starts_at' => ['date_start', 'moment:Y-m-d'], 'least_spend' => ['total', 'money'], 'used' => 'total_usage',
                'state' => ['status_code', 'one_of' => ['coupon_active' => 'running', 'coupon_inactive' => 'off', 'coupon_expired' => 'ended', 'coupon_used' => 'ended', 'coupon_unstarted' => 'planned']],
            ],
            'gaps' => ['ends_at' => 'Told as its last day and not as a moment. Whether it ended stands in its state.', 'limit' => 'A nought there means that there is none, so it is not read as a number.'],
        ],
    ],
    'gaps' => [
        'en' => ['What Zid or a marketplace behind it keeps of a sale', 'Test orders', 'Refunds made at the payment company alone', 'The messages Zid sends can be ordered only by writing, so nothing is pushed here'],
        'ar' => ['ما تقتطعه زد أو أي سوق خلفها من البيع', 'الطلبات التجريبية', 'المبالغ المستردة لدى شركة الدفع وحدها', 'تنبيهات زد لا تُفعَّل إلا بطلب كتابة، لذلك لا يصل شيء تلقائياً'],
    ],
    'costs' => null,
];
