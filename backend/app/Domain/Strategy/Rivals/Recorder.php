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
use Illuminate\Database\Eloquent\Model;

/**
 * Writes down what one look at a competitor brought, and notices what is different from the look before.
 *
 * One of them is made for one look on one day. Nothing is told to be new on the first look at a page: what
 * stood there all along was only never read.
 */
final class Recorder
{
    /** @var list<array{kind: string, dimension: string, nature: string, item: ?StrategyRivalItem, was: ?array, is: ?array, percent: ?string, place: ?string, was_seen_on: ?string, said: Said, evidence: ?StrategyEvidence}> */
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
        private readonly bool $tellsNews,
        private readonly ?string $currency,
        private readonly ?int $companyId,
        private readonly ?StrategyRivalPage $page = null,
        private readonly ?User $by = null,
        private readonly ?string $address = null,
    ) {}

    public function item(ItemDraft $draft, ?Observation $seen = null): StrategyRivalItem
    {
        $item = Items::known($this->party, $draft);

        if ($item === null) {
            $item = StrategyRivalItem::query()->create($this->its() + [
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
        $terms = [
            'tax' => $draft->tax ?? $this->rival->tax, 'shipping' => $draft->shipping ?? $this->rival->shipping,
        ];
        $before = $this->pricesBefore($item, $place, $draft->seller);
        [$worth, $age] = $this->worth($draft->amount);
        $price = StrategyRivalPrice::query()->createOrFirst([
            'strategy_rival_item_id' => $item->id, 'kind' => $draft->kind, 'amount' => (string) $draft->amount->amount, 'currency' => $draft->amount->currency,
            'seen_on' => $this->day, 'place' => $place, 'seller' => $draft->seller,
        ], $this->its(withPerson: true) + $terms + [
            'valid_from' => $draft->validFrom, 'valid_until' => $draft->validUntil,
            'shipping_amount' => $draft->shippingAmount === null ? null : (string) $draft->shippingAmount->amount,
            'base_currency' => $worth?->currency, 'base_amount' => $worth === null ? null : (string) $worth->amount, 'rate_age' => $age,
            'doubts' => $draft->doubts, 'research_observation_id' => $seen?->id,
        ]);

        $this->stoodThere($item);

        if ($price->wasRecentlyCreated) {
            $evidence = $this->rest($price, $seen, $draft->amount->toResponseString().' '.$draft->amount->currency);
            $this->sayWhatMoved($item, $price, $before, $evidence);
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
        $before = $this->pricesBefore($item, $list->place, $list->seller);
        $offer = $before[StrategyRivalPrice::OFFER] ?? null;

        if ($offer !== null && $offer->currency === $list->currency) {
            $this->note('offer_ended', SightingKinds::PRICE, $item, self::asSaid($offer), self::asSaid($list), ['item' => $item->name], $this->evidenceOf($list), wasSeenOn: $offer->seen_on->toDateString());
        }
    }

    public function sighting(SightingDraft $draft, ?StrategyRivalItem $item = null, ?Observation $seen = null): StrategyRivalSighting
    {
        $isOne = SightingKinds::isOneAtATime($draft->kind);
        $last = StrategyRivalSighting::query()->whateverItNeeds()->where('strategy_party_id', $this->party->id)->where('strategy_rival_item_id', $item?->id)
            ->where('kind', $draft->kind)->where('topic', $draft->topic)
            ->when($isOne, static fn ($some) => $some->where('place', $draft->place))
            ->when(! $isOne, static fn ($some) => $some->whereRaw('lower(value) = lower(?)', [$draft->value]))
            ->orderByDesc('last_seen_on')->orderByDesc('id')->first();

        if ($last !== null && $last->value === $draft->value && ($draft->number === null || bccomp((string) $last->number, $draft->number, 6) === 0) && (int) $last->sample === (int) $draft->sample) {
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

        if (in_array($draft->kind, SightingKinds::NEWS, true) && (! $isOne || $last !== null) && ($draft->kind !== 'rating' || $percent !== null)) {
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
            $change = StrategyRivalChange::query()->createOrFirst(['legal_entity_id' => $this->who->company->id, 'digest' => $this->digest($one)], $this->its() + [
                'strategy_party_id' => $this->party->id, 'strategy_rival_item_id' => $one['item']?->id, 'dimension' => $one['dimension'], 'kind' => $one['kind'], 'nature' => $one['nature'],
                'was' => $one['was'], 'is' => $one['is'], 'percent' => $one['percent'], 'weight' => $one['nature'] === StrategyRivalChange::ANOMALY ? StrategyRivalChange::MINOR : $weight->step,
                'because' => Said::allToKept($one['nature'] === StrategyRivalChange::ANOMALY ? [Said::of('strategy_rivals.weight.in_doubt')] : $weight->because),
                'said' => $one['said']->toKept(), 'was_seen_on' => $one['was_seen_on'], 'seen_on' => $this->day,
            ]);

            if ($change->wasRecentlyCreated) {
                $one['evidence'] === null || $this->evidence->attach($change, $one['evidence'], EvidenceKind::SUPPORTS);
                $written[] = $change;
            }
        }

        $this->changes = [];

        return $written;
    }

    /** @param  array<string, StrategyRivalPrice>  $before */
    private function sayWhatMoved(StrategyRivalItem $item, StrategyRivalPrice $price, array $before, ?StrategyEvidence $evidence): void
    {
        $was = $before[$price->kind] ?? null;
        $list = $before[StrategyRivalPrice::LIST] ?? null;
        $isInDoubt = $price->doubts !== [];
        $nature = $isInDoubt ? StrategyRivalChange::ANOMALY : StrategyRivalChange::OBSERVED;

        if ($price->kind === StrategyRivalPrice::OFFER && $was === null && $list !== null && $list->currency === $price->currency) {
            $down = ComparablePrices::percent(self::money($list), self::money($price));
            $this->note('offer_started', SightingKinds::PRICE, $item, self::asSaid($list), self::asSaid($price), ['item' => $item->name, 'percent' => self::shown($down)], $evidence, percent: $down, nature: $nature, wasSeenOn: $list->seen_on->toDateString());

            return;
        }

        if ($was === null || $was->tax !== $price->tax) {
            return;
        }

        if ($was->currency !== $price->currency) {
            $this->note('price_money', SightingKinds::PRICE, $item, self::asSaid($was), self::asSaid($price), ['item' => $item->name], $evidence, nature: $nature, wasSeenOn: $was->seen_on->toDateString());

            return;
        }

        $moved = self::money($price)->compareTo(self::money($was));

        if ($moved === 0) {
            return;
        }

        $percent = ComparablePrices::percent(self::money($was), self::money($price));
        $kind = match (true) {
            $price->kind === StrategyRivalPrice::OFFER && $moved < 0 => 'offer_deeper',
            $moved > 0 => 'price_up',
            default => 'price_down',
        };
        $this->note($kind, SightingKinds::PRICE, $item, self::asSaid($was), self::asSaid($price), ['item' => $item->name, 'percent' => self::shown($percent)], $evidence, percent: $percent, nature: $nature, wasSeenOn: $was->seen_on->toDateString());
    }

    /**
     * The last price of each kind before today, as long as all of one look belong together: an offer that was
     * not there on the last look is over.
     *
     * @return array<string, StrategyRivalPrice>
     */
    private function pricesBefore(StrategyRivalItem $item, ?string $place, ?string $seller): array
    {
        $prices = StrategyRivalPrice::query()->whateverItNeeds()->where('strategy_rival_item_id', $item->id)->where('place', $place)->where('seller', $seller)
            ->where('seen_on', '<', $this->day)->whereJsonLength('doubts', 0)
            ->orderByDesc('seen_on')->orderByDesc('id')->limit(20)->get();
        $last = $prices->first()?->seen_on->toDateString();

        return $prices->filter(static fn (StrategyRivalPrice $one): bool => $one->seen_on->toDateString() === $last)->keyBy('kind')->all();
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
            return [$rates->convert($amount, $this->currency, $day, $this->companyId), $rates->conversionAgeDays($amount->currency, $this->currency, $day, $this->companyId)];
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
    private function note(string $kind, string $dimension, ?StrategyRivalItem $item, ?array $was, ?array $is, array $words, ?StrategyEvidence $evidence, ?string $percent = null, ?string $place = null, string $nature = StrategyRivalChange::OBSERVED, ?string $wasSeenOn = null): void
    {
        if (! $this->tellsNews) {
            return;
        }

        $this->changes[] = [
            'kind' => $kind, 'dimension' => $dimension, 'nature' => $nature, 'item' => $item, 'was' => $was, 'is' => $is, 'percent' => $percent, 'place' => $place,
            'was_seen_on' => $wasSeenOn, 'evidence' => $evidence,
            'said' => Said::of('strategy_rivals.changes.'.$kind, ['who' => ['en' => $this->party->name, 'ar' => $this->party->name_ar ?? $this->party->name], ...$words]),
        ];
    }

    /** @param  array<string, mixed>  $one */
    private function digest(array $one): string
    {
        return hash('sha256', json_encode([(int) $this->party->id, $one['item']?->id, $one['kind'], $one['was'], $one['is'], $this->day], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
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
