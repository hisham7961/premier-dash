<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Markets;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Ports\LegalStanding;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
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
        $numbers = $this->facts->newest($who, $markets->modelKeys(), $offerKey);
        $withheld = $this->facts->withheld($markets->modelKeys());
        $raw = $places = $guessed = [];

        foreach ($markets as $market) {
            foreach ($numbers[$market->id] ?? [] as $measure => $things) {
                foreach ($things as $facts) {
                    $raw[] = ['market' => (int) $market->id, ...$this->read($who, $measure, $facts, $currency, $today)];
                }
            }
        }

        foreach (self::PARTS as $part => $measures) {
            [$places[$part], $guessed[$part]] = $this->place($measures, $markets->modelKeys(), $raw, $withheld);
        }

        $told = [];

        foreach ($markets as $market) {
            $standing = $law[$market->id] ?? null;
            $inputs = [...array_map(static fn (array $of): string|Said => $of[$market->id], $places), 'fit' => $this->fit($who, $market, $offerKey, $withheld[$market->id] ?? [])];
            $score = $this->scores->work(self::MODEL, $inputs, $who->company, $standing?->state === LegalStanding::BLOCKED ? $standing->blockers : []);
            $told[] = [
                'market' => $market, 'score' => $score, 'raw' => array_values(array_filter($raw, static fn (array $one): bool => $one['market'] === (int) $market->id)), 'law' => $standing,
                'has_to_hold' => $this->hasToHold($who, $market, $standing, $numbers[$market->id] ?? [], $withheld[$market->id] ?? []), 'sure' => self::sure($score),
                'assumed_parts' => array_keys(array_filter($guessed, static fn (array $of): bool => in_array((int) $market->id, $of, true))),
            ];
        }

        return ['currency' => $currency, 'on' => $today->toDateString(), 'offer_key' => $offerKey, 'markets' => $told, 'order' => self::order($told)];
    }

    /**
     * What would have to turn out true for this market to be worth going into, from what is not known of it.
     *
     * @param  array<string, list<Collection<int, StrategyMarketFact>>>  $numbers  by measure
     * @param  list<string>  $withheld  {@see MarketFacts::withheld()}
     * @return list<Said>
     */
    public function hasToHold(Knowledge $who, StrategyMarket $market, ?LegalStanding $law, array $numbers, array $withheld = []): array
    {
        $year = $this->clock->today($who->company)->format('Y');
        // What somebody supposes settles nothing.
        $isKnown = static fn (string $measure): bool => array_any($numbers[$measure] ?? [], static fn (Collection $facts): bool => ! MarketFacts::isAGuess($facts->first(), $year));
        $say = static fn (string $what): Said => Said::of('strategy_markets.has_to_hold.'.$what);
        $names = $this->demandNames($market);

        return array_values(array_filter([
            $names === [] ? $say('somebody_asks_for_it') : null,
            $isKnown('price_level') ? null : $say('price_covers_the_cost'),
            $isKnown('delivery_cost') || $isKnown('delivery_days') ? null : $say('goods_get_there'),
            match ($law?->state) {
                LegalStanding::CLEAR => null,
                LegalStanding::BLOCKED => $say('law_blocker_is_settled'),
                default => $say('law_allows_it'),
            },
            $isKnown('competitors_seen') ? null : $say(in_array('competitors_seen', $withheld, true) ? 'there_is_room_withheld' : 'there_is_room'),
        ]));
    }

    /**
     * @param  Collection<int, StrategyMarketFact>  $facts
     * @return array<string, mixed>
     */
    private function read(Knowledge $who, string $measure, Collection $facts, ?string $currency, CarbonImmutable $today): array
    {
        $one = $facts->first();
        // The middle of a span is where it stands beside another market; the span itself is told with it.
        $value = $one->value_to === null ? BigDecimal::of($one->value) : BigDecimal::of($one->value)->plus($one->value_to)->dividedBy(2, 6, RoundingMode::HalfUp);
        $isMoney = $one->unit === MarketTopic::MONEY;
        $inOne = $isMoney && $facts->count() === 1 ? $this->money->put($who, (string) $value, (string) $one->currency, $currency, $today) : null;
        $countedAs = MarketFacts::countedAs($one);
        $whyNot = match (true) {
            $facts->count() > 1 => Said::of('strategy_markets.not_compared.sources_disagree'),
            $countedAs === '' && in_array($measure, MarketTopic::SAY_OF_WHAT, true) => Said::of('strategy_markets.not_compared.nobody_said_what'),
            $isMoney && $inOne === null => Said::of('strategy_markets.not_compared.'.($this->money->hasRatesOfItsOwn($who) ? 'no_rate' : 'no_rate_of_ours'), ['currency' => (string) $one->currency]),
            default => null,
        };

        return [
            'measure' => $measure, 'facts' => $facts->all(), 'year' => (int) MarketFacts::yearOf($one), 'in_one_currency' => $inOne, 'disagree' => $facts->count() > 1,
            'comparable' => $whyNot !== null ? null : ($isMoney ? $inOne['amount'] : (string) $value), 'why_not' => $whyNot, 'same_as' => $countedAs,
            'is_a_guess' => MarketFacts::isAGuess($one, $today->format('Y')),
        ];
    }

    /**
     * Where each market stands by one measure: the first of them that at least two can be compared by.
     *
     * @param  list<string>  $measures
     * @param  list<int>  $ids
     * @param  list<array<string, mixed>>  $raw
     * @param  array<int, list<string>>  $withheld
     * @return array{0: array<int, string|Said>, 1: list<int>} nought to a hundred, or why not; and the markets that stand there by a guess
     */
    private function place(array $measures, array $ids, array $raw, array $withheld): array
    {
        $why = [];
        $whyNone = static fn (int $id): Said => Said::of('strategy_markets.not_compared.'.(array_intersect($measures, $withheld[$id] ?? []) === [] ? 'nobody_wrote_it' : 'withheld'));

        foreach ($measures as $measure) {
            $of = array_filter($raw, static fn (array $one): bool => $one['measure'] === $measure);
            $group = self::alike(array_filter($of, static fn (array $one): bool => $one['comparable'] !== null));
            $isAlone = count(array_unique(array_column($of, 'market'))) < 2;

            foreach ($of as $one) {
                $why[$one['market']] ??= $one['why_not'] ?? Said::of($isAlone ? 'strategy_markets.not_compared.only_one' : 'strategy_markets.not_compared.counted_otherwise');
            }

            if (count($group) >= 2) {
                $direction = MarketTopic::measure($measure)[2];

                return [
                    array_combine($ids, array_map(static fn (int $id): string|Said => isset($group[$id]) ? self::between($group[$id]['comparable'], array_column($group, 'comparable'), $direction) : ($why[$id] ?? $whyNone($id)), $ids)),
                    array_keys(array_filter($group, static fn (array $one): bool => $one['is_a_guess'])),
                ];
            }
        }

        return [array_combine($ids, array_map(static fn (int $id): Said => $why[$id] ?? $whyNone($id), $ids)), []];
    }

    /**
     * The largest group that counts the same thing at about the same time. Numbers somebody counted decide which it
     * is, and guesses only where these say nothing.
     *
     * @param  list<array<string, mixed>>  $of
     * @return array<int, array<string, mixed>> one for each market
     */
    private static function alike(array $of): array
    {
        $best = [];
        $size = static fn (array $group): array => [count(array_filter($group, static fn (array $one): bool => ! $one['is_a_guess'])), count($group)];

        foreach ($of as $first) {
            $group = array_filter($of, static fn (array $one): bool => $one['same_as'] === $first['same_as'] && $one['year'] <= $first['year'] && $first['year'] - $one['year'] <= self::YEARS_APART);
            $group = array_column($group, null, 'market');
            $best = $size($group) > $size($best) ? $group : $best;
        }

        return $best;
    }

    /**
     * The points that are there whatever the missing parts turn out to be, and the most there could be with them.
     *
     * @return array{least: string, most: string}|null
     */
    private static function sure(Score $score): ?array
    {
        if ($score->value === null) {
            return null;
        }

        $least = BigDecimal::of($score->value)->multipliedBy($score->coverage)->dividedBy(100, 2, RoundingMode::HalfUp);

        return ['least' => (string) $least, 'most' => (string) $least->plus(100)->minus($score->coverage)->toScale(2, RoundingMode::HalfUp)];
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

    /**
     * How many of our offers somebody asks for there, out of a hundred.
     *
     * @param  list<string>  $withheld
     */
    private function fit(Knowledge $who, StrategyMarket $market, ?string $offerKey, array $withheld): string|Said
    {
        $offers = OfferAtHand::of($who);
        $offers = $offerKey === null ? $offers : array_intersect_key($offers, [$offerKey => true]);
        $names = $this->demandNames($market);

        if ($offers === [] || $names === []) {
            return Said::of('strategy_markets.not_compared.'.match (true) {
                $offers === [] => 'no_offer', in_array(MarketTopic::DEMAND, $withheld, true) => 'withheld', default => 'no_demand_seen',
            });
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
     * @return list<int> the markets with a score, by the points that are sure to be there, so that nothing missing lifts one; one that the law blocks comes after them
     */
    private static function order(array $told): array
    {
        $scored = array_values(array_filter($told, static fn (array $one): bool => $one['score']->value !== null));
        usort($scored, static fn (array $one, array $other): int => ($one['law']?->state === LegalStanding::BLOCKED) <=> ($other['law']?->state === LegalStanding::BLOCKED)
            ?: BigDecimal::of($other['sure']['least'])->compareTo($one['sure']['least']) ?: BigDecimal::of($other['score']->value)->compareTo($one['score']->value) ?: $one['market']->id <=> $other['market']->id);

        return array_map(static fn (array $one): int => (int) $one['market']->id, $scored);
    }
}
