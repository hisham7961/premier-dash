<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\EntityClock;
use App\Domain\Intelligence\Comparable\ComparablePrices;
use App\Domain\Intelligence\Forecast\DatedNumbers;
use App\Domain\Intelligence\Forecast\ForecastMethod;
use App\Domain\Money\Money;
use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyParty;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalPrice;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What the dated series of a competitor show, and what may follow.
 *
 * Four things are told in four words and never in one another's: something that does not fit (an anomaly),
 * something that happened (an observed change), something it might mean (a hypothesis, with what else would
 * explain it), and a number for a day to come (a forecast, with its method, points, error on held back
 * points and limits). Where a series is too short for any of them, it is something to watch.
 *
 * None of them says what a competitor intends. One event is no pattern.
 */
final readonly class Outlooks
{
    /** This many moves one way, with none the other way, are a run. */
    public const LEAST_MOVES = 3;

    /** This many campaigns are the fewest whose distance can repeat. */
    public const LEAST_CAMPAIGNS = 3;

    /** New articles of one category within two months, where there were none before. */
    public const LEAST_OF_A_RANGE = 3;

    private const LEAST_FOR_A_POSITION = 5;

    /** The middle price of what is new, this many percent from that of what was there. */
    private const A_SHIFT = '25';

    /** Campaigns this many days apart come round with the year. */
    private const NEARLY_A_YEAR = 300;

    /** A campaign that begins within this many days after another was over is the same one. */
    private const ONE_CAMPAIGN = 21;

    private const LOOKS_BACK_MONTHS = 36;

    private const MONTHS_AHEAD = 3;

    private const MOST_ITEMS = 60;

    /** An error above this many percent of the price says nothing about where it goes. */
    private const LARGEST_ERROR = '25';

    public function __construct(private DatedNumbers $numbers, private EntityClock $clock) {}

    /** @return list<StrategyRivalOutlook> what stands now; what stood before and says something else is replaced */
    public function work(Knowledge $who, StrategyParty $party): array
    {
        $today = CarbonImmutable::parse($this->clock->today($who->company)->toDateString());
        $items = StrategyRivalItem::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->whereNull('gone_since')
            ->withExists(['matches as is_beside_ours' => static fn ($match) => $match->whateverItNeeds()->where('verdict', '!=', 'refused')])
            ->orderByDesc('is_beside_ours')->orderByDesc('last_seen_on')->orderBy('id')->limit(self::MOST_ITEMS)->get();
        $prices = StrategyRivalPrice::query()->whateverItNeeds()->whereIn('strategy_rival_item_id', $items->modelKeys())
            ->where('seen_on', '>=', $today->subMonths(self::LOOKS_BACK_MONTHS)->toDateString())->orderBy('seen_on')->orderBy('id')->get()->groupBy('strategy_rival_item_id');
        $found = [];

        foreach ($items as $item) {
            $of = self::oneLine($prices->get($item->id) ?? collect());
            $found = [...$found, ...$this->ofAPrice($party, $item, $of, $today)];
        }

        $found = [...$found, ...$this->ofTheCampaigns($party, $items->pluck('name', 'id')->all(), $prices, $today), ...$this->ofNewRanges($party, $today), ...self::ofThePosition($party, $items, $prices, $today)];

        return DB::transaction(fn (): array => $this->keep($who, $party, $found, $today));
    }

    /**
     * Beside each forecast whose days have come, what was really seen: whether it lay inside its range.
     *
     * @return int how many were settled
     */
    public function settle(Knowledge $who): int
    {
        $today = $this->clock->today($who->company)->toDateString();
        $due = StrategyRivalOutlook::query()->whateverItNeeds()->where('kind', StrategyRivalOutlook::FORECAST)->whereIn('state', [StrategyRivalOutlook::CURRENT, StrategyRivalOutlook::REPLACED])
            ->where('expected_to', '<', $today)->orderBy('id')->limit(200)->get();

        foreach ($due as $one) {
            $came = [];

            foreach ($one->forecast['points'] as $point) {
                $end = CarbonImmutable::parse($point['bucket'])->endOfMonth()->toDateString();
                // Asked of the same place, seller and terms as the prices it was worked out from.
                $seen = StrategyRivalPrice::query()->whateverItNeeds()->where('strategy_rival_item_id', $one->strategy_rival_item_id)->where('kind', StrategyRivalPrice::LIST)
                    ->where(array_intersect_key($one->basis, ['place' => 1, 'seller' => 1, 'tax' => 1]))
                    ->where('currency', $one->basis['currency'])->whereJsonLength('doubts', 0)->whereBetween('seen_on', [$point['bucket'], $end])->orderByDesc('seen_on')->orderByDesc('id')->first();
                $came[] = ['bucket' => $point['bucket'], 'expected' => $point['value'], 'seen' => $seen === null ? null : Money::of((string) $seen->amount, $seen->currency)->toResponseString(), 'seen_on' => $seen?->seen_on->toDateString(),
                    'is_inside' => $seen === null || $point['lower'] === null || $point['upper'] === null ? null
                        : bccomp((string) $seen->amount, $point['lower'], 6) >= 0 && bccomp((string) $seen->amount, $point['upper'], 6) <= 0];
            }

            $one->update(['state' => StrategyRivalOutlook::SETTLED, 'settled_on' => $today, 'came_to' => $came]);
        }

        return $due->count();
    }

    /**
     * @param  list<StrategyRivalPrice>  $prices  list prices of one market, seller and currency, oldest first
     * @return list<array<string, mixed>>
     */
    private function ofAPrice(StrategyParty $party, StrategyRivalItem $item, array $prices, CarbonImmutable $today): array
    {
        $found = [];
        $sure = array_values(array_filter($prices, static fn (StrategyRivalPrice $one): bool => $one->doubts === []));

        foreach (array_slice(array_values(array_filter($prices, static fn (StrategyRivalPrice $one): bool => $one->doubts !== [])), -1) as $odd) {
            if ($odd->seen_on->greaterThan($today->subDays(60))) {
                $found[] = self::one(StrategyRivalOutlook::ANOMALY, 'price', $item, Said::of('strategy_rivals.ahead.odd_price', [
                    ...self::names($party, $item), 'amount' => self::amount($odd), 'currency' => $odd->currency, 'day' => WrittenDay::day($odd->seen_on->toDateString()),
                ]), ['days' => 1, 'on' => $odd->seen_on->toDateString()], [Said::of('strategy_rivals.ahead.seen_once')], [Said::of('strategy_rivals.ahead.instead.misread'), Said::of('strategy_rivals.ahead.instead.mistake_of_theirs')], Confidence::of(Confidence::LOW, Said::of('strategy_rivals.ahead.in_doubt')));
            }
        }

        if ($sure === []) {
            return $found;
        }

        $run = self::run($sure);
        $basis = ['points' => count($sure), 'days' => count(array_unique(array_map(static fn (StrategyRivalPrice $one): string => $one->seen_on->toDateString(), $sure))),
            'from' => $sure[0]->seen_on->toDateString(), 'to' => end($sure)->seen_on->toDateString(), 'currency' => $sure[0]->currency, 'place' => $sure[0]->place, 'seller' => $sure[0]->seller, 'tax' => $sure[0]->tax];

        if ($run['moves'] >= self::LEAST_MOVES) {
            $words = [...self::names($party, $item), 'moves' => $run['moves'], 'percent' => Items::share((string) $run['percent']), 'since' => WrittenDay::day($run['since']), 'last' => WrittenDay::day($run['last'])];
            $way = str_starts_with((string) $run['percent'], '-') ? 'down' : 'up';
            $basis += ['moves' => $run['moves'], 'last_move' => $run['last']];
            $found[] = self::one(StrategyRivalOutlook::OBSERVED, 'price_run', $item, Said::of('strategy_rivals.ahead.run_'.$way, $words), $basis, [], [], Confidence::of(Confidence::HIGH, Said::of('strategy_rivals.ahead.seen_on_days', ['days' => $basis['days']])));

            // A price that stood still for longer than it used to take from one move to the next has stopped moving.
            $isGoingOn = $run['still'] <= $run['apart'] && end($sure)->daysSince($today->toDateString()) <= StrategyRivalPrice::FRESH_DAYS;
            ! $isGoingOn || $found[] = self::one(StrategyRivalOutlook::HYPOTHESIS, 'price_run', $item, Said::of('strategy_rivals.ahead.may_go_on_'.$way, self::names($party, $item)), $basis,
                [Said::of('strategy_rivals.ahead.no_intention')], [Said::of('strategy_rivals.ahead.instead.costs'), Said::of('strategy_rivals.ahead.instead.currency'), Said::of('strategy_rivals.ahead.instead.article_changed')],
                Confidence::of($run['moves'] >= 5 ? Confidence::MEDIUM : Confidence::LOW, Said::of('strategy_rivals.ahead.moves_one_way', ['moves' => $run['moves']])));
        }

        // A price that never moved needs no forecast, and one that is only just being watched has none yet.
        return $run['ever'] === 0 && count($sure) >= 4 ? $found : [...$found, $this->forecast($party, $item, $sure, $basis, $today)];
    }

    /**
     * @param  non-empty-list<StrategyRivalPrice>  $prices
     * @param  array<string, mixed>  $basis
     * @return array<string, mixed>
     */
    private function forecast(StrategyParty $party, StrategyRivalItem $item, array $prices, array $basis, CarbonImmutable $today): array
    {
        $outlook = $this->numbers->project(array_map(static fn (StrategyRivalPrice $one): array => ['on' => $one->seen_on->toDateString(), 'value' => (string) $one->amount], $prices), 'month', self::MONTHS_AHEAD, $today->toDateString());
        $told = json_decode(json_encode($outlook, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE), true, 512, JSON_THROW_ON_ERROR);
        $error = $outlook->projection->accuracy->mape;
        $why = match (true) {
            ! $outlook->isAvailable() => Said::of('strategy_rivals.ahead.too_short', ['needs' => $told['projection']['observations_needed'] ?? 4, 'has' => $told['projection']['observations_available'] ?? $outlook->history->count()]),
            $error === null => Said::of('strategy_rivals.ahead.not_tested', ['has' => $outlook->history->count()]),
            bccomp((string) $error, self::LARGEST_ERROR, 4) > 0 => Said::of('strategy_rivals.ahead.error_too_large', ['error' => self::short($error)]),
            $outlook->periodsSinceTheLast !== null && $outlook->periodsSinceTheLast > 1 => Said::of('strategy_rivals.ahead.last_is_old', ['months' => $outlook->periodsSinceTheLast]),
            default => null,
        };

        if ($why !== null) {
            return self::one(StrategyRivalOutlook::TO_WATCH, 'price', $item, Said::of('strategy_rivals.ahead.watch_price', self::names($party, $item)), $basis + ['months' => $outlook->history->count()], [$why], [], Confidence::of(Confidence::UNKNOWN, $why));
        }

        $points = array_map(static fn (array $one): array => [...$one, ...array_map(static fn (?string $amount): ?string => $amount === null ? null : self::rounded($amount, $prices[0]->currency), array_intersect_key($one, ['value' => 1, 'lower' => 1, 'upper' => 1]))], $told['points']);
        $last = $points[count($points) - 1];
        $limits = [Said::of('strategy_rivals.ahead.rests_on', ['months' => $outlook->history->count()]), Said::of('strategy_rivals.ahead.past_only'), Said::of('strategy_rivals.ahead.no_intention')];
        $last['lower'] !== null || $limits[] = Said::of('strategy_rivals.ahead.no_range');

        return self::one(
            StrategyRivalOutlook::FORECAST, 'price', $item,
            Said::of($last['lower'] === null ? 'strategy_rivals.ahead.price_expected' : 'strategy_rivals.ahead.price_expected_between', [
                ...self::names($party, $item), 'month' => WrittenDay::month($last['bucket']), 'amount' => self::rounded($last['value'], $prices[0]->currency), 'currency' => $prices[0]->currency,
                'low' => $last['lower'] === null ? '' : self::rounded($last['lower'], $prices[0]->currency), 'high' => $last['upper'] === null ? '' : self::rounded($last['upper'], $prices[0]->currency),
            ]),
            $basis + ['months' => $outlook->history->count()], $limits, [Said::of('strategy_rivals.ahead.instead.article_changed'), Said::of('strategy_rivals.ahead.instead.season')],
            Confidence::of($outlook->history->count() >= 12 && bccomp((string) $error, '10', 4) <= 0 ? Confidence::MEDIUM : Confidence::LOW, Said::of('strategy_rivals.ahead.missed_by', ['error' => self::short($error)])),
            forecast: [
                'method' => $outlook->projection->method, 'method_version' => $outlook->projection->methodVersion(),
                'method_label' => ForecastMethod::named((string) $outlook->projection->method, $outlook->projection->methodVersion()), 'grain' => 'month', 'horizon' => self::MONTHS_AHEAD,
                'sample' => $outlook->history->count(), 'accuracy' => $told['projection']['accuracy'], 'points' => $points, 'history' => $told['history'], 'left_out' => $told['left_out'],
            ],
            from: $points[0]['bucket'], to: CarbonImmutable::parse($last['bucket'])->endOfMonth()->toDateString(),
        );
    }

    /**
     * Campaigns: days on which offers stood, in spans. Several articles at one time are one campaign.
     *
     * @param  array<int, string>  $names
     * @param  Collection<int, Collection<int, StrategyRivalPrice>>  $prices
     * @return list<array<string, mixed>>
     */
    private function ofTheCampaigns(StrategyParty $party, array $names, Collection $prices, CarbonImmutable $today): array
    {
        $starts = self::campaigns($prices, $today->toDateString());

        if ($starts === []) {
            return [];
        }

        $who = self::names($party);
        $basis = ['campaigns' => count($starts), 'from' => $starts[0], 'to' => $starts[count($starts) - 1], 'starts' => $starts];
        $gaps = [];

        for ($at = 1; $at < count($starts); $at++) {
            $gaps[] = (int) CarbonImmutable::parse($starts[$at - 1])->diffInDays(CarbonImmutable::parse($starts[$at]), true);
        }

        $mean = $gaps === [] ? 0 : intdiv(array_sum($gaps), count($gaps));
        // A quarter of the distance either way is what still counts as every so often.
        $isEven = count($starts) >= self::LEAST_CAMPAIGNS && max($gaps) - min($gaps) <= intdiv($mean, 2);
        // What comes every few weeks comes in every month, and in none of them more than in another.
        $season = $isEven && $mean < self::NEARLY_A_YEAR ? null : self::season($starts);

        if ($season !== null) {
            $next = $today->setDate($today->year, $season, 1);
            $next = $next->endOfMonth()->lessThan($today) ? $next->addYear() : $next;

            return [self::one(StrategyRivalOutlook::HYPOTHESIS, 'season', null, Said::of('strategy_rivals.ahead.season', [...$who, 'month' => Said::of('strategy_rivals.months.m'.$season), 'years' => count(array_filter($starts, static fn (string $one): bool => (int) substr($one, 5, 2) === $season))]), $basis,
                [Said::of('strategy_rivals.ahead.few_years'), Said::of('strategy_rivals.ahead.no_intention')], [Said::of('strategy_rivals.ahead.instead.holidays_move'), Said::of('strategy_rivals.ahead.instead.chance')],
                Confidence::of(Confidence::LOW, Said::of('strategy_rivals.ahead.same_month')), from: $next->toDateString(), to: $next->endOfMonth()->toDateString())];
        }

        if (! $isEven) {
            return [self::one(StrategyRivalOutlook::TO_WATCH, 'campaigns', null, Said::of(count($starts) === 1 ? 'strategy_rivals.ahead.one_campaign' : 'strategy_rivals.ahead.no_rhythm', [...$who, 'count' => count($starts), 'day' => WrittenDay::day($starts[count($starts) - 1])]), $basis,
                [Said::of('strategy_rivals.ahead.too_few_campaigns', ['least' => self::LEAST_CAMPAIGNS])], [], Confidence::of(Confidence::UNKNOWN, Said::of('strategy_rivals.ahead.too_few_campaigns', ['least' => self::LEAST_CAMPAIGNS])))];
        }

        $last = CarbonImmutable::parse($starts[count($starts) - 1]);
        [$from, $to] = [$last->addDays(min($gaps)), $last->addDays(max($gaps))];

        return $to->lessThan($today) ? [self::one(StrategyRivalOutlook::TO_WATCH, 'campaigns', null, Said::of('strategy_rivals.ahead.rhythm_broken', [...$who, 'day' => WrittenDay::day($to->toDateString())]), $basis, [Said::of('strategy_rivals.ahead.no_intention')], [], Confidence::of(Confidence::UNKNOWN, Said::of('strategy_rivals.ahead.did_not_come')))]
            : [self::one(StrategyRivalOutlook::HYPOTHESIS, 'campaigns', null, Said::of('strategy_rivals.ahead.campaigns_repeat', [...$who, 'count' => count($starts), 'days' => $mean, 'from' => WrittenDay::day($from->toDateString()), 'to' => WrittenDay::day($to->toDateString())]), $basis,
                [Said::of('strategy_rivals.ahead.start_seen_not_known'), Said::of('strategy_rivals.ahead.no_intention')], [Said::of('strategy_rivals.ahead.instead.chance'), Said::of('strategy_rivals.ahead.instead.stock')],
                Confidence::of(count($starts) >= 5 ? Confidence::MEDIUM : Confidence::LOW, Said::of('strategy_rivals.ahead.even_distance', ['low' => min($gaps), 'high' => max($gaps)])), from: $from->toDateString(), to: $to->toDateString())];
    }

    /** @return list<array<string, mixed>> */
    private function ofNewRanges(StrategyParty $party, CarbonImmutable $today): array
    {
        $first = StrategyRivalItem::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->min('first_seen_on');

        if ($first === null) {
            return [];
        }

        $found = [];
        $since = $today->subDays(60)->toDateString();
        // What was read on the first days is what they had, and nothing new.
        $known = CarbonImmutable::parse($first)->addDays(14)->toDateString();
        $byCategory = StrategyRivalItem::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->whereNotNull('category')->get(['id', 'category', 'first_seen_on'])
            ->groupBy(static fn (StrategyRivalItem $one): string => OfferMatcher::fold($one->category));

        foreach ($byCategory as $items) {
            $new = $items->filter(static fn (StrategyRivalItem $one): bool => $one->first_seen_on->toDateString() > max($since, $known));

            if ($new->count() < self::LEAST_OF_A_RANGE || $new->count() !== $items->count()) {
                continue;
            }

            $words = [...self::names($party), 'count' => $new->count(), 'category' => $items->first()->category];
            $basis = ['items' => $new->count(), 'item_ids' => $new->modelKeys(), 'from' => $new->min('first_seen_on')->toDateString(), 'to' => $new->max('first_seen_on')->toDateString()];
            $found[] = self::one(StrategyRivalOutlook::OBSERVED, 'new_range', null, Said::of('strategy_rivals.ahead.new_range', $words), $basis, [Said::of('strategy_rivals.ahead.first_seen_not_begun')], [], Confidence::of(Confidence::MEDIUM, Said::of('strategy_rivals.ahead.articles_seen', ['count' => $new->count()])));
            $found[] = self::one(StrategyRivalOutlook::HYPOTHESIS, 'new_range', null, Said::of('strategy_rivals.ahead.may_widen', $words), $basis, [Said::of('strategy_rivals.ahead.no_intention')], [Said::of('strategy_rivals.ahead.instead.trial'), Said::of('strategy_rivals.ahead.instead.sorted_anew')], Confidence::of(Confidence::LOW, Said::of('strategy_rivals.ahead.articles_seen', ['count' => $new->count()])));
        }

        return $found;
    }

    /**
     * Where what they added lately is priced, beside what they had before.
     *
     * @param  Collection<int, StrategyRivalItem>  $items
     * @param  Collection<int, Collection<int, StrategyRivalPrice>>  $prices
     * @return list<array<string, mixed>>
     */
    private static function ofThePosition(StrategyParty $party, Collection $items, Collection $prices, CarbonImmutable $today): array
    {
        $since = $today->subDays(90)->toDateString();
        $groups = ['new' => [], 'old' => []];

        foreach ($items as $item) {
            $last = array_last(self::oneLine($prices->get($item->id) ?? collect()));

            if ($last !== null && $last->doubts === []) {
                $groups[$item->first_seen_on->toDateString() > $since ? 'new' : 'old'][$last->currency][] = Money::of((string) $last->amount, $last->currency);
            }
        }

        foreach ($groups['new'] as $currency => $new) {
            $old = $groups['old'][$currency] ?? [];

            if (count($new) < self::LEAST_FOR_A_POSITION || count($old) < self::LEAST_FOR_A_POSITION) {
                continue;
            }

            [$middle, $before] = [ComparablePrices::among($new)['middle'], ComparablePrices::among($old)['middle']];
            $percent = $middle === null || $before === null ? null : ComparablePrices::percent($before, $middle);

            if ($percent !== null && bccomp(ltrim($percent, '-'), self::A_SHIFT, 1) >= 0) {
                return [self::one(StrategyRivalOutlook::HYPOTHESIS, 'position', null, Said::of('strategy_rivals.ahead.position_'.(str_starts_with($percent, '-') ? 'down' : 'up'), [...self::names($party), 'count' => count($new), 'percent' => Items::share($percent)]),
                    ['new' => count($new), 'old' => count($old), 'currency' => $currency, 'percent' => $percent], [Said::of('strategy_rivals.ahead.no_intention')],
                    [Said::of('strategy_rivals.ahead.instead.other_articles'), Said::of('strategy_rivals.ahead.instead.sizes')], Confidence::of(Confidence::LOW, Said::of('strategy_rivals.ahead.articles_seen', ['count' => count($new)])))];
            }
        }

        return [];
    }

    /**
     * @param  list<array<string, mixed>>  $found
     * @return list<StrategyRivalOutlook>
     */
    private function keep(Knowledge $who, StrategyParty $party, array $found, CarbonImmutable $today): array
    {
        $stands = [];

        foreach ($found as $one) {
            $digest = hash('sha256', json_encode([(int) $party->id, $one['strategy_rival_item_id'], $one['kind'], $one['subject'], $one['said'], $one['basis'], $one['forecast']['points'] ?? null], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
            $row = StrategyRivalOutlook::query()->whateverItNeeds()->createOrFirst(['legal_entity_id' => $who->company->id, 'digest' => $digest], $one + ['strategy_party_id' => $party->id, 'worked_on' => $today->toDateString(), 'needs' => $party->needs]);

            if ($row->state === StrategyRivalOutlook::REPLACED || $row->out_of_date_since !== null) {
                $row->update(['state' => $row->state === StrategyRivalOutlook::REPLACED ? StrategyRivalOutlook::CURRENT : $row->state, 'out_of_date_since' => null]);
            }

            $stands[] = $row;
        }

        StrategyRivalOutlook::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where('state', StrategyRivalOutlook::CURRENT)
            ->whereKeyNot(array_map(static fn (StrategyRivalOutlook $one): int => (int) $one->id, $stands))->update(['state' => StrategyRivalOutlook::REPLACED]);

        return $stands;
    }

    /**
     * How often a price moved one way at the end of its series, without a move the other way.
     *
     * @param  non-empty-list<StrategyRivalPrice>  $prices
     * @return array{moves: int, percent: ?string, since: string, last: string, still: int, apart: int, ever: int} the day of the last move, for how many days it has stood still since, and how many lay between two moves
     */
    private static function run(array $prices): array
    {
        $moves = $ever = $way = 0;
        $from = $moved = $prices[0];

        for ($at = 1; $at < count($prices); $at++) {
            $step = bccomp((string) $prices[$at]->amount, (string) $prices[$at - 1]->amount, 6);

            if ($step === 0) {
                continue;
            }

            $ever++;

            if ($step !== $way) {
                [$way, $moves, $from] = [$step, 0, $prices[$at - 1]];
            }

            $moves++;
            $moved = $prices[$at];
        }

        $last = $prices[count($prices) - 1];

        return ['moves' => $moves, 'ever' => $ever, 'since' => $from->seen_on->toDateString(), 'last' => $moved->seen_on->toDateString(), 'still' => $moved->daysSince($last->seen_on->toDateString()),
            'apart' => $moves === 0 ? 0 : (int) ceil($from->daysSince($moved->seen_on->toDateString()) / $moves), 'percent' => ComparablePrices::percent(Money::of((string) $from->amount, $from->currency), Money::of((string) $last->amount, $last->currency))];
    }

    /**
     * The list prices of the market, seller and currency seen most often: two shops of one competitor are two lines.
     *
     * @param  Collection<int, StrategyRivalPrice>  $prices
     * @return list<StrategyRivalPrice>
     */
    private static function oneLine(Collection $prices): array
    {
        $lines = $prices->where('kind', StrategyRivalPrice::LIST)->groupBy(static fn (StrategyRivalPrice $one): string => $one->currency.'|'.$one->place.'|'.$one->seller.'|'.$one->tax);

        return $lines->isEmpty() ? [] : $lines->sortByDesc(static fn (Collection $one): int => $one->count())->first()->unique(static fn (StrategyRivalPrice $one): string => $one->seen_on->toDateString().'|'.($one->doubts === [] ? '' : 'odd'))->values()->all();
    }

    /**
     * The first day of each campaign that was seen to begin. An offer that stands on every look is one that went
     * on, however far the looks are apart: another begins only after somebody saw the article without one.
     *
     * @param  Collection<int, Collection<int, StrategyRivalPrice>>  $prices
     * @return list<string>
     */
    private static function campaigns(Collection $prices, string $today): array
    {
        $spells = [];

        foreach ($prices->flatten(1)->groupBy(static fn (StrategyRivalPrice $one): string => $one->strategy_rival_item_id.'|'.$one->place.'|'.$one->seller) as $line) {
            $spell = null;

            foreach ($line->groupBy(static fn (StrategyRivalPrice $one): string => $one->seen_on->toDateString())->sortKeys() as $day => $look) {
                $offer = $look->where('kind', StrategyRivalPrice::OFFER);

                if ($offer->isEmpty()) {
                    $look->where('kind', StrategyRivalPrice::LIST)->isEmpty() || $spell = self::closed($spells, $spell);

                    continue;
                }

                $offer = $offer->first(static fn (StrategyRivalPrice $one): bool => $one->doubts === []);

                // One that is only announced has not begun, and one that does not fit is not known to be one.
                if ($offer === null || $offer->valid_from?->toDateString() > $today) {
                    continue;
                }

                $begins = ($offer->valid_from ?? $offer->seen_on)->toDateString();

                // The last one was over by its own words before this one begins by its own.
                if ($spell !== null && $offer->valid_from !== null && $spell['until'] !== null && $begins > $spell['until']) {
                    $spell = self::closed($spells, $spell);
                }

                $spell = ['from' => $spell['from'] ?? $begins, 'to' => max((string) $day, $begins), 'until' => $offer->valid_until?->toDateString()];
            }

            self::closed($spells, $spell);
        }

        usort($spells, static fn (array $a, array $b): int => $a['from'] <=> $b['from']);
        $starts = [];
        $over = null;

        foreach ($spells as ['from' => $from, 'to' => $to]) {
            if ($over === null || ($from > $over && CarbonImmutable::parse($over)->diffInDays(CarbonImmutable::parse($from), true) > self::ONE_CAMPAIGN)) {
                $starts[] = $from;
            }

            $over = max($over ?? $to, $to);
        }

        return $starts;
    }

    /**
     * @param  list<array{from: string, to: string}>  $spells
     * @param  array{from: string, to: string, until: ?string}|null  $spell
     */
    private static function closed(array &$spells, ?array $spell): null
    {
        $spell === null || $spells[] = $spell;

        return null;
    }

    /**
     * The month in which campaigns began in several years, where no other month has as many and at least half of
     * all of them began in it.
     *
     * @param  list<string>  $starts
     */
    private static function season(array $starts): ?int
    {
        $years = [];

        foreach ($starts as $day) {
            $years[(int) substr($day, 5, 2)][substr($day, 0, 4)] = true;
        }

        $years = array_map(count(...), $years);
        arsort($years);
        [$most, $next] = [...array_values($years), 0, 0];

        return $most >= 2 && $most > $next && 2 * $most >= count($starts) ? array_key_first($years) : null;
    }

    /**
     * @param  array<string, mixed>  $basis
     * @param  list<Said>  $limits
     * @param  list<Said>  $instead
     * @param  array<string, mixed>|null  $forecast
     * @return array<string, mixed>
     */
    private static function one(string $kind, string $subject, ?StrategyRivalItem $item, Said $said, array $basis, array $limits, array $instead, Confidence $confidence, ?array $forecast = null, ?string $from = null, ?string $to = null): array
    {
        return [
            'strategy_rival_item_id' => $item?->id, 'kind' => $kind, 'subject' => $subject, 'said' => $said->toKept(), 'basis' => $basis, 'forecast' => $forecast,
            'limits' => Said::allToKept($limits), 'instead' => Said::allToKept($instead), 'confidence' => $confidence->toKept(), 'expected_from' => $from, 'expected_to' => $to,
        ];
    }

    /** @return array<string, mixed> */
    private static function names(StrategyParty $party, ?StrategyRivalItem $item = null): array
    {
        return ['who' => ['en' => $party->name, 'ar' => $party->name_ar ?? $party->name], ...$item === null ? [] : ['item' => ['en' => $item->name, 'ar' => $item->name_ar ?? $item->name]]];
    }

    private static function amount(StrategyRivalPrice $price): string
    {
        return Money::of((string) $price->amount, $price->currency)->toResponseString();
    }

    private static function rounded(string $amount, string $currency): string
    {
        return Money::of($amount, $currency)->rounded()->toResponseString();
    }

    private static function short(BigDecimal $number): string
    {
        return (string) $number->toScale(1, RoundingMode::HalfUp)->strippedOfTrailingZeros();
    }
}
