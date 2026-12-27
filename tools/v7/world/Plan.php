<?php

declare(strict_types=1);

namespace World;

/** What one company is before anything happens to it: where, since when, how large, and what it sells. */
final readonly class Plan
{
    /** What one dinar is in the currency a company sells in, so that a parcel costs about the same everywhere. */
    private const FOR_A_DINAR = ['KWD' => 1.0, 'AED' => 12.0, 'SAR' => 12.2, 'USD' => 3.25];

    /** Country => its cities, by how many people order from there. */
    private const HOME = [
        'KW' => ['Kuwait City' => 30, 'Hawalli' => 25, 'Salmiya' => 20, 'Farwaniya' => 15, 'Jahra' => 10],
        'AE' => ['Dubai' => 45, 'Abu Dhabi' => 30, 'Sharjah' => 25],
        'SA' => ['Riyadh' => 45, 'Jeddah' => 35, 'Dammam' => 20],
        'US' => ['Austin' => 40, 'Denver' => 30, 'Portland' => 30],
    ];

    /**
     * @param  int  $offset  seconds its clock is ahead of UTC
     * @param  int  $from  the first day and
     * @param  int  $until  the last one that is over, counted from 1970
     * @param  float  $ordersADay  of its own shop on an ordinary day
     * @param  float  $subscribersADay  new ones, where it sells a service; none where it does not
     * @param  list<array{sku: string, barcode: ?string, name: string, brand: string, category: string, price: int, cost: ?int, grams: int, keeps: ?int}>  $products
     * @param  list<array{id: int, at: int, goods: int, tax: int, total: int, customer: string, lines: list<array{sku: string, name: string, quantity: int, unit: int, total: int}>}>  $mirror  orders that stand in Odoo already and were placed in the shop
     * @param  bool  $trades  whether it has a marketplace, two carriers, imports and paying later beside its shop
     */
    public function __construct(
        public string $name,
        public string $seed,
        public string $currency,
        public string $country,
        public int $offset,
        public int $from,
        public int $until,
        public float $ordersADay,
        public float $subscribersADay,
        public array $products,
        public array $mirror = [],
        public bool $trades = true,
    ) {}

    /** The last moment anybody knows of. */
    public function end(): int
    {
        return ($this->until + 1) * 86400 - $this->offset - 1;
    }

    /** What so many dinars are here, in the smallest unit. */
    public function dinars(float $amount): int
    {
        return (int) round($amount * self::FOR_A_DINAR[$this->currency] * 10 ** Money::places($this->currency));
    }

    /** @return array<string, int> */
    public function cities(?string $country = null): array
    {
        return self::HOME[$country ?? $this->country];
    }

    /**
     * What there is to be read of it: who tells it, what kind of thing that is, in which currency.
     *
     * @return array<string, array{provider: string, kind: string, name: string, currency: string, tells: list<string>}>
     */
    public function sources(): array
    {
        $own = $this->currency;
        $all = [
            'shop' => ['invented_shop', 'store', 'Marsa Shop', $own, ['orders', 'returns', 'listings', 'promotions']],
            'pay' => ['invented_pay', 'payment_account', 'Tadfuq Pay', $own, ['charges', 'refunds', 'disputes', 'payouts']],
            'bank' => ['invented_bank', 'bank_account', 'Rimal Bank, main account', $own, ['movements', 'balances']],
            'search' => ['invented_ads', 'ad_account', 'Dalil Ads', $own, ['campaigns', 'creatives', 'ad_days']],
            'social' => ['invented_social', 'ad_account', 'Majlis Social', 'USD', ['campaigns', 'creatives', 'ad_days']],
            'web' => ['invented_analytics', 'web_property', 'Athar Analytics', $own, ['web_days', 'search_days']],
            'carrier' => ['invented_carrier', 'carrier', 'Qafila Express', $own, ['parcels', 'payouts']],
            'warehouse' => ['invented_warehouse', 'warehouse', 'Rafid Warehouse', $own, ['stock', 'defects']],
            'cloud' => ['invented_cloud', 'project', 'Sahab Cloud', 'USD', ['cost_lines', 'usage_days', 'resources']],
            'watch' => ['invented_watch', 'project', 'Yaqiz Monitoring', 'USD', ['service_checks', 'incidents']],
            'code' => ['invented_code', 'project', 'Mirsal Code', 'USD', ['work_items']],
        ];

        if ($this->trades) {
            $all += [
                'market' => ['invented_market', 'marketplace', 'Nakhla Marketplace', 'AED', ['orders', 'returns', 'payouts']],
                'later' => ['invented_later', 'payment_account', 'Taqseet Later', $own, ['charges', 'refunds', 'payouts']],
                'bank_two' => ['invented_bank', 'bank_account', 'Rimal Bank, dirham account', 'AED', ['movements', 'balances']],
                'carrier_two' => ['invented_courier', 'carrier', 'Sahra Cargo', $own, ['parcels']],
                'purchasing' => ['invented_imports', 'system', 'Mina Imports', $own, ['supplies', 'freights']],
                'desk' => ['invented_desk', 'system', 'Diwan Desk', $own, ['case_events']],
                'table' => ['file', 'table', 'Orders typed by hand', $own, ['orders']],
            ];
        }

        if ($this->subscribersADay > 0) {
            $all += [
                'billing' => ['invented_billing', 'project', 'Ishtirak Billing', $own, ['plans', 'subscriptions', 'bills']],
                'apps' => ['invented_apps', 'app', 'Dawam in the app store', $own, ['usage_days']],
            ];
        }

        return array_map(static fn (array $one): array => ['provider' => $one[0], 'kind' => $one[1], 'name' => $one[2].' example', 'currency' => $one[3], 'tells' => $one[4]], $all);
    }
}
