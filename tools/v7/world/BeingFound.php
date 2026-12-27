<?php

declare(strict_types=1);

namespace World;

/** Campaigns, what they cost each day, what the platforms claim for them, and who came to look. */
trait BeingFound
{
    /** Account, name, kind, purpose, for whom, share of the money of a day in hundredths, how often an order comes of it, cost of a click in dinars, clicks of a thousand shown. */
    private const CAMPAIGNS = [
        's-brand' => ['search', 'Brand words', 'search', 'sales', 'broad', 8, 9, 0.045, 78],
        's-shop' => ['search', 'Shopping, all articles', 'shopping', 'sales', 'broad', 28, 16, 0.085, 21],
        's-one' => ['search', 'Shopping, one article', 'shopping', 'sales', 'broad', 12, 5, 0.09, 19],
        'm-new' => ['social', 'New people', 'social', 'sales', 'new', 26, 14, 0.07, 12],
        'm-back' => ['social', 'Those who looked already', 'social', 'sales', 'returning', 12, 8, 0.06, 17],
        'm-film' => ['social', 'Short films', 'video', 'awareness', 'broad', 8, 3, 0.035, 9],
        'm-white' => ['social', 'White Friday', 'social', 'sales', 'broad', 34, 12, 0.095, 16],
    ];

    /** Word of the source, of the way, and how often it brings an order beside the campaigns. */
    private const WITHOUT_ONE = ['organic' => ['google', 'organic', 17], 'direct' => ['direct', 'none', 15], 'letter' => ['newsletter', 'email', 6]];

    /** Days after which the social platform still counts an order for a click. */
    private const LOOKS_BACK = 3;

    /** What an account claims: campaign, day, ad => number and value in its currency. @var array<string, array<int, array<int, array{0: int, 1: int}>>> */
    private array $claims = [];

    /** @var array<string, int> money of an ordinary day, in the currency of the account */
    private array $budgets = [];

    /** @var array<string, int> orders of today by where they came from */
    private array $cameToday = [];

    /** @var array<string, int> sums a story is told with */
    private array $counts = [];

    private function beginToAdvertise(): void
    {
        foreach (self::CAMPAIGNS as $key => [$account, , , , , $share]) {
            // Seven of a hundred of what is sold.
            $money = Money::share($this->aDay, 7 * $share);
            $money = $account === 'social' ? $this->inDollars($money) : $money;
            $whole = 10 ** Money::places($this->sources[$account]['currency']);
            $this->budgets[$key] = max(3, intdiv($money, $whole)) * $whole;
            $this->isBooked($key, $this->plan->from) && $this->tellACampaign($key, $this->moment($this->plan->from, 6));
        }
    }

    private function inDollars(int $amount): int
    {
        return Money::turned($amount, intdiv(1_000_000_000_000, $this->rate('USD', $this->plan->from)), $this->plan->currency, 'USD');
    }

    /** Whether a campaign runs on a day at all. */
    private function isBooked(string $key, int $day): bool
    {
        return $key !== 'm-white' || Calendar::season($day)[1] === 'white_friday';
    }

    private function budget(string $key, int $day): int
    {
        return $this->budgets[$key] * ($key === 'm-new' && $this->plan->trades && $day >= $this->ago(Stories::BUDGET_DOUBLED) ? 2 : 1);
    }

    private function tellACampaign(string $key, int $at, string $state = 'on'): void
    {
        [$account, $name, $kind, $purpose, $audience] = self::CAMPAIGNS[$key];
        $day = $this->dayOf($at);
        $all = ['name' => $name, 'state' => $state, 'said_state' => $state === 'on' ? 'active' : 'ended', 'purpose' => $purpose, 'kind' => $kind, 'currency' => $this->sources[$account]['currency'], 'countries' => [$this->plan->country], 'audience' => $audience];
        $isLearning = $key === 'm-new' && $day - $this->ago(Stories::BUDGET_DOUBLED) >= 0 && $day - $this->ago(Stories::BUDGET_DOUBLED) < 7;
        $this->tell($account, 'campaigns', $key, $at, ['level' => 'campaign', 'budget_day' => Money::told($this->budget($key, $day), $this->sources[$account]['currency']), 'bidding' => 'most_value', 'learning' => $isLearning ? 'learning' : 'done', 'starts_on' => Calendar::told($day)] + $all);
        $this->tell($account, 'campaigns', $key.'-set', $at, ['level' => 'set', 'parent_key' => $key, 'campaign_key' => $key] + $all);

        foreach ([1, 2] as $ad) {
            $creative = "{$key}-art-{$ad}";
            $this->tell($account, 'campaigns', "{$key}-ad-{$ad}", $at, ['level' => 'ad', 'parent_key' => $key.'-set', 'campaign_key' => $key, 'creative_key' => $creative, 'name' => $name.' '.$ad] + $all);
            $this->tell($account, 'creatives', $creative, $at, [
                'campaign_key' => $key, 'ad_key' => "{$key}-ad-{$ad}", 'format' => $account === 'search' ? 'words' : ($kind === 'video' ? 'video' : ($ad === 1 ? 'image' : 'carousel')), 'language' => $ad === 1 ? 'ar' : 'en', 'seconds' => $kind === 'video' ? 15 * $ad : null,
                'headline' => ['Care that arrives tomorrow', 'Everything for home'][$ad - 1], 'landing_path' => $key === 's-one' ? '/products/'.($this->plan->trades ? $this->stories->article('empty_shelf') + 1 : 1) : '/',
            ]);
        }
    }

    /**
     * Where an order came from, as the shop says it. Each platform counts it by its own rule besides: whoever saw or
     * pressed something of it counts, whatever brought the order in the end.
     *
     * @return array<string, ?string>
     */
    private function cameFrom(Chance $chance, int $day, string $channel, bool $isPaid, int $total): array
    {
        $isFirst = $this->number === 1001;

        if ($channel === 'wholesale' && ! $isFirst) {
            return ['came_source' => null, 'came_medium' => null, 'came_campaign' => null];
        }

        $weights = array_map(static fn (array $one): int => $one[2], self::WITHOUT_ONE);

        foreach (self::CAMPAIGNS as $key => $one) {
            $weights += $this->isBooked($key, $day) ? [$key => $one[6]] : [];
        }

        $by = $isFirst ? 's-shop' : $chance->one($weights);
        $account = self::CAMPAIGNS[$by][0] ?? null;

        if ($isPaid) {
            $this->cameToday[$by] = ($this->cameToday[$by] ?? 0) + 1;
            $search = $account === 'search' ? $by : ($chance->hits(3_000) ? 's-brand' : null);
            $social = $account === 'social' ? $by : ($isFirst || $chance->hits(5_500) ? 'm-back' : null);
            $search === null || $this->isClaimed($search, $day, $total);
            $social === null || $this->isClaimed($social, max($this->plan->from, $day - ($isFirst ? 0 : $chance->between(0, self::LOOKS_BACK))), $this->plan->currency === 'USD' ? $total : $this->inDollars($total));
        }

        return $account === null
            ? ['came_source' => self::WITHOUT_ONE[$by][0], 'came_medium' => self::WITHOUT_ONE[$by][1], 'came_campaign' => null]
            : ['came_source' => $account === 'search' ? 'dalil' : 'majlis', 'came_medium' => $account === 'search' ? 'cpc' : 'paid_social', 'came_campaign' => self::CAMPAIGNS[$by][1]];
    }

    private function isClaimed(string $campaign, int $day, int $value): void
    {
        $ad = $this->number % 5 < 3 ? 1 : 2;
        $this->claims[$campaign][$day][$ad] ??= [0, 0];
        $this->claims[$campaign][$day][$ad][0]++;
        $this->claims[$campaign][$day][$ad][1] += $value;
    }

    private function advertise(int $day): void
    {
        foreach (array_keys(self::CAMPAIGNS) as $key) {
            $isOn = $this->isBooked($key, $day);
            $was = $day > $this->plan->from && $this->isBooked($key, $day - 1);

            if ($isOn !== $was && $day > $this->plan->from) {
                $this->tellACampaign($key, $this->moment($day, 6), $isOn ? 'on' : 'ended');
            } elseif ($key === 'm-new' && $this->plan->trades && in_array($day, [$this->ago(Stories::BUDGET_DOUBLED), $this->ago(Stories::BUDGET_DOUBLED) + 7], true)) {
                $this->tellACampaign($key, $this->moment($day, 6));
            }

            self::CAMPAIGNS[$key][0] === 'search' ? $this->tellADay($key, $day) : ($day - self::LOOKS_BACK >= $this->plan->from && $this->tellADay($key, $day - self::LOOKS_BACK));
        }

        $this->lookAround($day);
        $this->cameToday = [];

        if (gmdate('j', $day * 86400) === '3') {
            $month = gmdate('Y-m', Calendar::month($day, -1) * 86400);
            $this->books('bank', $day, -($this->counts['spend.search.'.$month] ?? 0), 'card', 'DALIL '.$month, 'Dalil Ads example', 'company');
            ($this->counts['spend.social.'.$month] ?? 0) > 0 && $this->paysInDollars($day, $this->counts['spend.social.'.$month], 'MAJLIS '.$month, 'Majlis Social example');
        }
    }

    private function tellADay(string $key, int $day): void
    {
        $claimed = $this->claims[$key][$day] ?? [];
        unset($this->claims[$key][$day]);

        if (! $this->isBooked($key, $day)) {
            return;
        }

        [$account, , , , , , , $click, $rate] = self::CAMPAIGNS[$key];
        $currency = $this->sources[$account]['currency'];
        $chance = Chance::of($this->plan->seed, 'ads', $key, $day);
        $spent = Money::share($this->budget($key, $day), $chance->between(8_700, 10_000));
        $click = max(1, $account === 'social' ? $this->inDollars($this->plan->dinars($click)) : $this->plan->dinars($click));
        // Those who saw the same picture for long press it less.
        $tired = max(0.55, 1 - 0.004 * (($day - $this->plan->from) % 120));
        $isCorrected = $account === 'social' && $this->plan->trades && $day >= $this->ago(Stories::CORRECTED[0]) && $day <= $this->ago(Stories::CORRECTED[1]);
        $isFinal = $account === 'search' || $day < $this->ago(self::LOOKS_BACK - 1);
        $this->counts['spend.'.$account.'.'.gmdate('Y-m', $day * 86400)] = ($this->counts['spend.'.$account.'.'.gmdate('Y-m', $day * 86400)] ?? 0) + $spent;

        foreach ([1 => Money::share($spent, 6_000), 2 => $spent - Money::share($spent, 6_000)] as $ad => $its) {
            [$number, $value] = $claimed[$ad] ?? [0, 0];
            $clicks = max($number, (int) round($its / $click * $chance->between(88, 112) / 100));
            $shown = max($clicks, (int) round($clicks * 1000 / ($rate * $tired)));
            $row = fn (int $spend, int $number, int $value, bool $isFinal): array => [
                ['on_day' => Calendar::told($day), 'campaign_key' => $key, 'set_key' => $key.'-set', 'ad_key' => "{$key}-ad-{$ad}", 'country' => $this->plan->country, 'device' => 'mobile', 'currency' => $currency, 'spend' => Money::told($spend, $currency), 'shown' => $shown,
                    'clicks' => $clicks, 'link_clicks' => (int) round($clicks * 0.86), 'reached' => (int) round($shown * 0.71), 'views' => $key === 'm-film' ? (int) round($shown * 0.34) : null, 'is_final' => $isFinal],
                ['ad_claims' => [['key' => 'purchase', 'action' => 'purchase', 'window' => $account === 'search' ? '30d_click' : '7d_click_1d_view', 'model' => $account === 'search' ? 'last_click' : 'any_touch', 'number' => (string) $number, 'value' => Money::told($value, $currency), 'currency' => $currency]]],
            ];
            $place = "{$key}|{$ad}|".Calendar::told($day);

            if ($isCorrected) {
                // First told too well: a third more orders than are left of them, and a twelfth less money.
                $this->tell($account, 'ad_days', $place, $this->moment($day + 1, 6), ...$row($its - intdiv($its, 12), $number + intdiv($number + 2, 3), $value + intdiv($value, 3), false));
                $this->tell($account, 'ad_days', $place, $this->moment($this->ago(1), 8), ...$row($its, $number, $value, true));
                $this->adds('corrected.claimed_first', $number + intdiv($number + 2, 3));
                $this->adds('corrected.claimed_now', $number);
                $this->adds('corrected.spend_first', $its - intdiv($its, 12));
                $this->adds('corrected.spend_now', $its);
            } else {
                $this->tell($account, 'ad_days', $place, $this->moment($day + 1, 6), ...$row($its, $number, $value, $isFinal));
            }

            $this->adds('claimed', $number);
            $key === 's-one' && $this->plan->trades && $this->isEmptyShelf($day) && $this->adds('empty.spent', $its);

            if ($key === 'm-new' && $this->plan->trades && abs($day - $this->ago(Stories::BUDGET_DOUBLED) + 0.5) < 14) {
                $side = $day < $this->ago(Stories::BUDGET_DOUBLED) ? 'before' : 'after';
                $this->adds('doubled.spent_'.$side, $its);
                $this->adds('doubled.claimed_'.$side, $number);
            }
        }
    }

    private function adds(string $what, int $number): void
    {
        $this->counts[$what] = ($this->counts[$what] ?? 0) + $number;
    }

    /** Who came to the shop, as the page counts it, and what people looked for. */
    private function lookAround(int $day): void
    {
        $chance = Chance::of($this->plan->seed, 'web', $day);
        $ways = ['paid_search' => ['dalil', 'cpc', ['s-brand', 's-shop', 's-one']], 'paid_social' => ['majlis', 'paid_social', ['m-new', 'm-back', 'm-film', 'm-white']], 'organic' => ['google', 'organic', ['organic']], 'direct' => ['direct', 'none', ['direct']], 'email' => ['newsletter', 'email', ['letter']]];

        foreach ($ways as $channel => [$source, $medium, $of]) {
            $orders = array_sum(array_intersect_key($this->cameToday, array_flip($of)));
            // The page misses those who said no to being counted: every sixteenth or so.
            $bought = $orders - intdiv($orders + $chance->between(0, 15), 16);
            $visits = $bought * $chance->between(28, 46) + $chance->between(8, 40);
            $this->tell('web', 'web_days', Calendar::told($day).'|'.$channel, $this->moment($day + 1, 5), [
                'on_day' => Calendar::told($day), 'source' => $source, 'medium' => $medium, 'channel' => $channel, 'country' => $this->plan->country, 'visits' => $visits, 'people' => (int) round($visits * 0.83), 'new_people' => (int) round($visits * 0.46), 'product_views' => (int) round($visits * 1.9), 'carts' => max($bought, (int) round($visits * 0.094)),
                'checkouts' => max($bought, (int) round($visits * 0.052)), 'purchases' => $bought, 'is_sampled' => false,
            ]);
        }

        foreach (['marsa shop', 'thermometer', 'omega 3', 'gloves', 'gift basket', 'travel kit'] as $which => $words) {
            $shown = (int) round($this->plan->ordersADay * (9 - $which) * $chance->between(80, 120) / 100) + 5;
            $clicks = (int) round($shown * [0.31, 0.06, 0.05, 0.04, 0.03, 0.05][$which]);
            $this->tell('web', 'search_days', Calendar::told($day).'|'.$which, $this->moment($day + 2, 5), ['on_day' => Calendar::told($day), 'page' => $which === 0 ? '/' : '/products/'.$which, 'query' => $words, 'country' => $this->plan->country, 'device' => 'mobile', 'shown' => $shown, 'clicks' => $clicks, 'position' => sprintf('%d.%d', 1 + $which, $chance->between(0, 9))]);
        }
    }

    private function endOfAdvertising(): void
    {
        for ($day = max($this->plan->from, $this->plan->until - self::LOOKS_BACK + 1); $day <= $this->plan->until; $day++) {
            foreach (self::CAMPAIGNS as $key => [$account]) {
                $account === 'social' && $this->tellADay($key, $day);
            }
        }

        if (! $this->plan->trades) {
            return;
        }

        $dollars = fn (string $what): string => (string) Money::told($this->counts[$what] ?? 0, 'USD');
        $empty = $this->stories->article('empty_shelf');
        $this->stories->tell('empty_shelf', [$this->ago(Stories::EMPTY_SHELF[0]), $this->ago(Stories::EMPTY_SHELF[1])], 'search', 'ad_days', ['s-one', $this->plan->products[$empty]['sku']], ['spent' => $this->own($this->counts['empty.spent'] ?? 0)]);
        $this->stories->tell('budget_doubled', [$this->ago(Stories::BUDGET_DOUBLED)], 'social', 'campaigns', ['m-new'], ['spent_before' => $dollars('doubled.spent_before'), 'spent_after' => $dollars('doubled.spent_after'), 'claimed_before' => (string) $this->counts['doubled.claimed_before'], 'claimed_after' => (string) $this->counts['doubled.claimed_after']]);
        $this->stories->tell('ads_corrected', [$this->ago(Stories::CORRECTED[0]), $this->ago(Stories::CORRECTED[1])], 'social', 'ad_days', [], ['claimed_first' => (string) $this->counts['corrected.claimed_first'], 'claimed_now' => (string) $this->counts['corrected.claimed_now'], 'spent_first' => $dollars('corrected.spend_first'), 'spent_now' => $dollars('corrected.spend_now')]);
        $this->stories->tell('silent_store', [$this->ago(Stories::SILENT_FOR)], 'market', 'orders', [], ['last_told' => gmdate('Y-m-d\TH:i:s\Z', $this->until('market'))]);
    }
}
