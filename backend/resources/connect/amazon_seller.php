<?php

declare(strict_types=1);

/**
 * Amazon, for who sells there. Who bought and where to is never asked for: that is restricted data, needs a right of its
 * own at Amazon, and nothing here depends on it. What Amazon pays out comes with every movement behind it.
 */
$lies = 'inventoryDetails';

return [
    'key' => 'amazon_seller', 'version' => 1, 'names' => ['en' => 'Amazon (sellers)', 'ar' => 'أمازون (البائعون)'], 'area' => 'commerce',
    'api' => ['version' => 'orders 2026-01-01, finances 2024-06-19 and v0, listings 2021-08-01, sellers v1', 'read_on' => '2026-12-26', 'documents' => [
        'own_application' => 'https://developer-docs.amazon.com/sp-api/docs/self-authorization', 'private_developer' => 'https://developer-docs.amazon.com/sp-api/docs/register-as-a-private-developer', 'hosts' => 'https://developer-docs.amazon.com/sp-api/docs/sp-api-endpoints',
        'orders' => 'https://developer-docs.amazon.com/sp-api/docs/orders-api', 'finances' => 'https://developer-docs.amazon.com/sp-api/docs/finances-api', 'listings' => 'https://developer-docs.amazon.com/sp-api/docs/listings-items-api',
        'models' => 'https://github.com/amzn/selling-partner-api-models', 'limits' => 'https://developer-docs.amazon.com/sp-api/docs/usage-plans-and-rate-limits', 'restricted' => 'https://developer-docs.amazon.com/sp-api/docs/access-orders-pii',
    ]],
    'settings' => [['key' => 'seller', 'names' => ['en' => 'Merchant token', 'ar' => 'معرّف البائع (Merchant token)'], 'says' => ['en' => 'Seller Central, Settings, Account info, Merchant token.', 'ar' => 'من Seller Central ثم الإعدادات ثم معلومات الحساب ثم Merchant token.'], 'example' => 'A1INVENTED2ID', 'pattern' => '/^[A-Z0-9]{8,20}$/']],
    // Egypt, the Emirates and Saudi Arabia are asked at the European address.
    'hosts' => ['sellingpartnerapi-eu.amazon.com', 'api.amazon.com'],
    'auth' => [
        'kind' => 'refresh',
        'secrets' => [
            ['key' => 'client_id', 'names' => ['en' => 'LWA client ID', 'ar' => 'معرّف التطبيق (LWA client ID)']],
            ['key' => 'client_secret', 'names' => ['en' => 'LWA client secret', 'ar' => 'المفتاح السري للتطبيق (LWA client secret)'], 'says' => ['en' => 'Amazon lets it end after 180 days. Make a new one in time and enter it here.', 'ar' => 'ينتهي لدى أمازون بعد 180 يوماً. أنشئ مفتاحاً جديداً قبل ذلك وأدخله هنا.']],
            ['key' => 'lasting', 'names' => ['en' => 'Refresh token', 'ar' => 'رمز التحديث (Refresh token)']],
        ],
        'reads' => ['inventory_and_order_tracking', 'finance_and_accounting', 'product_listing', 'selling_partner_insights', 'amazon_fulfillment'],
        'wide' => ['en' => 'Amazon has no role that only reads products or what lies in its stores: "Product Listing" could also change the first, and "Amazon Fulfillment" send goods in and out. Nothing is written from here.', 'ar' => 'لا تتيح أمازون دوراً يقرأ المنتجات أو مخزون مستودعاتها فقط: دور Product Listing يسمح بتعديل المنتجات، ودور Amazon Fulfillment يسمح بإدخال البضاعة وإخراجها. لا نكتب شيئاً من هنا.'],
        'ask' => ['host' => 'api.amazon.com', 'path' => '/auth/o2/token', 'body' => ['grant_type' => 'refresh_token', 'refresh_token' => '{secret:lasting}', 'client_id' => '{secret:client_id}', 'client_secret' => '{secret:client_secret}']],
        'gives' => ['token' => 'access_token', 'lasts' => 'expires_in'],
        'as' => ['name' => 'x-amz-access-token', 'before' => ''],
        'ends' => null,
        'how' => [
            'en' => 'In Seller Central, as the main user, open Apps and Services, Develop Apps and register as a private developer for your own account. Ask for the roles Inventory and Order Tracking, Finance and Accounting, Product Listing and Selling Partner Insights, for Amazon Fulfillment only if your goods lie in Amazon\'s stores and you want their stock here, and for no restricted role: no name and no address of a buyer is needed. Create an app of the type SP API, open Authorize and copy the refresh token, then View beside LWA credentials for the client ID and the client secret.',
            'ar' => 'في Seller Central، بحساب المستخدم الرئيسي، افتح Apps and Services ثم Develop Apps وسجّل كمطوّر خاص لحسابك أنت. اطلب الأدوار Inventory and Order Tracking وFinance and Accounting وProduct Listing وSelling Partner Insights، وأضف Amazon Fulfillment فقط إذا كانت بضاعتك في مستودعات أمازون وتريد رؤية مخزونها هنا، ولا تطلب أي دور مقيّد، فلا حاجة إلى اسم المشتري ولا عنوانه. أنشئ تطبيقاً من نوع SP API، ثم افتح Authorize وانسخ رمز التحديث، ثم View بجوار LWA credentials وانسخ معرّف التطبيق ومفتاحه السري.',
        ],
    ],
    'probe' => ['path' => '/sellers/v1/marketplaceParticipations', 'must' => ['payload[0].marketplace.id'], 'name' => 'payload[0].storeName'],
    'sources' => ['kind' => 'marketplace', 'is_one_everywhere' => false, 'list' => ['ask' => ['path' => '/sellers/v1/marketplaceParticipations'], 'pages' => ['kind' => 'none'], 'rows' => 'payload', 'key' => 'marketplace.id', 'name' => 'marketplace.name', 'currency' => 'marketplace.defaultCurrencyCode']],
    // A search for orders may be repeated twenty times at once and then every three minutes. The rest allows one in two seconds.
    'limits' => ['every_ms' => 2_000, 'again_after' => 'Retry-After', 'a_day' => null],
    'errors' => ['body' => [['when' => 'errors[0].code', 'is' => 'error_inside', 'says' => 'errors[0].code', 'words' => ['unauthorized' => 'not_allowed', 'accessdenied' => 'not_allowed', 'quotaexceeded' => 'too_fast', 'invalidinput' => 'bad_question', 'notfound' => 'gone', 'internalfailure' => 'their_fault', 'serviceunavailable' => 'their_fault']]]],
    'datasets' => [
        'orders' => [
            'ask' => ['path' => '/orders/2026-01-01/orders', 'query' => ['lastUpdatedAfter' => '{since}', 'marketplaceIds' => '{source}', 'includedData' => 'PROCEEDS,PROMOTION,CANCELLATION,FULFILLMENT,PAYMENT', 'maxResultsPerPage' => '{size}', 'paginationToken' => '{cursor}'], 'size' => 100],
            'pages' => ['kind' => 'cursor', 'next' => 'pagination.nextToken'], 'rows' => 'orders',
            'by' => ['kind' => 'changed', 'overlap_minutes' => 60, 'as' => 'iso'], 'days' => ['back' => 730], 'every_minutes' => ['least' => 60, 'usual' => 180],
            'shape' => 'amazon_seller',
            'map' => [
                'key' => 'orderId', 'seen_at' => 'lastUpdatedTime', 'number' => 'orderId', 'placed_at' => 'createdTime',
                'state' => ['fulfillment.fulfillmentStatus', 'one_of' => ['PENDING_AVAILABILITY' => 'placed', 'PENDING' => 'placed', 'UNSHIPPED' => 'confirmed', 'PARTIALLY_SHIPPED' => 'processing', 'SHIPPED' => 'shipped', 'CANCELLED' => 'cancelled', 'UNFULFILLABLE' => 'failed']], 'said_state' => 'fulfillment.fulfillmentStatus',
                'pay_way' => ['payment.paymentExecutions[0].paymentMethod', 'one_of' => ['CashOnDelivery' => 'cod', 'COD' => 'cod', 'CreditCard' => 'card'], 'else' => 'unknown'],
                'currency' => 'proceeds.grandTotal.currencyCode', 'total' => ['proceeds.grandTotal.amount', 'money'], 'goods' => ['proceeds.breakdowns[type=ITEM].subtotal.amount', 'money'], 'shipping' => ['proceeds.breakdowns[type=SHIPPING].subtotal.amount', 'money'],
                'tax' => ['proceeds.breakdowns[type=TAX].subtotal.amount', 'money'], 'reduction' => ['@off', 'money'], 'other_charges' => ['@charges', 'money'], 'is_tax_inside' => ['is' => false], 'channel' => 'salesChannel.channelName',
                'cancel_reason' => 'orderItems[0].cancellation.cancellationExecution.cancelReason',
            ],
            'with' => ['order_lines' => ['rows' => 'orderItems', 'map' => [
                'key' => 'orderItemId', 'product_key' => 'product.asin', 'sku' => 'product.sellerSku', 'name' => 'product.title', 'quantity' => 'quantityOrdered', 'unit_price' => ['product.price.unitPrice.amount', 'money'],
                'reduction' => ['@off', 'money'], 'tax' => ['proceeds.breakdowns[type=TAX].subtotal.amount', 'money'], 'total' => ['proceeds.breakdowns[type=ITEM].subtotal.amount', 'money'],
            ]]],
            'one' => ['path' => '/orders/2026-01-01/orders/{key}', 'query' => ['includedData' => 'PROCEEDS,PROMOTION,CANCELLATION,FULFILLMENT,PAYMENT'], 'rows' => 'order'],
            'gaps' => ['payment_state' => 'The customer pays Amazon. What reached the seller is told by the payouts.', 'total' => 'What the sale brings the seller. An order whose payment Amazon is waiting for has none and is read once it has.', 'country' => 'Where a parcel goes is restricted data and is not asked for.', 'customer' => 'Restricted data, not asked for.', 'is_tax_inside' => 'Amazon names the tax beside the goods.', 'order_lines' => 'The total of a line is before its reduction.'],
        ],
        'returns' => [
            'ask' => ['path' => '/finances/2024-06-19/transactions', 'query' => ['postedAfter' => '{since}', 'postedBefore' => '{until}', 'marketplaceId' => '{source}', 'nextToken' => '{cursor}']],
            'pages' => ['kind' => 'cursor', 'next' => 'payload.nextToken'], 'rows' => 'payload.transactions',
            'keep_if' => ['transactionType' => ['Refund']],
            // A movement may be posted two days after it happened. Asked for more than 180 days at once Amazon answers with nothing, and the last two minutes it does not tell.
            'by' => ['kind' => 'changed', 'overlap_minutes' => 2_880, 'as' => 'iso', 'until' => 'after', 'settles_minutes' => 5], 'days' => ['back' => 730, 'at_once' => 90], 'every_minutes' => ['least' => 60, 'usual' => 360],
            'shape' => 'amazon_seller',
            'map' => [
                // What was held back first comes again under a number of its own once it is let go, and names the first. Both are the one refund.
                'key' => ['first_of' => ['relatedIdentifiers[relatedIdentifierName=DEFERRED_TRANSACTION_ID].relatedIdentifierValue', 'transactionId']], 'order_key' => 'relatedIdentifiers[relatedIdentifierName=ORDER_ID].relatedIdentifierValue', 'kind' => ['is' => 'refund'], 'stage' => ['transactionStatus', 'one_of' => ['DEFERRED' => 'approved', 'RELEASED' => 'refunded'], 'else' => 'unknown'], 'currency' => 'totalAmount.currencyCode', 'amount' => ['@given_back', 'money'], 'made_at' => 'postedDate',
            ],
            'with' => ['return_lines' => ['rows' => 'items', 'map' => ['key' => ['nth'], 'sku' => 'contexts[contextType=ProductContext].sku', 'quantity' => 'contexts[contextType=ProductContext].quantityShipped']]],
            'gaps' => ['kind' => 'Money given back. Whether the goods came back is not told here.', 'stage' => 'Approved as long as Amazon holds the movement back; it counts as given back once that is let go.', 'reason' => 'Only in a report of Amazon that is not read.', 'fee' => 'The part of its fee that Amazon gives back stands in the payout.'],
        ],
        'listings' => [
            'ask' => ['path' => '/listings/2021-08-01/items/{seller}', 'query' => ['marketplaceIds' => '{source}', 'includedData' => 'summaries,offers,fulfillmentAvailability', 'pageSize' => '{size}', 'pageToken' => '{cursor}'], 'size' => 20],
            // Amazon hands out a thousand at the most. Where there are more the reading says that it is not the whole.
            'pages' => ['kind' => 'cursor', 'next' => 'pagination.nextToken', 'of' => 'numberOfResults'], 'rows' => 'items', 'shape' => 'amazon_seller',
            'by' => ['kind' => 'none'], 'whole' => true, 'every_minutes' => ['least' => 180, 'usual' => 720],
            'map' => [
                'key' => 'sku', 'seen_at' => 'summaries[0].lastUpdatedDate', 'sku' => 'sku', 'product_key' => ['first_of' => ['summaries[0].asin', 'sku']], 'name' => 'summaries[0].itemName', 'state' => ['@state', 'one_of' => ['BUYABLE' => 'live', 'NOT_BUYABLE' => 'hidden']],
                'price' => ['offers[offerType=B2C].price.amount', 'money'], 'currency' => ['source'], 'stock' => 'fulfillmentAvailability[fulfillmentChannelCode=DEFAULT].quantity', 'place' => 'summaries[0].marketplaceId',
            ],
            'gaps' => ['stock' => 'What the seller ships from his own store. What lies at Amazon is not among it.', 'state' => 'What cannot be bought is hidden, whatever the reason.', 'was_price' => 'Not told.'],
        ],
        'stock' => [
            'ask' => ['path' => '/fba/inventory/v1/summaries', 'query' => ['details' => 'true', 'granularityType' => 'Marketplace', 'granularityId' => '{source}', 'marketplaceIds' => '{source}', 'nextToken' => '{cursor}']],
            'pages' => ['kind' => 'cursor', 'next' => 'pagination.nextToken'], 'rows' => 'payload.inventorySummaries', 'by' => ['kind' => 'none'], 'every_minutes' => ['least' => 360, 'usual' => 1440],
            // One row for each day, so that what lay there yesterday stays.
            'map' => [
                'key' => ['join' => ['@read_on', 'sellerSku', 'condition']], 'on_day' => '@read_on', 'place_key' => ['is' => 'amazon', 'says' => 'Amazon tells the sum of all its stores in a country and not which one it is.'], 'place_name' => ['is' => 'Amazon', 'says' => 'The name of the place.'], 'place_kind' => ['is' => 'marketplace', 'says' => 'It lies at the marketplace.'],
                'product_key' => 'asin', 'sku' => 'sellerSku', 'on_hand' => ['sum_of' => ["{$lies}.fulfillableQuantity", "{$lies}.reservedQuantity.totalReservedQuantity", "{$lies}.unfulfillableQuantity.totalUnfulfillableQuantity", "{$lies}.researchingQuantity.totalResearchingQuantity"]],
                'free' => "{$lies}.fulfillableQuantity", 'reserved' => "{$lies}.reservedQuantity.totalReservedQuantity", 'damaged' => "{$lies}.unfulfillableQuantity.totalUnfulfillableQuantity",
                'coming' => ['sum_of' => ["{$lies}.inboundWorkingQuantity", "{$lies}.inboundShippedQuantity", "{$lies}.inboundReceivingQuantity"]],
            ],
            'gaps' => ['on_hand' => 'What can be sold, what is reserved, what cannot be sold and what Amazon is looking for. What is on its way in stands apart.', 'damaged' => 'Everything Amazon does not sell, whatever the reason, expired goods among it.', 'lot' => 'Amazon does not tell it.', 'expires_on' => 'Amazon does not tell it.', 'unit_value' => 'Amazon does not know what the goods cost.'],
        ],
        'payouts' => [
            'ask' => ['path' => '/finances/v0/financialEventGroups', 'query' => ['FinancialEventGroupStartedAfter' => '{since}', 'FinancialEventGroupStartedBefore' => '{until}', 'MaxResultsPerPage' => '{size}', 'NextToken' => '{cursor}'], 'size' => 100],
            'pages' => ['kind' => 'cursor', 'next' => 'payload.NextToken'], 'rows' => 'payload.FinancialEventGroupList',
            // The groups are those of the whole account. Each stands with the marketplace whose money it is in.
            'keep_if' => ['OriginalTotal.CurrencyCode' => ['{currency}']],
            // A group is open for two weeks and paid some days later.
            'by' => ['kind' => 'changed', 'overlap_minutes' => 43_200, 'as' => 'iso', 'until' => 'after', 'settles_minutes' => 5], 'days' => ['back' => 730, 'at_once' => 90], 'every_minutes' => ['least' => 180, 'usual' => 1440],
            'then' => ['movements' => ['path' => '/finances/2024-06-19/transactions', 'query' => ['relatedIdentifierName' => 'FINANCIAL_EVENT_GROUP_ID', 'relatedIdentifierValue' => '{key}', 'nextToken' => '{cursor}'], 'rows' => 'payload.transactions', 'pages' => ['kind' => 'cursor', 'next' => 'payload.nextToken']]],
            'shape' => 'amazon_seller',
            'map' => [
                'key' => 'FinancialEventGroupId', 'state' => ['@state', 'one_of' => ['Open' => 'planned', 'Succeeded' => 'paid', 'Processing' => 'on_the_way', 'Initiated' => 'on_the_way', 'Failed' => 'failed'], 'else' => 'unknown'], 'said_state' => 'FundTransferStatus',
                'made_on' => ['first_of' => ['FundTransferDate', 'FinancialEventGroupEnd', 'FinancialEventGroupStart'], 'moment'], 'covers_from' => ['FinancialEventGroupStart', 'moment'], 'covers_to' => ['FinancialEventGroupEnd', 'moment'],
                'amount' => ['OriginalTotal.CurrencyAmount', 'money'], 'currency' => 'OriginalTotal.CurrencyCode', 'reference' => 'TraceId', 'account_hint' => 'AccountTail',
            ],
            'with' => ['payout_items' => ['rows' => '@items', 'map' => [
                'key' => 'key', 'kind' => ['kind', 'one_of' => array_combine($kinds = ['charge', 'refund', 'fee', 'commission', 'fulfilment', 'storage', 'shipping', 'advertising', 'reserve', 'cod', 'tax', 'adjustment', 'other'], $kinds), 'else' => 'other'],
                'for_kind' => ['is' => 'order'], 'for_key' => 'order', 'amount' => ['amount', 'money'], 'net' => ['amount', 'money'], 'currency' => 'totalAmount.currencyCode', 'on_day' => ['postedDate', 'moment'],
            ]]],
            'gaps' => ['said_state' => 'Amazon does not list its words for the state of a transfer. One nobody knows is unknown.', 'payout_items' => 'The kind of a movement is read from the words in its name. Amazon publishes no list of them. What the movements do not explain of a payout that is closed stands as one part of its own.', 'held_back' => 'What Amazon still holds back is in no payout before it is let go.', 'currency' => 'Two marketplaces with the same money share one payout: connect it with one of them only.'],
        ],
    ],
    'gaps' => [
        'en' => ['Who bought and where to: restricted, and not asked for', 'Which lot of a product lies in Amazon\'s stores and when it expires', 'What advertising brought: that is the connector of Amazon Ads', 'More than a thousand products', 'Coupons and offers'],
        'ar' => ['من اشترى وإلى أين يُشحن: بيانات مقيّدة لا نطلبها', 'رقم تشغيلة المنتج في مستودعات أمازون وتاريخ انتهائه', 'ما حققته الإعلانات: له موصل إعلانات أمازون', 'ما يزيد على ألف منتج', 'القسائم والعروض'],
    ],
    'costs' => null,
];
