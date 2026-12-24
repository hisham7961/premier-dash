<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Access\EntityClock;
use App\Domain\Strategy\Parties\PartyRole;
use App\Domain\Strategy\Parties\WhatIsOurs;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Profile\Statement;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Scoring\Score;
use App\Domain\Strategy\Scoring\ScoreDesk;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyPartyRole;
use App\Models\StrategyRival;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalSighting;

/**
 * What kind of competitor somebody is, worked out from how much the two overlap: in what is offered, where,
 * to whom, through which channels and at which price.
 *
 * A part nobody knows stays unknown and lowers what the answer rests on. What a person said is never changed.
 */
final readonly class PeerFit
{
    public const MODEL = 'rivals.peer_fit';

    /** Every tenth percent and more of the catalogue in common, and they offer what we offer. */
    private const SHARES_THE_CATALOGUE = 10;

    public function __construct(private ScoreDesk $scores, private RivalBook $book, private OurOffers $offers, private Comparison $comparison, private EntityClock $clock) {}

    public function work(Knowledge $who, StrategyParty $party): StrategyRival
    {
        $rival = $this->book->rival($who, $party);
        [$exact, $substitutes, $items] = $this->matched($who, $party);
        $markets = self::share(OurMarkets::of($who), $party->markets);
        $catalogue = $items === 0 || $this->offers->of($who) === [] ? null : intdiv(100 * ($exact + $substitutes), $items);
        $unknown = static fn (string $part): Said => Said::of('strategy_rivals.fit.unknown.'.$part);

        $score = $this->scores->work(self::MODEL, [
            'catalogue' => $catalogue === null ? $unknown('catalogue') : (string) $catalogue,
            'market' => $markets === null ? $unknown('market') : (string) $markets,
            'customers' => (string) ($customers = self::share(self::names($who->segments()), $this->seen($party, ['segment']))) ?: ($customers === 0 ? '0' : $unknown('customers')),
            'channels' => (string) ($channels = self::share(self::channels($who), $this->kindsOfChannel($party))) ?: ($channels === 0 ? '0' : $unknown('channels')),
            'price' => $this->priceNearness($who, $party) ?? $unknown('price'),
        ], $who->company);
        [$kind, $because] = self::kind($catalogue, $exact, $substitutes, $markets, $customers);
        $kept = $rival->score !== null && self::isTheSame($rival->score->parts, $score) ? $rival->score : $this->scores->keep($score, $who, $party, $party->needs);

        $rival->update(['worked_kind' => $kind, 'worked_because' => Said::allToKept($because), 'fit_score_id' => $kept->id, 'profile_version_id' => $who->versionId, 'out_of_date_since' => null]);
        StrategyPartyRole::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where('role', PartyRole::COMPETITOR)->update(['fit_score_id' => $kept->id]);

        return $rival;
    }

    /** @return array{?string, list<Said>} */
    private static function kind(?int $catalogue, int $exact, int $substitutes, ?int $markets, ?int $customers): array
    {
        $offersWhatWeOffer = $exact > 0 || ($catalogue ?? 0) >= self::SHARES_THE_CATALOGUE;
        $because = static fn (string ...$keys): array => array_map(static fn (string $one): Said => Said::of('strategy_rivals.fit.because.'.$one), $keys);

        return match (true) {
            $catalogue === null => [null, $because('nothing_to_compare')],
            $markets === null => [$offersWhatWeOffer ? null : StrategyRival::INDIRECT, $because($offersWhatWeOffer ? 'same_offers_place_unknown' : 'other_offers')],
            $offersWhatWeOffer && $markets > 0 => $exact > 0 || $substitutes >= 3
                ? [StrategyRival::DIRECT, $because('same_offers', 'same_markets')]
                : [StrategyRival::INDIRECT, $because('only_substitutes', 'same_markets')],
            $offersWhatWeOffer => [StrategyRival::ASPIRATIONAL, $because('same_offers', 'other_markets')],
            ($customers ?? 0) > 0 || $markets > 0 => [StrategyRival::INDIRECT, $because('other_offers', $markets > 0 ? 'same_markets' : 'same_customers')],
            default => [null, $because('nothing_in_common')],
        };
    }

    /** @return array{int, int, int} items that are the same as ours, that stand instead of ours, and all */
    private function matched(Knowledge $who, StrategyParty $party): array
    {
        $offers = $this->offers->of($who);
        $items = StrategyRivalItem::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->whereNull('gone_since');
        $matches = StrategyItemMatch::query()->whateverItNeeds()->whereIn('strategy_rival_item_id', (clone $items)->select('id'))->where('verdict', '!=', StrategyItemMatch::REFUSED)
            ->with('item')->get()
            // What was decided about something else says nothing of what stands there now.
            ->reject(static fn (StrategyItemMatch $one): bool => isset($offers[$one->offer_key]) && ItemMatches::isToBeLookedAtAgain($one, $offers[$one->offer_key]))
            ->groupBy('strategy_rival_item_id');
        $exact = $matches->filter(static fn ($of): bool => $of->contains('verdict', StrategyItemMatch::EXACT))->count();

        return [$exact, $matches->count() - $exact, $items->count()];
    }

    /** A hundred where their prices are ours, nought where they are twice as far. */
    private function priceNearness(Knowledge $who, StrategyParty $party): ?string
    {
        $offers = $this->offers->of($who);
        [$currency, $companyId] = $this->offers->money($who);
        $matches = StrategyItemMatch::query()->whateverItNeeds()->with(['item' => static fn ($item) => $item->whateverItNeeds()])->where('verdict', '!=', StrategyItemMatch::REFUSED)
            ->whereHas('item', static fn ($item) => $item->whateverItNeeds()->where('strategy_party_id', $party->id)->whereNull('gone_since'))->limit(200)->get();
        $today = $this->clock->today($who->company)->toDateString();
        $looks = Comparison::looks($matches->pluck('strategy_rival_item_id')->unique()->values()->all());
        $apart = [];

        foreach ($matches as $match) {
            $offer = $offers[$match->offer_key] ?? null;
            $match->item->setRelation('party', $party);
            $prices = $offer === null ? [] : Comparison::chosen($looks[(int) $match->strategy_rival_item_id] ?? [], $today, $offer->price?->place);
            $pair = $offer === null ? null : $this->comparison->judged($offer, $match, $prices, StrategyRivalPrice::LIST, $currency, $companyId, $today)['pair'];

            if ($pair?->percent !== null) {
                $apart[] = (int) round((int) ltrim(strtok($pair->percent, '.'), '-'));
            }
        }

        if ($apart === []) {
            return null;
        }

        sort($apart);

        return (string) max(0, 100 - $apart[intdiv(count($apart), 2)]);
    }

    /** @param  list<string>  $kinds @return list<string> */
    private function seen(StrategyParty $party, array $kinds): array
    {
        return StrategyRivalSighting::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->whereIn('kind', $kinds)->whereNull('gone_since')->pluck('value')
            ->map(static fn (string $one): string => OfferMatcher::fold($one))->unique()->values()->all();
    }

    /** @return list<string> the networks and ways to sell, and not the single address */
    private function kindsOfChannel(StrategyParty $party): array
    {
        return array_values(array_unique(array_map(self::channel(...), StrategyRivalSighting::query()->whateverItNeeds()->where('strategy_party_id', $party->id)
            ->whereIn('kind', ['channel', 'distribution'])->whereNull('gone_since')->pluck('value')->all())));
    }

    /** @return list<string> */
    private static function channels(Knowledge $who): array
    {
        return array_values(array_unique(array_map(self::channel(...), array_filter(array_map(
            static fn (Statement $one): ?string => $one->saysSomething() ? (is_array($one->value) ? $one->value['address'] ?? $one->value['name'] ?? null : (string) $one->value) : null, $who->channels(),
        )))));
    }

    private static function channel(string $said): string
    {
        $host = preg_match('#^https?://#', $said) === 1 ? (string) preg_replace('/^www\./', '', (string) parse_url($said, PHP_URL_HOST)) : '';

        return $host === '' ? OfferMatcher::fold($said) : explode('.', $host)[0];
    }

    /**
     * @param  list<Statement>  $said
     * @return list<string>
     */
    private static function names(array $said): array
    {
        return array_values(array_unique(array_merge([], ...array_map(static fn (Statement $one): array => $one->saysSomething()
            ? WhatIsOurs::folded(is_array($one->value) ? [$one->value['name'] ?? null, $one->value['name_ar'] ?? null] : [(string) $one->value]) : [], $said))));
    }

    /**
     * How many of a hundred of ours are theirs as well, or null where one side says nothing.
     *
     * @param  list<string>  $ours
     * @param  list<string>  $theirs
     */
    private static function share(array $ours, array $theirs): ?int
    {
        return $ours === [] || $theirs === [] ? null : intdiv(100 * count(array_intersect($ours, $theirs)), count($ours));
    }

    /** @param  list<array<string, mixed>>  $before */
    private static function isTheSame(array $before, Score $now): bool
    {
        $values = static fn (array $parts): array => array_column($parts, 'value', 'key');

        return $values($before) == $values(array_map(static fn ($one): array => $one->toKept(), $now->parts));
    }
}
