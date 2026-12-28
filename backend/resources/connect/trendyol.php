<?php

declare(strict_types=1);

/**
 * Trendyol. One order may travel in several packages and becomes new ones when a part of it is cancelled, so a row is a
 * package and `number` holds them together. A span of orders is at most two weeks, and only the last month is told.
 */
$finance = static fn (string $what, string $kinds): array => [
    'path' => "/integration/finance/che/sellers/{seller}/{$what}", 'query' => ['paymentOrderId' => '{key}', 'transactionTypes' => $kinds, 'page' => '{page}', 'size' => '{size}'], 'size' => 1000,
    'rows' => 'content', 'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 0, 'of' => 'totalElements', 'of_is' => 'rows'],
];

return [
    'key' => 'trendyol', 'version' => 1, 'names' => ['en' => 'Trendyol', 'ar' => 'ترينديول'], 'area' => 'commerce',
    'api' => ['version' => 'v2', 'read_on' => '2026-12-26', 'documents' => [
        'signing_in' => 'https://developers.trendyol.com/docs/2-authorization', 'limits' => 'https://developers.trendyol.com/docs/1-servis-limitleri', 'orders' => 'https://developers.trendyol.com/docs/sipariş-paketlerini-çekme-getshipmentpackages',
        'returns' => 'https://developers.trendyol.com/reference/getclaims', 'products' => 'https://developers.trendyol.com/reference/filterapprovedproducts', 'stock' => 'https://developers.trendyol.com/reference/filterapprovedproductsinventoryandprice',
        'payouts' => 'https://developers.trendyol.com/reference/getpaymentorder', 'movements' => 'https://developers.trendyol.com/docs/cari-hesap-ekstresi-entegrasyonu',
    ]],
    'settings' => [
        ['key' => 'seller', 'names' => ['en' => 'Seller number (Supplier ID)', 'ar' => 'رقم البائع (Supplier ID)'], 'example' => '123456', 'pattern' => '/^\d{1,12}$/'],
        ['key' => 'store_currency', 'names' => ['en' => 'Currency of the storefront', 'ar' => 'عملة الواجهة'], 'says' => ['en' => 'The one your products are priced in there. Orders tell their own.', 'ar' => 'العملة التي تسعّر بها منتجاتك هناك، أما الطلبات فتحمل عملتها.'], 'example' => 'TRY', 'pattern' => '/^[A-Z]{3}$/'],
    ],
    'hosts' => ['apigw.trendyol.com'],
    'auth' => [
        'kind' => 'basic',
        'secrets' => [
            ['key' => 'api_key', 'names' => ['en' => 'API Key', 'ar' => 'مفتاح API']],
            ['key' => 'api_secret', 'names' => ['en' => 'API Secret Key', 'ar' => 'سر API']],
        ],
        'reads' => [],
        'wide' => ['en' => 'Trendyol has one key for reading and writing. Nothing is written from here, but whoever holds the key could.', 'ar' => 'تمنح ترينديول مفتاحاً واحداً للقراءة والكتابة. لا نكتب شيئاً من هنا، لكن من يملك المفتاح يستطيع.'],
        'ends' => null,
        'how' => [
            'en' => 'Sign in to the seller panel of Trendyol as its owner, open the account information (Hesap Bilgilerim) and there the integration information (Entegrasyon Bilgileri). Copy the seller number, the API Key and the API Secret Key into the fields.',
            'ar' => 'ادخل إلى لوحة البائع في ترينديول بحساب المالك، وافتح معلومات الحساب (Hesap Bilgilerim) ثم معلومات الربط (Entegrasyon Bilgileri). انسخ رقم البائع وAPI Key وAPI Secret Key إلى الحقول.',
        ],
    ],
    'probe' => ['path' => '/integration/product/sellers/{seller}/products/approved', 'query' => ['page' => '0', 'size' => '1'], 'must' => ['totalElements'], 'name' => 'content[0].brand.name'],
    'sources' => ['kind' => 'marketplace', 'is_one_everywhere' => true, 'one' => ['key' => ['setting' => 'seller'], 'name' => ['setting' => 'seller'], 'currency' => ['setting' => 'store_currency'], 'zone' => ['is' => 'Europe/Istanbul'], 'is_tax_inside' => ['is' => true]]],
    // The smallest seller may ask for orders thirty times a minute.
    'limits' => ['every_ms' => 2100, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'exception', 'is' => 'error_inside', 'says' => 'exception', 'words' => ['clientapiauthenticationexception' => 'authority_ended', 'clientapiauthorizationexception' => 'not_allowed']]]],
    'datasets' => [
        'orders' => [
            'ask' => ['path' => '/integration/order/sellers/{seller}/v2/orders', 'query' => ['startDate' => '{since}', 'endDate' => '{until}', 'orderByField' => 'PackageLastModifiedDate', 'orderByDirection' => 'ASC', 'page' => '{page}', 'size' => '{size}'], 'size' => 200],
            'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 0, 'of' => 'totalElements', 'of_is' => 'rows', 'sorted_by' => ['lastModifiedDate', 'moment:ms']], 'rows' => 'content',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 60, 'as' => 'ms'], 'days' => ['back' => 30, 'at_once' => 7], 'every_minutes' => ['least' => 60, 'usual' => 180], 'zone' => 'Europe/Istanbul',
            'shape' => 'trendyol_seller',
            'map' => [
                'key' => 'shipmentPackageId', 'seen_at' => ['lastModifiedDate', 'moment:ms'], 'number' => 'orderNumber',
                // The day of the order is counted from the clock in Istanbul, every other moment from UTC.
                'placed_at' => ['orderDate', 'moment:ms_of_clock'],
                'state' => ['status', 'one_of' => ['Awaiting' => 'placed', 'Verified' => 'placed', 'Created' => 'confirmed', 'Picking' => 'processing', 'Invoiced' => 'processing', 'Shipped' => 'shipped', 'AtCollectionPoint' => 'shipped', 'Delivered' => 'delivered', 'UnDelivered' => 'failed', 'Returned' => 'returned', 'Cancelled' => 'cancelled', 'UnSupplied' => 'cancelled', 'UnPacked' => 'cancelled'], 'else' => 'unknown'],
                'said_state' => 'status', 'pay_way' => ['@pay', 'one_of' => ['cod' => 'cod', 'Kredi Kartı' => 'card', 'Banka Kartı' => 'card', 'Alışveriş Kredisi' => 'later', 'Cüzdan - Trendpay' => 'wallet', 'Şimdi Al Sonra Öde - Trendpay' => 'later'], 'else' => 'unknown'],
                'currency' => 'currencyCode', 'goods' => ['packageGrossAmount', 'money'], 'reduction' => ['packageTotalDiscount', 'money'], 'total' => ['packageTotalPrice', 'money'], 'is_tax_inside' => ['is' => true],
                'country' => 'orderCountryCode', 'customer' => ['customerId', 'person:customer'], 'channel' => 'channelId',
                'shipped_at' => ['packageHistories[status=Shipped].createdDate', 'moment:ms'], 'delivered_at' => ['packageHistories[status=Delivered].createdDate', 'moment:ms'], 'cancel_reason' => 'lines[0].cancelReason',
            ],
            'with' => ['order_lines' => ['rows' => 'lines', 'map' => ['key' => 'lineId', 'product_key' => 'contentId', 'sku' => 'stockCode', 'barcode' => 'barcode', 'name' => 'productName', 'quantity' => 'quantity', 'unit_price' => ['lineGrossAmount', 'money'], 'reduction' => ['@off', 'money'], 'total' => ['@total', 'money']]]],
            'gaps' => ['payment_state' => 'The customer pays Trendyol. A package is told once that is done, one that waits for it stands as placed.', 'tax' => 'The rate stands on each line, the amount is not told.', 'shipping' => 'Not told.', 'reduction' => 'A part of it may be borne by Trendyol; the payout shows it.'],
        ],
        'returns' => [
            'ask' => ['path' => '/integration/order/sellers/{seller}/claims', 'query' => ['startDate' => '{since}', 'endDate' => '{until}', 'page' => '{page}', 'size' => '{size}'], 'size' => 200],
            'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 0, 'of' => 'totalElements', 'of_is' => 'rows'], 'rows' => 'content',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 60, 'as' => 'ms'], 'days' => ['back' => 730, 'at_once' => 14], 'every_minutes' => ['least' => 60, 'usual' => 360], 'zone' => 'Europe/Istanbul',
            'shape' => 'trendyol_seller',
            'map' => [
                'key' => 'claimId', 'seen_at' => ['lastModifiedDate', 'moment:ms'], 'order_key' => 'orderShipmentPackageId', 'kind' => ['is' => 'return'], 'stage' => ['@stage', 'one_of' => ['asked' => 'asked', 'received' => 'received', 'approved' => 'approved', 'refused' => 'refused'], 'else' => 'unknown'],
                'reason' => 'items[0].claimItems[0].customerClaimItemReason.name', 'currency' => ['source'], 'amount' => ['@amount', 'money'], 'made_at' => ['claimDate', 'moment:ms'],
            ],
            'with' => ['return_lines' => ['rows' => 'items', 'map' => ['key' => 'orderLine.id', 'line_key' => 'orderLine.id', 'sku' => 'orderLine.merchantSku', 'quantity' => '@pieces', 'amount' => ['@amount', 'money']]]],
            'gaps' => ['currency' => 'A return does not tell one; it is that of the storefront.', 'amount' => 'The price of the pieces that were neither refused nor taken back by the customer.', 'stage' => 'Approved is the last that is told. What was taken off stands in the payout.'],
        ],
        'listings' => [
            'ask' => ['path' => '/integration/product/sellers/{seller}/products/approved', 'query' => ['page' => '{page}', 'size' => '{size}'], 'size' => 100],
            'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 0, 'of' => 'totalPages', 'of_is' => 'pages'], 'rows' => 'content', 'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 360, 'usual' => 1440],
            'then' => ['stock' => ['path' => '/integration/product/sellers/{seller}/products/approved/inventory-and-price', 'query' => ['contentId' => '{key}', 'page' => '{page}', 'size' => '{size}'], 'size' => 100, 'rows' => 'content', 'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 0, 'of' => 'totalPages', 'of_is' => 'pages']]],
            'shape' => 'trendyol_seller',
            'map' => [
                // The content is asked for its stock by its number, and each of its pieces becomes a row.
                'key' => ['first_of' => ['variantId', 'contentId']], 'product_key' => 'of.contentId', 'variant_key' => 'variantId', 'sku' => 'stockCode', 'barcode' => 'barcode', 'name' => 'of.title', 'brand' => 'of.brand.name', 'category' => 'of.category.name',
                'state' => ['@state', 'one_of' => ['live' => 'live', 'hidden' => 'hidden', 'ended' => 'ended']], 'price' => ['price.salePrice', 'money'], 'was_price' => ['price.listPrice', 'money'], 'currency' => ['source'], 'is_tax_inside' => ['is' => true], 'stock' => '@stock',
            ],
            'gaps' => ['currency' => 'That of the storefront.', 'state' => 'Only what Trendyol has approved. What waits for approval is not read.'],
        ],
        'payouts' => [
            'ask' => ['path' => '/integration/finance/che/sellers/{seller}/payment-order', 'query' => ['page' => '{page}', 'size' => '{size}'], 'size' => 10],
            'pages' => ['kind' => 'number', 'param' => 'page', 'from' => 0, 'of' => 'totalPages', 'of_is' => 'pages'], 'rows' => 'content', 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 720, 'usual' => 1440], 'zone' => 'Europe/Istanbul',
            // The region is told, its currency is not, and only that of Turkey stands in the documentation.
            'keep_if' => ['regionCode' => ['TR']],
            'then' => [
                'sold' => $finance('settlements', 'Sale,PayByLink,ProvisionPositive,ProvisionNegative,SellerRevenuePositive,SellerRevenueNegative,SellerRevenuePositiveCancel,SellerRevenueNegativeCancel'),
                'back' => $finance('settlements', 'Return,ManualRefund,ManualRefundCancel'),
                'off' => $finance('settlements', 'Discount,DiscountCancel,Coupon,CouponCancel,TyDiscount,TyDiscountCancel,TyCoupon,TyCouponCancel'),
                'commission' => $finance('settlements', 'CommissionPositive,CommissionNegative,CommissionPositiveCancel,CommissionNegativeCancel'),
                // What the customer paid for the way, and what of it was taken back.
                'delivery' => $finance('settlements', 'DeliveryFee,DeliveryFeeCancel'),
                'withheld' => $finance('otherfinancials', 'Stoppage'),
                'billed' => $finance('otherfinancials', 'DeductionInvoices,CommissionAgreementInvoice'),
                'rest' => $finance('otherfinancials', 'CashAdvance,WireTransfer,IncomingTransfer,ReturnInvoice,FinancialItem'),
            ],
            'shape' => 'trendyol_seller',
            'map' => [
                'key' => 'id', 'state' => ['status', 'one_of' => ['PAID' => 'paid'], 'else' => 'unknown'], 'said_state' => 'status', 'made_on' => ['payoutDate', 'moment:ms'],
                'amount' => ['amount', 'money'], 'currency' => ['is' => 'TRY'], 'reference' => 'id',
            ],
            'with' => ['payout_items' => ['rows' => '@items', 'map' => [
                'key' => '@key', 'kind' => ['@kind', 'one_of' => ['charge' => 'charge', 'refund' => 'refund', 'adjustment' => 'adjustment', 'commission' => 'commission', 'tax' => 'tax', 'fee' => 'fee', 'shipping' => 'shipping', 'other' => 'other'], 'else' => 'other'],
                'for_kind' => ['is' => 'order'], 'for_key' => 'orderNumber', 'amount' => ['@amount', 'money'], 'net' => ['@amount', 'money'], 'currency' => ['is' => 'TRY'], 'on_day' => ['transactionDate', 'moment:ms'],
            ]]],
            'gaps' => ['currency' => 'Trendyol does not tell one. Payouts of Turkey are in lira; those of another region are not taken.', 'state' => 'Only what was paid is listed.', 'payout_items' => 'What the movements do not explain of a payout stands as one part of its own.'],
        ],
    ],
    'gaps' => [
        'en' => ['Orders whose last change is more than a month old', 'Promotions', 'Payouts outside Turkey: Trendyol does not tell their currency', 'Products that wait for approval, and those beyond the first 10,000', 'What of an invoice of Trendyol is transport, advertising or service: it is one amount'],
        'ar' => ['الطلبات التي مضى على آخر تغيير فيها أكثر من شهر', 'العروض', 'الحوالات خارج تركيا: لا تذكر ترينديول عملتها', 'المنتجات التي تنتظر الموافقة، وما بعد أول 10,000 منتج', 'تفصيل فاتورة ترينديول بين الشحن والإعلان والخدمات: تأتي مبلغاً واحداً'],
    ],
    'costs' => null,
];
