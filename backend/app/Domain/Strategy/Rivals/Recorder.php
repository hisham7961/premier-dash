<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Intelligence\Comparable\ComparablePrices;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Money\Money;
use App\Domain\Research\Observation;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Evidence\EvidenceDraft;
use App\Domain\Strategy\Evidence\EvidenceKind;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Domain\Strategy\Standing;
use App\Models\StrategyEvidence;
use App\Models\StrategyParty;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalSighting;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes down what one look at a competitor brought, and notices what is different from the look before.
 *
 * One of them is made for one look on one day. Nothing is told to be new on the first look at a page: what
 * stood there all along was only never read.
 */
final class Recorder
{
    /** A change that was seen longer ago than this belongs to the history, and nobody is told of it as of something new. */
    public const NEWS_DAYS = 14;

    /** So many of the last ratings, versions or states of other pages are asked whether they say the same. */
    private const OTHERS = 50;

    /** The ways a price is told to have moved. */
    private const MOVES = ['price_up', 'price_down', 'offer_started', 'offer_deeper', 'price_money', 'price_terms'];

    /** @var list<array{kind: string, dimension: string, nature: string, item: ?StrategyRivalItem, was: ?array, is: ?array, percent: ?string, place: ?string, was_seen_on: ?string, on: string, is_news: bool, notes: list<Said>, instead_of: ?StrategyRivalChange, said: Said, evidence: ?StrategyEvidence}> */
    private array $changes = [];

    /** @var array<int, StrategyRivalItem> */
    private array $touched = [];

    /** @param  bool  $tellsNews  false on the first look, and where only our own reading of a page changed */
    public function __construct(
        private readonly EvidenceDesk $evidence,
        private readonly Knowledge $who,
        private readonly StrategyParty $party,
        private readonly StrategyRival $rival,
        private readonly string $day,
        private readonly string $today,
        private readonly bool $tellsNews,
        private readonly ?string $currency,
        private readonly ?int $companyId,
        private readonly ?StrategyRivalPage $page = null,
        private readonly ?User $by = null,
        private readonly ?string $address = null,
    ) {}

    public function item(ItemDraft $draft, ?Observation $seen = null): StrategyRivalItem
    {
        $item = Items::known($this->party, $draft, $this->page?->id);

        if ($item === null) {
            $item = StrategyRivalItem::query()->create($this->its(withPerson: true) + [
                'strategy_party_id' => $this->party->id, 'strategy_rival_page_id' => $this->page?->id, 'kind' => $draft->kind,
                'name' => mb_substr($draft->name, 0, 500), 'name_ar' => $draft->nameAr, 'folded' => Items::folded($draft->name),
                'brand' => $draft->brand, 'category' => $draft->category, 'identifiers' => $draft->identifiers,
                'measure_kind' => $draft->measure?->kind, 'measure_amount' => $draft->measure?->amount, 'pack' => $draft->measure?->pack,
                'period' => $draft->period, 'features' => $draft->features, 'limits' => $draft->limits, 'address' => $draft->address,
                'first_seen_on' => $this->day, 'last_seen_on' => $this->day,
            ]);
            $evidence = $this->rest($item, $seen, $draft->name);
            $this->note('item_new', SightingKinds::PRODUCT, $item, null, ['value' => $item->name], ['item' => $item->name], $evidence);

            return $this->touched[$item->id] = $item;
        }

        $wasGoneSince = $item->gone_since?->toDateString();
        // A list that was never read has no first entry that is new.
        $new = $item->features === [] ? [] : array_values(array_diff($draft->features, $item->features));
        $gone = $draft->features === [] ? [] : array_values(array_diff($item->features, $draft->features));
        $limits = $draft->limits !== [] && $draft->limits !== $item->limits ? [$item->limits, $draft->limits] : null;
        $isNewer = $this->day >= $item->last_seen_on->toDateString();

        $item->fill([
            'strategy_rival_page_id' => $this->page?->id ?? $item->strategy_rival_page_id,
            'name_ar' => $item->name_ar ?? $draft->nameAr, 'brand' => $item->brand ?? $draft->brand, 'category' => $draft->category ?? $item->category,
            'identifiers' => $draft->identifiers + $item->identifiers, 'address' => $item->address ?? $draft->address,
            ...$isNewer ? ['features' => $draft->features === [] ? $item->features : $draft->features, 'limits' => $draft->limits === [] ? $item->limits : $draft->limits, 'gone_since' => null] : [],
            'first_seen_on' => min($this->day, $item->first_seen_on->toDateString()), 'last_seen_on' => max($this->day, $item->last_seen_on->toDateString()),
        ])->save();

        if ($isNewer && $wasGoneSince !== null) {
            $this->note('item_back', SightingKinds::PRODUCT, $item, ['value' => $wasGoneSince], ['value' => $this->day], ['item' => $item->name], $this->rest($item, $seen, $draft->name), wasSeenOn: $wasGoneSince);
        }

        if ($isNewer && $new !== []) {
            $this->note('feature_new', SightingKinds::TECHNOLOGY, $item, null, ['values' => $new], ['item' => $item->name, 'count' => count($new)], $this->rest($item, $seen, implode(', ', $new)));
        }

        if ($isNewer && $gone !== []) {
            $this->note('feature_gone', SightingKinds::TECHNOLOGY, $item, ['values' => $gone], null, ['item' => $item->name, 'count' => count($gone)], $this->rest($item, $seen, implode(', ', $gone)));
        }

        if ($isNewer && $limits !== null && $limits[0] !== []) {
            $this->note('limits', SightingKinds::PRODUCT, $item, ['values' => $limits[0]], ['values' => $limits[1]], ['item' => $item->name], $this->rest($item, $seen, $draft->name));
        }

        return $this->touched[$item->id] = $item;
    }

    public function price(StrategyRivalItem $item, PriceDraft $draft, ?Observation $seen = null): StrategyRivalPrice
    {
        $place = $draft->place ?? $this->theirOnlyMarket();
        // A shop that names itself as the seller is the shop, by whichever of its names.
        $names = array_map(OfferMatcher::fold(...), array_filter([$this->party->name, $this->party->name_ar, ...$this->party->aliases]));
        $seller = in_array(OfferMatcher::fold($draft->seller), ['', ...$names], true) ? null : $draft->seller;
        $terms = [
            'tax' => $draft->tax ?? $this->rival->holdsFor('tax'), 'shipping' => $draft->shipping ?? $this->rival->holdsFor('shipping'),
        ];
        $before = $this->pricesBefore($item, $place, $seller, $this->day);
        [$worth, $age] = $this->worth($draft->amount);
        $price = StrategyRivalPrice::query()->createOrFirst([
            'strategy_rival_item_id' => $item->id, 'kind' => $draft->kind, 'amount' => (string) $draft->amount->amount, 'currency' => $draft->amount->currency,
            'seen_on' => $this->day, 'place' => $place, 'seller' => $seller,
        ], $this->its(withPerson: true) + $terms + [
            'valid_from' => $draft->validFrom, 'valid_until' => $draft->validUntil,
            'shipping_amount' => $draft->shippingAmount === null ? null : (string) $draft->shippingAmount->amount,
            'base_currency' => $worth?->currency, 'base_amount' => $worth === null ? null : (string) $worth->amount, 'rate_age' => $age,
            'doubts' => $draft->doubts, 'research_observation_id' => $seen?->id,
        ]);

        $this->stoodThere($item);

        if ($price->wasRecentlyCreated) {
            $evidence = $this->rest($price, $seen, $draft->amount->toResponseString().' '.$draft->amount->currency);
            $this->takeIntoTheSeries($item, $price, $before, $evidence);
        }

        return $price;
    }

    /** Whoever sees a price sees the item it belongs to. */
    private function stoodThere(StrategyRivalItem $item): void
    {
        $item->update([
            'first_seen_on' => min($this->day, $item->first_seen_on->toDateString()), 'last_seen_on' => max($this->day, $item->last_seen_on->toDateString()),
            'gone_since' => $item->gone_since === null || $this->day >= $item->gone_since->toDateString() ? null : $item->gone_since,
        ]);
    }

    /** After every price of an item was written: an offer that stood there before and no longer does. */
    public function offerHasEnded(StrategyRivalItem $item, StrategyRivalPrice $list): void
    {
        $before = $this->pricesBefore($item, $list->place, $list->seller, $this->day);
        $offer = $before[StrategyRivalPrice::OFFER] ?? null;

        if ($offer !== null && $offer->currency === $list->currency) {
            $this->note('offer_ended', SightingKinds::PRICE, $item, self::asSaid($offer), self::asSaid($list), ['item' => $item->name], $this->evidenceOf($list), wasSeenOn: $offer->seen_on->toDateString());
        }
    }

    public function sighting(SightingDraft $draft, ?StrategyRivalItem $item = null, ?Observation $seen = null): StrategyRivalSighting
    {
        $isOne = SightingKinds::isOneAtATime($draft->kind);
        $before = StrategyRivalSighting::query()->whateverItNeeds()->where('strategy_party_id', $this->party->id)->where('strategy_rival_item_id', $item?->id)
            ->where('kind', $draft->kind)->where('topic', $draft->topic)
            ->when($isOne, static fn ($some) => $some->where('place', $draft->place))
            ->when(! $isOne, static fn ($some) => $some->whereRaw('lower(value) = lower(?)', [$draft->value]))
            ->orderByDesc('last_seen_on')->orderByDesc('id');
        $isSame = static fn (StrategyRivalSighting $one): bool => $one->value === $draft->value && ($draft->number === null || bccomp((string) $one->number, $draft->number, 6) === 0) && (int) $one->sample === (int) $draft->sample;
        // Two sites of one competitor each say their own of it, so what a page says is laid beside what that page said before. What it only says like another one is seen once.
        $last = ! $isOne || $item !== null ? $before->first()
            : (clone $before)->where('strategy_rival_page_id', $this->page?->id)->first() ?? $before->limit(self::OTHERS)->get()->unique('strategy_rival_page_id')->first($isSame);

        if ($last !== null && $isSame($last)) {
            $last->update(['last_seen_on' => max($this->day, $last->last_seen_on->toDateString()), 'seen_on' => min($this->day, $last->seen_on->toDateString()), 'gone_since' => null, 'valid_until' => $draft->validUntil ?? $last->valid_until]);

            return $last;
        }

        $sighting = StrategyRivalSighting::query()->create($this->its(withPerson: true) + [
            'strategy_party_id' => $this->party->id, 'strategy_rival_item_id' => $item?->id, 'strategy_rival_page_id' => $this->page?->id,
            'kind' => $draft->kind, 'dimension' => SightingKinds::dimensionOf($draft->kind), 'value' => mb_substr($draft->value, 0, 4000), 'topic' => $draft->topic,
            'number' => $draft->number, 'unit' => $draft->unit, 'sample' => $draft->sample, 'place' => $draft->place, 'nature' => $draft->nature,
            'address' => $draft->address ?? $this->address, 'happened_on' => $draft->happenedOn, 'published_on' => $draft->publishedOn, 'valid_until' => $draft->validUntil,
            'seen_on' => $this->day, 'last_seen_on' => $this->day, 'doubts' => $draft->doubts, 'research_observation_id' => $seen?->id,
        ]);
        $evidence = $this->rest($sighting, $seen, $draft->value);
        $percent = $isOne && $last !== null ? self::movement($draft, $last) : null;
        // What stood there before the last look says nothing about what stands there now.
        $isOlder = $isOne && $last !== null && $last->last_seen_on->toDateString() > $this->day;

        if (! $isOlder && in_array($draft->kind, SightingKinds::NEWS, true) && (! $isOne || $last !== null) && ($draft->kind !== 'rating' || $percent !== null)) {
            $this->note(
                $draft->kind, SightingKinds::dimensionOf($draft->kind), $item, $last === null || ! $isOne ? null : ['value' => $last->value, 'sample' => $last->sample],
                ['value' => $draft->value, 'sample' => $draft->sample], ['item' => $item?->name ?? $this->party->name, 'value' => SightingKinds::said($draft->kind, $draft->value)],
                $evidence, percent: $percent, place: $draft->place, wasSeenOn: $isOne ? $last?->last_seen_on->toDateString() : null,
            );
        }

        return $sighting;
    }

    /** Something that stood on a page the last time and is not there now. */
    public function gone(StrategyRivalItem $item): void
    {
        $item->update(['gone_since' => $this->day]);
        $this->note('item_gone', SightingKinds::PRODUCT, $item, ['value' => $item->last_seen_on->toDateString()], null, ['item' => $item->name], null, wasSeenOn: $item->last_seen_on->toDateString());
    }

    /** @return array<int, StrategyRivalItem> what this look brought, by number */
    public function touched(): array
    {
        return $this->touched;
    }

    /**
     * Writes the changes down, once each. Whether an item stands beside one of ours has to be known by then.
     *
     * @return list<StrategyRivalChange> only those that were not written before
     */
    public function finish(): array
    {
        $beside = ItemMatches::besideOurs(array_map(static fn (array $one): int => (int) $one['item']?->id, $this->changes));
        $markets = $this->ourMarkets();
        $written = [];

        foreach ($this->changes as $one) {
            $isOurMarket = $one['place'] !== null && in_array($one['place'], $markets, true);
            $weight = Weight::of($one['kind'], $one['percent'], isset($beside[(int) $one['item']?->id]), $isOurMarket);
            $digest = self::digest((int) $this->party->id, $one['item']?->id, $one['kind'], $one['was'], $one['is'], $one['on']);
            $says = [
                'kind' => $one['kind'], 'nature' => $one['nature'],
                'was' => $one['was'], 'is' => $one['is'], 'percent' => $one['percent'], 'weight' => $one['nature'] === StrategyRivalChange::ANOMALY ? StrategyRivalChange::MINOR : $weight->step,
                'because' => Said::allToKept([...$one['notes'], ...$one['nature'] === StrategyRivalChange::ANOMALY ? [Said::of('strategy_rivals.weight.in_doubt')] : $weight->because]),
                'said' => $one['said']->toKept(), 'was_seen_on' => $one['was_seen_on'], 'seen_on' => $one['on'],
            ];
            $change = StrategyRivalChange::query()->whateverItNeeds()->where('digest', $digest)->first();

            // The same movement, of which more is known by now. Whoever was told of it was told once.
            if ($change === null && $one['instead_of'] !== null) {
                $one['instead_of']->update($says + ['digest' => $digest]);
                $one['evidence'] === null || $this->evidence->attach($one['instead_of'], $one['evidence'], EvidenceKind::SUPPORTS);

                continue;
            }

            $change ??= StrategyRivalChange::query()->createOrFirst(['legal_entity_id' => $this->who->company->id, 'digest' => $digest], $this->its() + $says + [
                'strategy_party_id' => $this->party->id, 'strategy_rival_item_id' => $one['item']?->id, 'dimension' => $one['dimension'], 'is_news' => $one['is_news'] && $this->isOfToday($one),
            ]);

            if ($change->wasRecentlyCreated) {
                $one['evidence'] === null || $this->evidence->attach($change, $one['evidence'], EvidenceKind::SUPPORTS);
                $written[] = $change;
            }
        }

        $this->changes = [];

        return $written;
    }

    /**
     * Says what moved since the look before. Where a later look is known already, the same movement is not told
     * a second time: it was only seen earlier than anybody knew, or it came in two steps.
     *
     * @param  array<string, StrategyRivalPrice>  $before
     */
    private function takeIntoTheSeries(StrategyRivalItem $item, StrategyRivalPrice $price, array $before, ?StrategyEvidence $evidence): void
    {
        if (! $this->tellsNews) {
            return;
        }

        $now = $this->moved($item, $price, $before, $evidence, $this->day);

        foreach ($price->doubts === [] ? $this->nextLook($item, $price->place, $price->seller) : [] as $later) {
            $on = $later->seen_on->toDateString();
            $then = $this->moved($item, $later, $this->pricesBefore($item, $price->place, $price->seller, $on), $this->evidenceOf($later), $on);
            $known = $this->toldOf($item, $later, array_filter([$this->day, array_first($before)?->seen_on->toDateString()]));

            if ($then !== null) {
                $this->changes[] = ['is_news' => false, 'instead_of' => $known] + $then;
            } elseif ($known !== null && $now !== null && $known->is == $now['is']) {
                $now['instead_of'] = $known;
            }
        }

        $now === null || $this->changes[] = $now;
    }

    /**
     * What moved from the look before to this price, or null where nothing did.
     *
     * @param  array<string, StrategyRivalPrice>  $before
     * @return array<string, mixed>|null
     */
    private function moved(StrategyRivalItem $item, StrategyRivalPrice $price, array $before, ?StrategyEvidence $evidence, string $on): ?array
    {
        $was = $before[$price->kind] ?? null;
        $from = $was ?? ($price->kind === StrategyRivalPrice::OFFER ? $before[StrategyRivalPrice::LIST] ?? null : null);

        if ($from === null || ($was === null && $from->currency !== $price->currency)) {
            return null;
        }

        $say = fn (string $kind, array $words = [], ?string $percent = null, array $notes = []): array => $this->told(
            $kind, SightingKinds::PRICE, $item, self::asSaid($from), self::asSaid($price), ['item' => $item->name, ...$words], $evidence, percent: $percent,
            nature: $price->doubts !== [] ? StrategyRivalChange::ANOMALY : StrategyRivalChange::OBSERVED, wasSeenOn: $from->seen_on->toDateString(), on: $on, notes: $notes,
        );

        if ($from->currency !== $price->currency) {
            return $say('price_money');
        }

        $isTaxKnown = $from->tax !== 'unknown' && $price->tax !== 'unknown';

        // How far a price with tax stands from one without it is not known here.
        if ($isTaxKnown && $from->tax !== $price->tax) {
            return $say('price_terms', ['was' => Said::of('strategy_rivals.tax.'.$from->tax), 'is' => Said::of('strategy_rivals.tax.'.$price->tax)]);
        }

        $moved = self::money($price)->compareTo(self::money($from));

        if ($moved === 0 || ($was === null && $moved > 0)) {
            return null;
        }

        $percent = ComparablePrices::percent(self::money($from), self::money($price));

        return $say(match (true) {
            $was === null => 'offer_started',
            $price->kind === StrategyRivalPrice::OFFER && $moved < 0 => 'offer_deeper',
            $moved > 0 => 'price_up',
            default => 'price_down',
        }, ['percent' => self::shown($percent)], $percent, $from->tax === $price->tax ? [] : [Said::of('strategy_rivals.weight.tax_became_known')]);
    }

    /**
     * The last price of each kind before a day, as long as all of one look belong together: an offer that was
     * not there on the last look is over.
     *
     * @return array<string, StrategyRivalPrice>
     */
    private function pricesBefore(StrategyRivalItem $item, ?string $place, ?string $seller, string $day): array
    {
        $prices = $this->line($item, $place, $seller)->where('seen_on', '<', $day)->orderByDesc('seen_on')->orderByDesc('id')->limit(20)->get();
        $last = $prices->first()?->seen_on->toDateString();

        return $prices->filter(static fn (StrategyRivalPrice $one): bool => $one->seen_on->toDateString() === $last)->keyBy('kind')->all();
    }

    /** @return list<StrategyRivalPrice> what the first look after this day found there, where one is known */
    private function nextLook(StrategyRivalItem $item, ?string $place, ?string $seller): array
    {
        $prices = $this->line($item, $place, $seller)->where('seen_on', '>', $this->day)->orderBy('seen_on')->orderBy('id')->limit(20)->get();
        $next = $prices->first()?->seen_on->toDateString();

        return $prices->filter(static fn (StrategyRivalPrice $one): bool => $one->seen_on->toDateString() === $next)->values()->all();
    }

    /** @return Builder<StrategyRivalPrice> what was seen of it in one place at one seller, and fits the rest */
    private function line(StrategyRivalItem $item, ?string $place, ?string $seller): Builder
    {
        return StrategyRivalPrice::query()->whateverItNeeds()->where('strategy_rival_item_id', $item->id)->where('place', $place)->where('seller', $seller)->whereJsonLength('doubts', 0);
    }

    /**
     * The change that was written of a price when only the looks before it were known.
     *
     * @param  list<string>  $since  the days it may have been told to have moved since
     */
    private function toldOf(StrategyRivalItem $item, StrategyRivalPrice $price, array $since): ?StrategyRivalChange
    {
        return StrategyRivalChange::query()->whateverItNeeds()->where('strategy_rival_item_id', $item->id)->whereIn('kind', self::MOVES)
            ->where('seen_on', $price->seen_on->toDateString())->whereIn('was_seen_on', $since)->orderBy('id')->get()
            ->first(static fn (StrategyRivalChange $one): bool => $one->is == self::asSaid($price));
    }

    /**
     * Whether it is new to anybody: it is of the last look at the item, and of these days.
     *
     * @param  array<string, mixed>  $one
     */
    private function isOfToday(array $one): bool
    {
        return $one['on'] >= CarbonImmutable::parse($this->today)->subDays(self::NEWS_DAYS)->toDateString()
            && ($one['item'] === null || $one['on'] >= $one['item']->last_seen_on->toDateString());
    }

    /** @return array{?Money, ?int} what it was worth on that day in the money of the company, and how old the rate was */
    private function worth(Money $amount): array
    {
        if ($this->currency === null) {
            return [null, null];
        }

        $rates = CurrencyConverter::make();
        $day = CarbonImmutable::parse($this->day);

        try {
            return [$rates->convertAtOneTable($amount, $this->currency, $day, $this->companyId), $rates->conversionAgeDays($amount->currency, $this->currency, $day, $this->companyId)];
        } catch (MissingExchangeRateException) {
            return [null, null];
        }
    }

    private function rest(Model $record, ?Observation $seen, string $words): ?StrategyEvidence
    {
        $draft = match (true) {
            $seen !== null => EvidenceDraft::ofObservation($seen),
            $this->by !== null => new EvidenceDraft(
                EvidenceKind::STATEMENT, ['text' => $words, 'by' => (int) $this->by->id, 'address' => $this->address], Standing::OWNER_STATED,
                happenedFrom: $this->day, limitations: [Said::of('strategy_rivals.entered_by_a_person')],
            ),
            default => null,
        };

        if ($draft === null) {
            return null;
        }

        $evidence = $this->evidence->keep($this->who->company, $draft);
        $this->evidence->attach($record, $evidence, EvidenceKind::SUPPORTS);

        return $evidence;
    }

    private function evidenceOf(StrategyRivalPrice $price): ?StrategyEvidence
    {
        return StrategyEvidence::query()->whateverItNeeds()->whereIn('id', static fn ($of) => $of->select('strategy_evidence_id')->from('strategy_evidence_links')
            ->where('legal_entity_id', $price->legal_entity_id)->where('record_type', $price->getTable())->where('record_id', $price->id))->first();
    }

    /**
     * @param  array<string, mixed>|null  $was
     * @param  array<string, mixed>|null  $is
     * @param  array<string, mixed>  $words
     */
    private function note(string $kind, string $dimension, ?StrategyRivalItem $item, ?array $was, ?array $is, array $words, ?StrategyEvidence $evidence, ?string $percent = null, ?string $place = null, ?string $wasSeenOn = null): void
    {
        if ($this->tellsNews) {
            $this->changes[] = $this->told($kind, $dimension, $item, $was, $is, $words, $evidence, $percent, $place, StrategyRivalChange::OBSERVED, $wasSeenOn, $this->day);
        }
    }

    /**
     * @param  array<string, mixed>|null  $was
     * @param  array<string, mixed>|null  $is
     * @param  array<string, mixed>  $words
     * @param  list<Said>  $notes  what weakens it
     * @return array<string, mixed>
     */
    private function told(string $kind, string $dimension, ?StrategyRivalItem $item, ?array $was, ?array $is, array $words, ?StrategyEvidence $evidence, ?string $percent = null, ?string $place = null, string $nature = StrategyRivalChange::OBSERVED, ?string $wasSeenOn = null, ?string $on = null, array $notes = []): array
    {
        return [
            'kind' => $kind, 'dimension' => $dimension, 'nature' => $nature, 'item' => $item, 'was' => $was, 'is' => $is, 'percent' => $percent, 'place' => $place,
            'was_seen_on' => $wasSeenOn, 'on' => $on ?? $this->day, 'is_news' => true, 'notes' => $notes, 'instead_of' => null, 'evidence' => $evidence,
            'said' => Said::of('strategy_rivals.changes.'.$kind, ['who' => ['en' => $this->party->name, 'ar' => $this->party->name_ar ?? $this->party->name], ...$words]),
        ];
    }

    /**
     * What makes a change the same change. What the database gave back has its keys in an order of its own.
     *
     * @param  array<string, mixed>|null  $was
     * @param  array<string, mixed>|null  $is
     */
    public static function digest(int $partyId, ?int $itemId, string $kind, ?array $was, ?array $is, string $on): string
    {
        $written = static fn (?array $one): ?array => $one === null ? null : array_replace(array_intersect_key(array_flip(['price_kind', 'amount', 'currency', 'value', 'sample', 'values']), $one), $one);

        return hash('sha256', json_encode([$partyId, $itemId, $kind, $written($was), $written($is), $on], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    }

    /** @return list<string> */
    private function ourMarkets(): array
    {
        return OurMarkets::of($this->who);
    }

    /** Prices of somebody who sells in one country are prices of that country. */
    private function theirOnlyMarket(): ?string
    {
        return count($this->party->markets) === 1 ? $this->party->markets[0] : null;
    }

    /** A rating says something where enough people stand behind both, and only a tenth of its scale on. */
    private static function movement(SightingDraft $now, StrategyRivalSighting $last): ?string
    {
        if ($now->kind !== 'rating' || $now->number === null || $last->number === null || bccomp((string) $last->number, '0', 6) <= 0
            || min((int) $now->sample, (int) $last->sample) < SightingKinds::LEAST_OPINIONS || $now->unit !== $last->unit) {
            return null;
        }

        $percent = bcdiv(bcmul(bcsub($now->number, (string) $last->number, 6), '100', 6), (string) $last->number, 2);

        return bccomp(ltrim($percent, '-'), '3', 2) >= 0 ? $percent : null;
    }

    private static function money(StrategyRivalPrice $price): Money
    {
        return Money::of((string) $price->amount, $price->currency);
    }

    /** @return array<string, mixed> */
    private static function asSaid(StrategyRivalPrice $price): array
    {
        return ['price_kind' => $price->kind, 'amount' => self::money($price)->toResponseString(), 'currency' => $price->currency];
    }

    private static function shown(?string $percent): string
    {
        return Items::share($percent ?? '0');
    }

    /** @return array<string, mixed> */
    private function its(bool $withPerson = false): array
    {
        return ['legal_entity_id' => $this->who->company->id, 'needs' => $this->party->needs, ...$withPerson && $this->by !== null ? ['entered_by' => $this->by->id] : []];
    }
}
