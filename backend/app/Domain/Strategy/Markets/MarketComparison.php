<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\StrategyMarket;
use App\Models\StrategyMarketFact;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Markets beside each other by the same measures. A number is turned into a place between the lowest and the highest
 * of the markets that were compared, so a score says how they stand to each other and not how good one is.
 *
 * Two numbers are laid beside each other only where they count the same thing and are of about the same time. Whatever
 * is missing stays missing, and says why.
 */
final readonly class MarketComparison
{
    public const MODEL = 'markets.comparison';

    public const WEIGHTS = ['size' => '20', 'growth' => '10', 'buying_power' => '10', 'prices' => '10', 'competition' => '10', 'digital' => '5', 'logistics' => '10', 'entry' => '10', 'fit' => '15'];

    public const LEAST_COVERAGE = '40';

    public const MOST = 12;

    /** What a part is read from, the best measure first. */
    private const PARTS = [
        'size' => ['market_size', 'customers_in_reach', 'population'],
        'growth' => ['market_growth', 'economy_growth'],
        'buying_power' => ['income_per_head', 'household_spending'],
        'prices' => ['price_level'],
        'competition' => ['competitors_seen'],
        'digital' => ['internet_users'],
        'logistics' => ['delivery_cost', 'delivery_days', 'logistics_index'],
        'entry' => ['entry_cost', 'monthly_cost'],
    ];

    /** Numbers further apart than this are of another time. */
    private const YEARS_APART = 3;

    public function __construct(
        private MarketFacts $facts, private ScoreDesk $scores, private InOneCurrency $money, private EntityClock $clock,
    ) {}

    /**
     * @param  Collection<int, StrategyMarket>  $markets
     * @param  array<int, LegalStanding>  $law  by the id of the market
     * @param  string|null  $offerKey  the offer they are compared for, where it is one
     * @return array<string, mixed>
     */
    public function of(Knowledge $who, Collection $markets, array $law, ?string $offerKey = null): array
    {
        $today = $this->clock->today($who->company);
        $currency = $this->money->of($who);
        $numbers = $this->facts->newest($markets->modelKeys(), $offerKey);
        $raw = $places = [];

        foreach ($markets as $market) {
            foreach ($numbers[$market->id] ?? [] as $measure => $facts) {
                $raw[$market->id][$measure] = $this->read($measure, $facts, $currency, $today);
            }
        }

        foreach (self::PARTS as $part => $measures) {
            $places[$part] = $this->place($measures, $markets->modelKeys(), $raw);
        }

        $told = [];

        foreach ($markets as $market) {
            $standing = $law[$market->id] ?? null;
            $inputs = [...array_map(static fn (array $of): string|Said => $of[$market->id], $places), 'fit' => $this->fit($who, $market, $offerKey)];
            $score = $this->scores->work(self::MODEL, $inputs, $who->company, $standing?->state === LegalStanding::BLOCKED ? $standing->blockers : []);
            $told[] = [
                'market' => $market, 'score' => $score, 'raw' => array_values($raw[$market->id] ?? []), 'law' => $standing,
                'has_to_hold' => $this->hasToHold($market, $standing, $numbers[$market->id] ?? []),
            ];
        }

        return ['currency' => $currency, 'on' => $today->toDateString(), 'offer_key' => $offerKey, 'markets' => $told, 'order' => self::order($told)];
    }

    /**
     * What would have to turn out true for this market to be worth going into, from what is not known of it.
     *
     * @param  array<string, mixed>  $numbers  by measure
     * @return list<Said>
     */
    public function hasToHold(StrategyMarket $market, ?LegalStanding $law, array $numbers): array
    {
        $say = static fn (string $what): Said => Said::of('strategy_markets.has_to_hold.'.$what);
        $names = $this->demandNames($market);

        return array_values(array_filter([
            $names === [] ? $say('somebody_asks_for_it') : null,
            isset($numbers['price_level']) ? null : $say('price_covers_the_cost'),
            isset($numbers['delivery_cost']) || isset($numbers['delivery_days']) ? null : $say('goods_get_there'),
            $market->country === null ? null : match ($law?->state) {
                LegalStanding::CLEAR => null,
                LegalStanding::BLOCKED => $say('law_blocker_is_settled'),
                default => $say('law_allows_it'),
            },
            isset($numbers['competitors_seen']) ? null : $say('there_is_room'),
        ]));
    }

    /**
     * @param  Collection<int, StrategyMarketFact>  $facts
     * @return array<string, mixed>
     */
    private function read(string $measure, Collection $facts, ?string $currency, CarbonImmutable $today): array
    {
        $one = $facts->first();
        // The middle of a span is where it stands beside another market; the span itself is told with it.
        $value = $one->value_to === null ? BigDecimal::of($one->value) : BigDecimal::of($one->value)->plus($one->value_to)->dividedBy(2, 6, RoundingMode::HalfUp);
        $isMoney = $one->unit === MarketTopic::MONEY;
        $inOne = $isMoney && $facts->count() === 1 ? $this->money->put((string) $value, (string) $one->currency, $currency, $today) : null;

        return [
            'measure' => $measure, 'facts' => $facts->all(), 'year' => (int) MarketFacts::yearOf($one), 'in_one_currency' => $inOne, 'disagree' => $facts->count() > 1,
            'comparable' => $facts->count() > 1 ? null : ($isMoney ? $inOne['amount'] ?? null : (string) $value),
            'why_not' => match (true) {
                $facts->count() > 1 => Said::of('strategy_markets.not_compared.sources_disagree'),
                $isMoney && $inOne === null => Said::of('strategy_markets.not_compared.no_rate', ['currency' => (string) $one->currency]),
                default => null,
            },
            'same_as' => SameThing::fold($one->definition),
        ];
    }

    /**
     * Where each market stands by one measure: the first of them that at least two can be compared by.
     *
     * @param  list<string>  $measures
     * @param  list<int>  $ids
     * @param  array<int, array<string, array<string, mixed>>>  $raw
     * @return array<int, string|Said> nought to a hundred, or why not
     */
    private function place(array $measures, array $ids, array $raw): array
    {
        $why = array_fill_keys($ids, null);

        foreach ($measures as $measure) {
            $of = array_filter(array_map(static fn (array $one): ?array => $one[$measure] ?? null, $raw));
            $group = $this->alike(array_filter($of, static fn (array $one): bool => $one['comparable'] !== null));

            foreach ($of as $id => $one) {
                $why[$id] ??= $one['why_not'] ?? Said::of(count($of) < 2 ? 'strategy_markets.not_compared.only_one' : 'strategy_markets.not_compared.counted_otherwise');
            }

            if (count($group) >= 2) {
                $direction = MarketTopic::measure($measure)[2];

                return array_combine($ids, array_map(static fn (int $id): string|Said => isset($group[$id])
                    ? self::between($group[$id]['comparable'], array_column($group, 'comparable'), $direction)
                    : $why[$id] ?? Said::of('strategy_markets.not_compared.nobody_wrote_it'), $ids));
            }
        }

        return array_map(static fn (?Said $one): Said => $one ?? Said::of('strategy_markets.not_compared.nobody_wrote_it'), $why);
    }

    /**
     * The largest group that counts the same thing at about the same time.
     *
     * @param  array<int, array<string, mixed>>  $of
     * @return array<int, array<string, mixed>>
     */
    private function alike(array $of): array
    {
        $best = [];

        foreach ($of as $first) {
            $group = array_filter($of, static fn (array $one): bool => $one['same_as'] === $first['same_as'] && $one['year'] <= $first['year'] && $first['year'] - $one['year'] <= self::YEARS_APART);
            $best = count($group) > count($best) ? $group : $best;
        }

        return $best;
    }

    /** @param  list<string>  $all */
    private static function between(string $value, array $all, int $direction): string
    {
        [$low, $high] = [BigDecimal::min(...$all), BigDecimal::max(...$all)];

        if ($low->isEqualTo($high)) {
            return '50';
        }

        $at = BigDecimal::of($value)->minus($low)->multipliedBy(100)->dividedBy($high->minus($low), 2, RoundingMode::HalfUp);

        return (string) ($direction < 0 ? BigDecimal::of(100)->minus($at) : $at);
    }

    /** How many of our offers somebody asks for there, out of a hundred. */
    private function fit(Knowledge $who, StrategyMarket $market, ?string $offerKey): string|Said
    {
        $offers = OfferAtHand::of($who);
        $offers = $offerKey === null ? $offers : array_intersect_key($offers, [$offerKey => true]);
        $names = $this->demandNames($market);

        if ($offers === [] || $names === []) {
            return Said::of($offers === [] ? 'strategy_markets.not_compared.no_offer' : 'strategy_markets.not_compared.no_demand_seen');
        }

        $asked = array_filter($offers, static fn (OfferAtHand $one): bool => in_array($one->key, $names, true) || SameThing::isOneOf($one->names(), $names));

        return (string) BigDecimal::of(100 * count($asked))->dividedBy(count($offers), 2, RoundingMode::HalfUp);
    }

    /** @return list<string> what somebody asks for there: names, and the keys of offers that were named themselves */
    private function demandNames(StrategyMarket $market): array
    {
        $facts = $this->facts->current()->where('strategy_market_id', $market->id)->where('topic', MarketTopic::DEMAND)->whereNull('measure')->where('basis', '!=', MarketFacts::ASSUMED)->get(['id', 'names', 'offer_key', 'needs']);

        return array_values(array_unique(array_merge(...$facts->map(static fn (StrategyMarketFact $one): array => array_filter([...$one->names, $one->offer_key]))->all())));
    }

    /**
     * @param  list<array<string, mixed>>  $told
     * @return list<int> the markets with a score, the highest first; one that the law blocks comes after them
     */
    private static function order(array $told): array
    {
        $scored = array_values(array_filter($told, static fn (array $one): bool => $one['score']->value !== null));
        usort($scored, static fn (array $one, array $other): int => [$one['score']->blockers !== [] ? 1 : 0] <=> [$other['score']->blockers !== [] ? 1 : 0]
            ?: BigDecimal::of($other['score']->value)->compareTo($one['score']->value) ?: $one['market']->id <=> $other['market']->id);

        return array_map(static fn (array $one): int => (int) $one['market']->id, $scored);
    }
}
