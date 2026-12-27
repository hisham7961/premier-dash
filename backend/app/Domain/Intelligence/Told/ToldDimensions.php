<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Told;

use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Intelligence\DimensionDefinition;

/**
 * What the figures of the connected sources are divided by.
 *
 * A thing goes by the name its own source gives it, and by that source: two shops that both call something `1001` have
 * two things. Across sources a thing is one only where a link says so ({@see JoinsToThings}).
 */
final class ToldDimensions
{
    /** Kinds that are divided by the thing itself once somebody linked them, and the dimension that is. */
    private const LINKED = [
        'product' => [ToldSources::STORE_LINES, ToldSources::STORE_SOLD, ToldSources::STOCK],
        'article' => [ToldSources::STORE_LINES, ToldSources::STORE_SOLD, ToldSources::STOCK],
        'customer' => [ToldSources::STORE_ORDERS, ToldSources::STORE_LEFT, ToldSources::STORE_LINES, ToldSources::STORE_SOLD, ToldSources::CHARGES, ToldSources::SUBSCRIPTIONS],
        'campaign' => [ToldSources::STORE_ORDERS],
    ];

    /**
     * @param  list<DimensionDefinition>  $older
     * @return list<DimensionDefinition>
     */
    public static function beside(array $older): array
    {
        $more = [...self::ofTheOlder(), ...self::linked()];

        return [
            ...array_map(static fn (DimensionDefinition $one): DimensionDefinition => isset($more[$one->id]) ? $one->with($more[$one->id]) : $one, $older),
            ...self::all(),
        ];
    }

    /** @return array<string, array<string, array<string, mixed>>> what an older dimension is over these sources */
    private static function ofTheOlder(): array
    {
        $days = BusinessTime::todaySql();
        $band = "case when f.expires_on is null then 'no_expiry' when f.expires_on < {$days} then 'expired' when f.expires_on <= {$days} + 30 then 'within_30'"
            ." when f.expires_on <= {$days} + 90 then 'within_90' when f.expires_on <= {$days} + 180 then 'within_180' else 'later' end";
        $currency = [];

        foreach (ToldSources::all() as $id => $source) {
            if ($source->currency !== null) {
                $currency[$id] = self::plain($source->currency);
            }
        }

        return [
            'currency' => $currency,
            'country' => [
                ToldSources::STORE_ORDERS => self::plain('f.country'), ToldSources::STORE_LINES => self::plain('h.country'), ToldSources::STORE_SOLD => self::plain('h.country'), ToldSources::STORE_LEFT => self::plain('h.country'),
                ToldSources::PARCELS => self::plain('f.country'), ToldSources::PARCEL_CASH => self::plain('f.country'), ToldSources::AD_DAYS => self::plain('f.country'),
                ToldSources::AD_CLAIMS => self::plain('h.country'), ToldSources::USAGE_DAYS => self::plain('f.country'),
            ],
            'city' => [
                ToldSources::STORE_ORDERS => self::plain('f.city'), ToldSources::STORE_LINES => self::plain('h.city'), ToldSources::STORE_SOLD => self::plain('h.city'), ToldSources::STORE_LEFT => self::plain('h.city'),
                ToldSources::PARCELS => self::plain('f.city'), ToldSources::PARCEL_CASH => self::plain('f.city'),
            ],
            'expiry_window' => [ToldSources::STOCK => self::plain($band)],
        ];
    }

    /** @return array<string, array<string, array<string, mixed>>> */
    private static function linked(): array
    {
        if (! app()->bound(JoinsToThings::class)) {
            return [];
        }

        $joins = app(JoinsToThings::class);
        $found = [];

        foreach (self::LINKED as $kind => $sources) {
            foreach ($sources as $source) {
                if (($how = $joins->how($kind, $source)) !== null) {
                    $found[$kind][$source] = $how;
                }
            }
        }

        return $found;
    }

    /** @return list<DimensionDefinition> */
    private static function all(): array
    {
        $every = array_keys(ToldSources::all());
        $entity = [['alias' => 'dim_business', 'sql' => 'left join legal_entities as dim_business on dim_business.id = f.legal_entity_id']];
        $source = [['alias' => 'dim_source', 'sql' => 'left join connect_sources as dim_source on dim_source.id = f.connect_source_id and dim_source.legal_entity_id = f.legal_entity_id']];
        $campaign = static fn (string $row): array => self::named($row, 'campaign_key', 'fabric_campaigns', 'dim_campaign');
        $set = static fn (string $row): array => self::named($row, 'set_key', 'fabric_campaigns', 'dim_ad_set');
        $ad = static fn (string $row): array => self::named($row, 'ad_key', 'fabric_campaigns', 'dim_ad');
        $creative = static fn (string $row): array => [
            'key' => "case when dim_creative.creative_key is not null then f.connect_source_id || ':' || dim_creative.creative_key end", 'label' => 'coalesce(dim_words.headline, dim_creative.creative_key)',
            'joins' => [
                self::join('fabric_campaigns', 'dim_creative', "{$row}.ad_key"),
                ['alias' => 'dim_words', 'sql' => 'left join fabric_creatives as dim_words on dim_words.connect_source_id = f.connect_source_id and dim_words.legal_entity_id = f.legal_entity_id and dim_words.key = dim_creative.creative_key and dim_words.gone_at is null'],
            ],
        ];
        $project = static fn (string $column): array => ['key' => "case when {$column} is not null then f.connect_source_id || ':' || {$column} end", 'label' => $column];

        return [
            self::one('business', 'Company of the group', 'شركة المجموعة', 'business', array_fill_keys($every, ['key' => 'f.legal_entity_id', 'label' => 'dim_business.name', 'joins' => $entity])),
            self::one('source', 'Told by', 'المصدر', 'business', array_fill_keys($every, ['key' => 'f.connect_source_id', 'label' => 'dim_source.name', 'joins' => $source])),
            self::one('store_channel', 'Where it was ordered', 'قناة الطلب', 'business', [
                ToldSources::STORE_ORDERS => self::plain('f.channel'), ToldSources::STORE_LINES => self::plain('h.channel'), ToldSources::STORE_SOLD => self::plain('h.channel'), ToldSources::STORE_LEFT => self::plain('h.channel'),
            ]),
            self::one('came_from', 'Where the order says it came from', 'المصدر الذي يذكره الطلب', 'business', [ToldSources::STORE_ORDERS => self::plain("nullif(lower(btrim(f.came_source)), '')")]),
            self::one('came_by', 'How the order says it came', 'الوسيلة التي يذكرها الطلب', 'business', [ToldSources::STORE_ORDERS => self::plain("nullif(lower(btrim(f.came_medium)), '')")]),
            self::one('listing', 'Article in the store', 'الصنف في المتجر', 'catalogue', [
                ToldSources::STORE_LINES => ['key' => "case when coalesce(f.product_key, f.sku) is not null then f.connect_source_id || ':' || coalesce(f.product_key, f.sku) end", 'label' => 'coalesce(f.name, f.sku, f.product_key)'],
                ToldSources::STORE_SOLD => ['key' => "case when coalesce(f.product_key, f.sku) is not null then f.connect_source_id || ':' || coalesce(f.product_key, f.sku) end", 'label' => 'coalesce(f.name, f.sku, f.product_key)'],
                ToldSources::STOCK => ['key' => "case when coalesce(f.product_key, f.sku) is not null then f.connect_source_id || ':' || coalesce(f.product_key, f.sku) end", 'label' => 'coalesce(f.sku, f.product_key)'],
            ]),
            self::one('article', 'Article in all stores', 'الصنف في كل المتاجر', 'catalogue', self::linked()['article'] ?? []),
            self::one('cost_known', 'Cost of the goods', 'تكلفة البضاعة', 'status', [ToldSources::STORE_LEFT => self::plain("case when f.costed then 'known' else 'not_known' end")], [
                'known' => ['Known', 'معروفة'], 'not_known' => ['Not known', 'غير معروفة'],
            ]),
            self::one('coupon', 'Code or offer', 'الرمز أو العرض', 'sales', [ToldSources::STORE_ORDERS => self::plain('f.coupon'), ToldSources::STORE_LINES => self::plain('h.coupon'), ToldSources::STORE_LEFT => self::plain('h.coupon'), ToldSources::STORE_SOLD => self::plain('h.coupon')]),
            self::one('store_category', 'Category in the store', 'الفئة في المتجر', 'catalogue', [ToldSources::STORE_LINES => self::plain('f.category'), ToldSources::STORE_SOLD => self::plain('f.category')]),
            self::one('payment_method', 'Way of paying', 'طريقة الدفع', 'finance', [
                ToldSources::STORE_ORDERS => self::plain('f.pay_way'), ToldSources::STORE_LINES => self::plain('h.pay_way'), ToldSources::STORE_SOLD => self::plain('h.pay_way'), ToldSources::STORE_LEFT => self::plain('h.pay_way'), ToldSources::CHARGES => self::plain('f.way'),
            ], [
                'card' => ['Card', 'بطاقة'], 'cod' => ['Cash at the door', 'نقداً عند التسليم'], 'bank' => ['Bank transfer', 'تحويل بنكي'], 'wallet' => ['Wallet', 'محفظة إلكترونية'],
                'later' => ['Pay later', 'الدفع لاحقاً'], 'other' => ['Another way', 'طريقة أخرى'], 'unknown' => ['Not told', 'غير مذكورة'],
            ]),
            self::one('payment_failure', 'Why a payment failed', 'سبب فشل الدفع', 'finance', [ToldSources::CHARGES => self::plain('f.failure')]),
            self::one('told_payment', 'Payment, as the store says', 'السداد كما يذكره المتجر', 'status', [ToldSources::STORE_ORDERS => self::plain('f.payment_state')], [
                'unpaid' => ['Not paid', 'غير مدفوع'], 'authorised' => ['Held and not taken', 'محجوز ولم يُسحب'], 'paid' => ['Paid', 'مدفوع'], 'partly_paid' => ['Paid in part', 'مدفوع جزئياً'],
                'refunded' => ['Given back', 'أُعيد'], 'partly_refunded' => ['Given back in part', 'أُعيد جزئياً'], 'failed' => ['Failed', 'فشل'], 'unknown' => ['Not told', 'غير مذكور'],
            ]),
            self::one('told_state', 'State, as the source says', 'الحالة كما يذكرها المصدر', 'status', [
                ToldSources::STORE_ORDERS => self::plain('f.state'), ToldSources::STORE_LINES => self::plain('h.state'), ToldSources::STORE_SOLD => self::plain('h.state'), ToldSources::STORE_LEFT => self::plain('h.state'), ToldSources::STORE_RETURNS => self::plain('f.stage'),
                ToldSources::CHARGES => self::plain('f.state'), ToldSources::CHARGE_REFUNDS => self::plain('f.state'), ToldSources::DISPUTES => self::plain('f.state'),
                ToldSources::PAYOUTS => self::plain('f.state'), ToldSources::PARCELS => self::plain('f.state'), ToldSources::PARCEL_CASH => self::plain('f.state'),
                ToldSources::SUBSCRIPTIONS => self::plain('f.state'),
            ], [
                'placed' => ['Placed', 'مُقدَّم'], 'confirmed' => ['Confirmed', 'مؤكد'], 'processing' => ['Being prepared', 'قيد التجهيز'], 'shipped' => ['Shipped', 'شُحن'],
                'delivered' => ['Delivered', 'سُلّم'], 'completed' => ['Completed', 'مكتمل'], 'cancelled' => ['Cancelled', 'ملغى'], 'returned' => ['Returned', 'مرتجع'], 'failed' => ['Failed', 'فشل'],
                'asked' => ['Asked for', 'مطلوب'], 'approved' => ['Approved', 'معتمد'], 'received' => ['Received', 'مستلم'], 'refunded' => ['Given back', 'أُعيد'], 'refused' => ['Refused', 'مرفوض'],
                'authorised' => ['Held and not taken', 'محجوز ولم يُسحب'], 'captured' => ['Taken', 'مسحوب'], 'partly_captured' => ['Taken in part', 'مسحوب جزئياً'], 'voided' => ['Released', 'أُلغي حجزه'], 'expired' => ['Expired', 'منتهٍ'],
                'done' => ['Done', 'تم'], 'open' => ['Open', 'مفتوح'], 'in_review' => ['Being looked at', 'قيد المراجعة'], 'won' => ['Won', 'كُسب'], 'lost' => ['Lost', 'مفقود أو مخسور'], 'closed' => ['Closed', 'مغلق'],
                'planned' => ['Planned', 'مخطط'], 'on_the_way' => ['On its way', 'في الطريق'], 'paid' => ['Paid out, as the payer says', 'حُوّل كما يذكر الدافع'], 'held' => ['Held back', 'محجوز'],
                'made' => ['Made', 'أُنشئ'], 'picked_up' => ['Picked up', 'استلمته شركة التوصيل'], 'in_transit' => ['On the way', 'في الطريق'], 'out_for_delivery' => ['Out for delivery', 'خرج للتسليم'], 'returning' => ['Coming back', 'في طريق العودة'],
                'trial' => ['Trial', 'تجريبي'], 'active' => ['Active', 'نشط'], 'overdue' => ['Overdue', 'متأخر السداد'], 'paused' => ['Paused', 'موقوف'], 'ending' => ['Ending', 'ينتهي قريباً'], 'ended' => ['Ended', 'منتهٍ'],
                'unknown' => ['Not told', 'غير مذكورة'],
            ]),
            self::one('told_kind', 'Kind, as the source says', 'النوع كما يذكره المصدر', 'status', [
                ToldSources::STORE_RETURNS => self::plain('f.kind'), ToldSources::PAYOUT_ITEMS => self::plain('f.kind'), ToldSources::MOVEMENTS => self::plain('f.kind'), ToldSources::COST_LINES => self::plain('f.kind'), ToldSources::STOCK => self::plain('f.place_kind'),
            ], [
                'return' => ['Return', 'إرجاع'], 'refund' => ['Refund', 'مبلغ معاد'], 'cancellation' => ['Cancellation', 'إلغاء'], 'exchange' => ['Exchange', 'استبدال أو صرف عملة'],
                'charge' => ['Payment', 'دفعة'], 'dispute' => ['Dispute', 'اعتراض'], 'fee' => ['Fee', 'رسوم'], 'commission' => ['Commission', 'عمولة'], 'fulfilment' => ['Fulfilment', 'تجهيز وتنفيذ'], 'storage' => ['Storage', 'تخزين'],
                'shipping' => ['Shipping', 'توصيل'], 'advertising' => ['Advertising', 'إعلان'], 'reserve' => ['Held back', 'مبلغ محجوز'], 'release' => ['Released', 'مبلغ مُفرج عنه'], 'cod' => ['Cash at the door', 'نقد عند التسليم'],
                'tax' => ['Tax', 'ضريبة'], 'adjustment' => ['Adjustment', 'تسوية'], 'transfer' => ['Transfer', 'تحويل'], 'payout' => ['Payout', 'تحويل من مزوّد'], 'card' => ['Card', 'بطاقة'], 'interest' => ['Interest', 'فائدة'], 'cash' => ['Cash', 'نقد'],
                'usage' => ['By use', 'حسب الاستخدام'], 'fixed' => ['Fixed', 'ثابت'], 'credit' => ['Credit', 'رصيد دائن'], 'own' => ['Own place', 'مكان الشركة'], 'carrier' => ['With a carrier', 'لدى شركة توصيل'],
                'marketplace' => ['With a marketplace', 'لدى سوق إلكتروني'], 'shop' => ['In a shop', 'في متجر'], 'on_the_way' => ['On its way', 'في الطريق'], 'other' => ['Another kind', 'نوع آخر'], 'unknown' => ['Not told', 'غير مذكور'],
            ]),
            self::one('campaign', 'Campaign', 'الحملة', 'business', [ToldSources::AD_DAYS => $campaign('f'), ToldSources::AD_CLAIMS => $campaign('h')] + (self::linked()['campaign'] ?? [])),
            self::one('ad_set', 'Group of advertisements', 'المجموعة الإعلانية', 'business', [ToldSources::AD_DAYS => $set('f'), ToldSources::AD_CLAIMS => $set('h')]),
            self::one('advertisement', 'Advertisement', 'الإعلان', 'business', [ToldSources::AD_DAYS => $ad('f'), ToldSources::AD_CLAIMS => $ad('h')]),
            self::one('creative', 'Creative', 'المادة الإعلانية', 'business', [ToldSources::AD_DAYS => $creative('f'), ToldSources::AD_CLAIMS => $creative('h')]),
            self::one('carrier', 'Carrier', 'شركة التوصيل', 'operations', [ToldSources::PARCELS => self::plain('f.carrier'), ToldSources::PARCEL_CASH => self::plain('f.carrier')]),
            self::one('stock_place', 'Place of the stock', 'مكان المخزون', 'operations', [
                ToldSources::STOCK => ['key' => "f.connect_source_id || ':' || f.place_key", 'label' => 'coalesce(f.place_name, f.place_key)'],
            ]),
            self::one('service', 'Service', 'الخدمة', 'operations', [
                ToldSources::COST_LINES => self::plain('f.service'),
                ToldSources::SERVICE_CHECKS => ['key' => "f.connect_source_id || ':' || f.service_key", 'label' => 'coalesce(f.name, f.service_key)'],
            ]),
            self::one('project', 'Project at the source', 'المشروع لدى المصدر', 'operations', [
                ToldSources::COST_LINES => $project('f.project_key'), ToldSources::USAGE_DAYS => $project('f.project_key'), ToldSources::SERVICE_CHECKS => $project('f.project_key'), ToldSources::SUBSCRIPTIONS => $project('f.project_key'),
            ]),
            self::one('cost_category', 'What the cost is for', 'بند التكلفة', 'operations', [ToldSources::COST_LINES => self::plain('f.category')], [
                'compute' => ['Computing', 'حوسبة'], 'storage' => ['Storage', 'تخزين'], 'network' => ['Network', 'شبكة'], 'database' => ['Databases', 'قواعد بيانات'], 'ai' => ['AI', 'ذكاء اصطناعي'], 'tool' => ['Tools', 'أدوات'],
                'support' => ['Support', 'دعم'], 'platform' => ['Platform', 'منصة'], 'fulfilment' => ['Fulfilment', 'تجهيز وتنفيذ'], 'tax' => ['Tax', 'ضريبة'], 'credit' => ['Credit', 'رصيد دائن'], 'other' => ['Something else', 'بند آخر'],
            ]),
            self::one('usage_measure', 'What was used', 'ما استُخدم', 'operations', [ToldSources::USAGE_DAYS => self::plain('f.measure')]),
            self::one('plan', 'Plan at the source', 'الباقة لدى المصدر', 'business', [ToldSources::SUBSCRIPTIONS => self::named('f', 'plan_key', 'fabric_plans', 'dim_plan')]),
        ];
    }

    /**
     * @param  array<string, array<string, mixed>>  $expressions
     * @param  array<string, array{0: string, 1: string}>  $words
     */
    private static function one(string $id, string $en, string $ar, string $group, array $expressions, array $words = []): DimensionDefinition
    {
        return new DimensionDefinition(id: $id, label: $en, labelAr: $ar, group: $group, expressions: $expressions, valueLabels: array_map(static fn (array $said): array => ['en' => $said[0], 'ar' => $said[1]], $words));
    }

    /** @return array{key: string, label: string} */
    private static function plain(string $sql): array
    {
        return ['key' => $sql, 'label' => $sql];
    }

    /** @return array{key: string, label: string, joins: list<array{alias: string, sql: string}>} a thing of a source by the name the source gives it */
    private static function named(string $row, string $column, string $table, string $alias): array
    {
        return ['key' => "case when {$row}.{$column} is not null then f.connect_source_id || ':' || {$row}.{$column} end", 'label' => "coalesce({$alias}.name, {$row}.{$column})", 'joins' => [self::join($table, $alias, "{$row}.{$column}")]];
    }

    /** @return array{alias: string, sql: string} */
    private static function join(string $table, string $alias, string $key): array
    {
        return ['alias' => $alias, 'sql' => "left join {$table} as {$alias} on {$alias}.connect_source_id = f.connect_source_id and {$alias}.key = {$key} and {$alias}.gone_at is null"];
    }
}
