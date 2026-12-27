<?php

declare(strict_types=1);

namespace App\Domain\Fabric\Datasets;

use App\Domain\Access\Permissions as P;

/**
 * What a source can tell, one definition for whoever brings facts in and whoever reads them.
 *
 * In words: `docs/v7/data/DATASETS.md`. A new dataset is a definition here, a table and a model, and nothing else.
 */
final class Datasets
{
    /**
     * What lasts until something ends it: the field of its state, the states in which it is not over, and what says when it was.
     * An order is not among them. A shop that never closes its orders would have every customer kept without an end.
     */
    private const GOES_ON = [
        'returns' => ['stage', ['asked', 'approved', 'received'], ['closed_at']],
        'promotions' => ['state', ['planned', 'running'], ['ends_at']],
        'disputes' => ['state', ['open', 'in_review'], ['closed_at']],
        'payouts' => ['state', ['planned', 'on_the_way', 'held'], ['arrived_on']],
        'parcels' => ['state', ['made', 'picked_up', 'in_transit', 'out_for_delivery', 'returning'], ['closed_at', 'delivered_at']],
        'supplies' => ['state', ['asked', 'ordered', 'partly_received'], ['received_on']],
        'freights' => ['state', ['planned', 'on_the_way', 'arrived', 'cleared'], ['received_on']],
        'subscriptions' => ['state', ['trial', 'active', 'overdue', 'paused', 'ending'], ['ended_at']],
        'bills' => ['state', ['draft', 'open'], ['paid_at']],
        'incidents' => ['state', ['open', 'watched'], ['closed_at']],
        'work_items' => ['state', ['open'], ['closed_at', 'merged_at']],
    ];

    /** @var array<string, Dataset>|null */
    private static ?array $all = null;

    /** @return array<string, Dataset> by key */
    public static function all(): array
    {
        return self::$all ??= array_merge(self::selling(), self::beingPaid(), self::atTheBank(), self::inTheBooks(), self::onTheWay(), self::beingFound(), self::subscribersAndSystems());
    }

    public static function get(string $key): Dataset
    {
        return self::all()[$key] ?? throw new UnknownDataset($key);
    }

    /** What belongs to another one and goes in with it: a line, an event, a cost. */
    public static function part(string $key): Dataset
    {
        return array_merge(...array_values(array_map(static fn (Dataset $set): array => $set->children, self::all())))[$key] ?? throw new UnknownDataset($key);
    }

    /** @return array<string, Dataset> */
    private static function selling(): array
    {
        return self::sets(P::ENTERPRISE_VIEW_COMMERCE, [
            'orders' => ['placed_at', [
                'number' => 'text', 'placed_at' => 'moment!',
                'state' => 'one_of!:placed,confirmed,processing,shipped,delivered,completed,cancelled,returned,failed,unknown', 'said_state' => 'code',
                'payment_state' => 'one_of:unpaid,authorised,paid,partly_paid,refunded,partly_refunded,failed,unknown',
                'pay_way' => 'one_of:card,cod,bank,wallet,later,other,unknown', 'currency' => 'currency!', 'goods' => 'money', 'reduction' => 'money', 'shipping' => 'money',
                'other_charges' => 'money', 'tax' => 'money', 'total' => 'money!', 'is_tax_inside' => 'flag', 'coupon' => 'code', 'channel' => 'code', 'country' => 'country', 'city' => 'text',
                'customer' => 'person', 'is_first_order' => 'flag', 'came_source' => 'code', 'came_medium' => 'code', 'came_campaign' => 'text', 'is_test' => 'flag',
                'confirmed_at' => 'moment', 'shipped_at' => 'moment', 'delivered_at' => 'moment', 'cancelled_at' => 'moment', 'cancel_reason' => 'text', 'refs' => 'map',
            ], ['order_lines' => [
                'product_key' => 'key', 'variant_key' => 'key', 'sku' => 'text', 'barcode' => 'code', 'name' => 'text', 'quantity' => 'quantity!', 'unit_price' => 'money', 'reduction' => 'money',
                'tax' => 'money', 'total' => 'money', 'cost' => 'money', 'returned_quantity' => 'quantity', 'is_gift' => 'flag', 'category' => 'text',
            ]]],
            'returns' => ['made_at', [
                'order_key' => 'key!', 'kind' => 'one_of!:return,refund,cancellation,exchange', 'stage' => 'one_of!:asked,approved,received,refunded,refused,unknown', 'reason' => 'text',
                'currency' => 'currency', 'amount' => 'money', 'shipping_back' => 'money', 'fee' => 'money', 'is_restocked' => 'flag', 'made_at' => 'moment!', 'closed_at' => 'moment',
            ], ['return_lines' => ['line_key' => 'key', 'sku' => 'text', 'quantity' => 'quantity', 'amount' => 'money', 'condition' => 'one_of:sellable,damaged,unknown']]],
            'listings' => ['seen_at', [
                'product_key' => 'key!', 'variant_key' => 'key', 'sku' => 'text', 'barcode' => 'code', 'name' => 'text', 'brand' => 'text', 'category' => 'text',
                'state' => 'one_of!:live,draft,hidden,ended,unknown', 'price' => 'money', 'was_price' => 'money', 'currency' => 'currency', 'is_tax_inside' => 'flag', 'stock' => 'quantity',
                'weight_grams' => 'integer', 'has_picture' => 'flag', 'has_words' => 'flag', 'place' => 'code',
            ]],
            'promotions' => ['starts_at', [
                'code' => 'code', 'name' => 'text', 'kind' => 'one_of!:percent,amount,free_shipping,bundle,gift,other', 'value' => 'decimal', 'currency' => 'currency', 'starts_at' => 'moment',
                'ends_at' => 'moment', 'least_spend' => 'money', 'used' => 'integer', 'limit' => 'integer', 'state' => 'one_of:planned,running,ended,off,unknown', 'is_platform_paid' => 'flag',
            ]],
        ]);
    }

    /** @return array<string, Dataset> */
    private static function beingPaid(): array
    {
        return self::sets(P::ENTERPRISE_VIEW_TREASURY, [
            'charges' => ['made_at', [
                'state' => 'one_of!:authorised,captured,partly_captured,failed,voided,expired,unknown', 'said_state' => 'code', 'way' => 'one_of:card,wallet,later,bank,cod,other,unknown', 'scheme' => 'code',
                'amount' => 'money!', 'captured' => 'money', 'refunded' => 'money', 'currency' => 'currency!', 'fee' => 'money', 'fee_tax' => 'money', 'net' => 'money', 'failure' => 'code',
                'order_key' => 'key', 'order_number' => 'text', 'invoice_number' => 'text', 'customer' => 'person', 'made_at' => 'moment!', 'captured_at' => 'moment', 'expected_on' => 'day',
                'payout_key' => 'key', 'paid_currency' => 'currency', 'paid_amount' => 'money', 'rate' => 'rate', 'is_test' => 'flag',
            ]],
            'refunds' => ['made_at', [
                'charge_key' => 'key', 'order_key' => 'key', 'amount' => 'money!', 'currency' => 'currency!', 'state' => 'one_of!:asked,done,failed,unknown', 'reason' => 'text', 'fee_back' => 'money', 'made_at' => 'moment!',
            ]],
            'disputes' => ['opened_at', [
                'charge_key' => 'key', 'order_key' => 'key', 'amount' => 'money!', 'currency' => 'currency!', 'fee' => 'money', 'reason' => 'text', 'state' => 'one_of!:open,in_review,won,lost,closed,unknown',
                'opened_at' => 'moment!', 'answer_by' => 'moment', 'closed_at' => 'moment', 'recovered' => 'money',
            ]],
            'payouts' => ['made_on', [
                'state' => 'one_of!:planned,on_the_way,paid,failed,held,cancelled,unknown', 'said_state' => 'code', 'made_on' => 'day!', 'expected_on' => 'day', 'arrived_on' => 'day', 'amount' => 'money!', 'currency' => 'currency!',
                'gross' => 'money', 'fees' => 'money', 'refunds' => 'money', 'held_back' => 'money', 'released' => 'money', 'other' => 'money', 'covers_from' => 'day', 'covers_to' => 'day', 'reference' => 'text', 'account_hint' => 'code',
            ], ['payout_items' => [
                'kind' => 'one_of!:charge,refund,dispute,fee,commission,fulfilment,storage,shipping,advertising,reserve,release,cod,tax,adjustment,other', 'for_kind' => 'one_of:charge,order,parcel,refund,dispute,other',
                'for_key' => 'key', 'order_number' => 'text', 'amount' => 'money!', 'fee' => 'money', 'net' => 'money', 'currency' => 'currency!', 'on_day' => 'day',
            ]]],
        ]);
    }

    /** @return array<string, Dataset> */
    private static function atTheBank(): array
    {
        return self::sets(P::ENTERPRISE_VIEW_TREASURY, [
            'balances' => ['at', ['at' => 'moment!', 'kind' => 'one_of!:booked,available,pending,reserved,restricted,credit_line', 'amount' => 'money!', 'currency' => 'currency!']],
            'movements' => ['booked_on', [
                'state' => 'one_of!:pending,booked,reversed', 'booked_on' => 'day!', 'value_on' => 'day', 'amount' => 'money!', 'currency' => 'currency!',
                'kind' => 'one_of!:transfer,payout,card,fee,interest,exchange,cash,tax,other,unknown', 'reference' => 'text', 'about' => 'private', 'other_side' => 'person',
                'other_side_kind' => 'one_of:company,person,bank,authority,unknown', 'original_amount' => 'money', 'original_currency' => 'currency', 'rate' => 'rate', 'fee' => 'money', 'balance_after' => 'money', 'reverses_key' => 'key',
            ]],
        ]);
    }

    /** The accounts of a company as another program keeps them. Figures to manage by, which no return and no law-grade book is made of. @return array<string, Dataset> */
    private static function inTheBooks(): array
    {
        $kinds = 'one_of:asset,liability,equity,income,expense,unknown';

        return self::sets(P::ENTERPRISE_VIEW_TREASURY, [
            'ledger_balances' => ['on_day', ['on_day' => 'day!', 'account_code' => 'key!', 'account_name' => 'text', 'account_kind' => $kinds, 'debit' => 'money', 'credit' => 'money', 'currency' => 'currency!']],
            'ledger_entries' => ['on_day', ['on_day' => 'day!', 'number' => 'key', 'about' => 'private', 'state' => 'one_of!:posted,draft,void', 'currency' => 'currency'], [
                'ledger_lines' => ['account_code' => 'key!', 'account_name' => 'text', 'account_kind' => $kinds, 'debit' => 'money', 'credit' => 'money', 'currency' => 'currency'],
            ]],
        ]);
    }

    /** @return array<string, Dataset> */
    private static function onTheWay(): array
    {
        return self::sets(P::ENTERPRISE_VIEW_SUPPLY, [
            'parcels' => ['made_at', [
                'order_key' => 'key', 'order_number' => 'text', 'carrier' => 'code', 'service' => 'code', 'direction' => 'one_of!:out,back',
                'state' => 'one_of!:made,picked_up,in_transit,out_for_delivery,delivered,failed,returning,returned,lost,cancelled,unknown', 'said_state' => 'code', 'made_at' => 'moment!', 'picked_at' => 'moment', 'promised_on' => 'day',
                'first_try_at' => 'moment', 'delivered_at' => 'moment', 'closed_at' => 'moment', 'tries' => 'integer', 'failure' => 'text', 'from_country' => 'country', 'from_city' => 'text', 'country' => 'country', 'city' => 'text', 'zone' => 'code',
                'weight_grams' => 'integer', 'charged_grams' => 'integer', 'pieces' => 'integer', 'price' => 'money', 'currency' => 'currency', 'price_parts' => 'map', 'cod_amount' => 'money', 'cod_currency' => 'currency',
                'cod_collected_at' => 'moment', 'cod_payout_key' => 'key', 'return_of' => 'key',
            ], ['parcel_events' => ['at' => 'moment!', 'state' => 'one_of:made,picked_up,in_transit,out_for_delivery,delivered,failed,returning,returned,lost,cancelled,unknown', 'code' => 'code', 'country' => 'country', 'city' => 'text']]],
            'stock' => ['on_day', [
                'on_day' => 'day!', 'place_key' => 'key!', 'place_name' => 'text', 'place_kind' => 'one_of:own,carrier,marketplace,shop,on_the_way,unknown', 'product_key' => 'key', 'sku' => 'text', 'barcode' => 'code', 'lot' => 'text',
                'expires_on' => 'day', 'unit' => 'code', 'on_hand' => 'quantity', 'free' => 'quantity', 'reserved' => 'quantity', 'damaged' => 'quantity', 'coming' => 'quantity', 'unit_value' => 'money', 'currency' => 'currency',
            ]],
            'supplies' => ['ordered_on', [
                'number' => 'text', 'supplier_key' => 'key', 'supplier_name' => 'text', 'state' => 'one_of!:asked,ordered,partly_received,received,cancelled,unknown', 'ordered_on' => 'day!', 'promised_on' => 'day', 'received_on' => 'day',
                'currency' => 'currency', 'total' => 'money', 'terms_days' => 'integer',
            ], ['supply_lines' => ['sku' => 'text', 'name' => 'text', 'quantity' => 'quantity!', 'received' => 'quantity', 'refused' => 'quantity', 'unit_price' => 'money', 'total' => 'money']]],
            'freights' => ['booked_on', [
                'mode' => 'one_of!:air,sea,road,courier,unknown', 'carrier' => 'text', 'origin' => 'text', 'destination' => 'text', 'incoterm' => 'code', 'state' => 'one_of!:planned,on_the_way,arrived,cleared,received,cancelled,unknown',
                'booked_on' => 'day!', 'expected_out' => 'day', 'left_on' => 'day', 'expected_in' => 'day', 'arrived_on' => 'day', 'cleared_on' => 'day', 'received_on' => 'day', 'weight_kg' => 'quantity', 'volume_m3' => 'quantity', 'declaration' => 'code',
            ], [
                'freight_lines' => ['supply_key' => 'key', 'purchase_number' => 'text', 'sku' => 'text', 'quantity' => 'quantity!', 'received' => 'quantity', 'unit_price' => 'money', 'currency' => 'currency', 'weight_kg' => 'quantity', 'volume_m3' => 'quantity'],
                'freight_costs' => ['kind' => 'one_of!:freight,insurance,duty,clearance,handling,inland,storage,inspection,tax,other', 'amount' => 'money!', 'currency' => 'currency!', 'is_recoverable' => 'flag', 'is_in_stock_value' => 'flag', 'by' => 'one_of:quantity,value,weight,volume,named'],
            ]],
            'defects' => ['on_day', [
                'on_day' => 'day!', 'sku' => 'text', 'lot' => 'text', 'supplier_key' => 'key', 'kind' => 'one_of!:damaged,faulty,wrong,expired,short', 'stage' => 'one_of!:inbound,storage,delivery,customer', 'quantity' => 'quantity!',
                'amount' => 'money', 'currency' => 'currency', 'claim_state' => 'one_of:none,open,accepted,refused,paid',
            ]],
        ]);
    }

    /** @return array<string, Dataset> */
    private static function beingFound(): array
    {
        return self::sets(P::ENTERPRISE_VIEW_MARKETING, [
            'campaigns' => ['seen_at', [
                'level' => 'one_of!:campaign,set,ad', 'parent_key' => 'key', 'campaign_key' => 'key', 'name' => 'text', 'state' => 'one_of!:on,paused,ended,draft,refused,unknown', 'said_state' => 'code', 'purpose' => 'code',
                'kind' => 'one_of:search,social,shopping,app,display,video,email,affiliate,other', 'starts_on' => 'day', 'ends_on' => 'day', 'budget_day' => 'money', 'budget_all' => 'money', 'currency' => 'currency', 'bidding' => 'code',
                'learning' => 'one_of:learning,done,limited,unknown', 'creative_key' => 'key', 'countries' => 'list', 'audience' => 'one_of:new,returning,broad,list,unknown',
            ]],
            'creatives' => ['seen_at', [
                'campaign_key' => 'key', 'ad_key' => 'key', 'format' => 'one_of!:image,video,carousel,words,collection,other', 'language' => 'code', 'seconds' => 'integer', 'headline' => 'text', 'landing_path' => 'text',
            ]],
            'ad_days' => ['on_day', [
                'on_day' => 'day!', 'campaign_key' => 'key!', 'set_key' => 'key', 'ad_key' => 'key', 'country' => 'country', 'placement' => 'code', 'device' => 'code', 'currency' => 'currency!', 'spend' => 'money', 'shown' => 'integer',
                'clicks' => 'integer', 'link_clicks' => 'integer', 'reached' => 'integer', 'views' => 'integer', 'is_final' => 'flag',
            ], ['ad_claims' => ['action' => 'one_of!:purchase,lead,cart,checkout,install,signup,other', 'window' => 'code', 'model' => 'code', 'number' => 'decimal', 'value' => 'money', 'currency' => 'currency', 'is_counted' => 'flag']]],
            'web_days' => ['on_day', [
                'on_day' => 'day!', 'source' => 'code', 'medium' => 'code', 'campaign' => 'text', 'channel' => 'code', 'country' => 'country', 'device' => 'code', 'visits' => 'integer', 'people' => 'integer', 'new_people' => 'integer',
                'product_views' => 'integer', 'carts' => 'integer', 'checkouts' => 'integer', 'purchases' => 'integer', 'value' => 'money', 'currency' => 'currency', 'is_sampled' => 'flag',
            ]],
            'search_days' => ['on_day', ['on_day' => 'day!', 'page' => 'text', 'query' => 'text', 'country' => 'country', 'device' => 'code', 'shown' => 'integer', 'clicks' => 'integer', 'position' => 'decimal']],
        ]);
    }

    /** @return array<string, Dataset> */
    private static function subscribersAndSystems(): array
    {
        return self::sets(P::ENTERPRISE_VIEW_TECHNOLOGY, [
            'subscriptions' => ['started_at', [
                'customer' => 'person', 'plan_key' => 'key', 'state' => 'one_of!:trial,active,overdue,paused,ending,ended,unknown', 'said_state' => 'code', 'started_at' => 'moment!', 'trial_ends_at' => 'moment', 'from_at' => 'moment', 'to_at' => 'moment',
                'ends_at' => 'moment', 'ended_at' => 'moment', 'end_reason' => 'text', 'seats' => 'integer', 'price' => 'money', 'currency' => 'currency', 'every' => 'one_of:day,week,month,year', 'every_count' => 'integer', 'reduction' => 'money',
                'reduction_ends_at' => 'moment', 'is_tax_inside' => 'flag', 'project_key' => 'key',
            ]],
            'plans' => ['seen_at', ['name' => 'text!', 'project_key' => 'key', 'price' => 'money', 'currency' => 'currency', 'every' => 'one_of:day,week,month,year', 'every_count' => 'integer', 'state' => 'one_of:on,off,unknown', 'limits' => 'map']],
            'bills' => ['issued_at', [
                'subscription_key' => 'key', 'customer' => 'person', 'number' => 'text', 'state' => 'one_of!:draft,open,paid,written_off,void,unknown', 'issued_at' => 'moment!', 'due_on' => 'day', 'paid_at' => 'moment', 'total' => 'money!', 'tax' => 'money',
                'paid' => 'money', 'currency' => 'currency!', 'from_day' => 'day', 'to_day' => 'day', 'credit' => 'money',
            ]],
            'cost_lines' => ['on_day', [
                'on_day' => 'day!', 'to_day' => 'day', 'service' => 'text!', 'project_key' => 'key', 'resource_key' => 'key', 'category' => 'one_of!:compute,storage,network,database,ai,tool,support,platform,fulfilment,tax,credit,other', 'region' => 'code',
                'used' => 'decimal', 'unit' => 'code', 'amount' => 'money!', 'currency' => 'currency!', 'tags' => 'map', 'kind' => 'one_of!:usage,fixed,credit,tax,refund', 'is_estimate' => 'flag', 'bill' => 'text',
            ]],
            'usage_days' => ['on_day', [
                'on_day' => 'day!', 'measure' => 'code!', 'value' => 'decimal!', 'unit' => 'code', 'limit' => 'decimal', 'project_key' => 'key', 'resource_key' => 'key', 'plan_key' => 'key', 'model' => 'code', 'platform' => 'code', 'country' => 'country',
            ]],
            'service_checks' => ['on_day', [
                'on_day' => 'day!', 'service_key' => 'key!', 'name' => 'text', 'project_key' => 'key', 'watched_seconds' => 'integer', 'up_seconds' => 'integer', 'down_seconds' => 'integer', 'checks' => 'integer', 'failed' => 'integer', 'p50_ms' => 'integer',
                'p95_ms' => 'integer', 'errors' => 'integer', 'calls' => 'integer',
            ]],
            'incidents' => ['opened_at', [
                'service_key' => 'key', 'project_key' => 'key', 'kind' => 'one_of!:outage,errors,slow,security,dependency,other', 'severity' => 'one_of!:low,medium,high,critical,unknown', 'state' => 'one_of!:open,watched,closed,unknown', 'opened_at' => 'moment!',
                'closed_at' => 'moment', 'count' => 'integer', 'code' => 'code',
            ]],
            'resources' => ['seen_at', [
                'kind' => 'one_of!:server,database,volume,bucket,network,domain,certificate,licence,seat_plan,app,repository,other', 'name' => 'text!', 'project_key' => 'key', 'region' => 'code', 'state' => 'one_of:on,off,ending,ended,unknown', 'cpu' => 'decimal',
                'memory_mb' => 'integer', 'disk_gb' => 'integer', 'seats' => 'integer', 'seats_used' => 'integer', 'price_month' => 'money', 'currency' => 'currency', 'made_at' => 'moment', 'renews_on' => 'day', 'ends_on' => 'day', 'tags' => 'map',
            ]],
            'work_items' => ['made_at', [
                'project_key' => 'key!', 'kind' => 'one_of!:milestone,issue,change,run,release,commits', 'number' => 'text', 'title' => 'text', 'parent_key' => 'key', 'state' => 'one_of!:open,merged,closed,passed,failed,published,cancelled,unknown', 'labels' => 'list',
                'made_at' => 'moment!', 'due_on' => 'day', 'merged_at' => 'moment', 'closed_at' => 'moment', 'count' => 'integer', 'version' => 'text', 'is_prerelease' => 'flag',
            ]],
        ]) + self::sets(P::ENTERPRISE_VIEW_OPERATIONS, [
            'case_events' => ['at', ['process' => 'code!', 'case_key' => 'key!', 'activity' => 'code!', 'at' => 'moment!', 'zone' => 'text', 'team' => 'code', 'cost' => 'money', 'currency' => 'currency', 'outcome' => 'code', 'is_end' => 'flag']],
        ]);
    }

    /**
     * @param  array<string, array{0: string, 1: array<string, string>, 2?: array<string, array<string, string>>}>  $told
     * @return array<string, Dataset>
     */
    private static function sets(string $permission, array $told): array
    {
        $sets = [];

        foreach ($told as $key => $one) {
            $sets[$key] = Dataset::of($key, $permission, $one[0], $one[1], $one[2] ?? [], isset(self::GOES_ON[$key]) ? new GoesOn(...self::GOES_ON[$key]) : null);
        }

        return $sets;
    }
}
