<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Strategy\Confidence;
use App\Domain\Strategy\Evidence\EvidenceDesk;
use App\Domain\Strategy\Parties\KeepsRowsOfAParty;
use App\Domain\Strategy\Profile\Knowledge;
use App\Domain\Strategy\Said;
use App\Models\StrategyItemMatch;
use App\Models\StrategyParty;
use App\Models\StrategyRival;
use App\Models\StrategyRivalChange;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalOutlook;
use App\Models\StrategyRivalPage;
use App\Models\StrategyRivalPrice;
use App\Models\StrategyRivalResponse;
use App\Models\StrategyRivalSighting;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Query\Builder as Rows;
use Illuminate\Support\Collection;

/**
 * Two competitors turned out to be one: what was read, said and concluded about the one that went is about the one that stayed.
 *
 * A page, an article, a price or a sentence both had is there once, with the days of both. It is not a reading: no
 * change is written, and what was seen of either before is not seen again. What was concluded says that it is of
 * before, until the engine it came from has worked it again.
 */
final readonly class RivalsGoOver implements KeepsRowsOfAParty
{
    /** The reason that stands at a match two people decided in two ways, until one of them or a third decides it again. */
    public const DISPUTED = 'strategy_rivals.match.two_said_otherwise';

    /** Everything that names a competitor and is shown by itself. */
    private const TOLD = [
        StrategyRival::class, StrategyRivalPage::class, StrategyRivalItem::class, StrategyRivalSighting::class, StrategyRivalChange::class, StrategyRivalOutlook::class, StrategyRivalResponse::class,
    ];

    public function __construct(private EvidenceDesk $evidence) {}

    public static function answersFor(): array
    {
        return array_map(static fn (string $kept): string => (new $kept)->getTable().'.strategy_party_id', self::TOLD);
    }

    public function goesOver(Knowledge $who, int $went, int $stayed): int
    {
        // Whoever reads a page of either waits, and in the same order as anybody else who joins two.
        foreach ([min($went, $stayed), max($went, $stayed)] as $one) {
            RivalReading::alone($one);
        }

        $rows = array_sum(array_map(static fn (string $kept): int => self::of($kept, $went)->count(), self::TOLD));
        $stays = StrategyParty::query()->whateverItNeeds()->findOrFail($stayed);

        $this->whatWasSaid($went, $stayed);
        $this->pages($went, $stayed);
        $this->items($went, $stays);
        $this->sightings($went, $stayed);
        $this->changes($went, $stayed);

        foreach ([StrategyRivalOutlook::class, StrategyRivalResponse::class] as $kept) {
            self::of($kept, $went)->update(['strategy_party_id' => $stayed]);
        }

        self::isOfBefore($went, $stayed);

        return $rows;
    }

    /** What a person said of the one that stays holds, and what they said only of the other is taken over with who and when. */
    private function whatWasSaid(int $went, int $stayed): void
    {
        $theirs = self::of(StrategyRival::class, $went)->first();
        $own = self::of(StrategyRival::class, $stayed)->first();

        if ($theirs === null || $own === null) {
            $theirs?->update(['strategy_party_id' => $stayed]);

            return;
        }

        // On what terms a price is shown was read into each price as it was kept. Those that come are read as what nobody knows, until a person says which of the two holds.
        $isTwo = static fn (string $term): bool => in_array($term, [...$own->terms_disputed, ...$theirs->terms_disputed], true) || ($own->{$term} !== 'unknown' && $theirs->{$term} !== 'unknown' && $own->{$term} !== $theirs->{$term});
        $own->update([
            'terms_disputed' => array_values(array_filter(['tax', 'shipping'], $isTwo)),
            ...$own->tax === 'unknown' && $own->shipping === 'unknown' && $own->scope === null ? $theirs->only(['terms_by', 'terms_at']) : [],
            ...$own->said_kind === null && $theirs->said_kind !== null ? $theirs->only(['said_kind', 'said_because', 'said_by', 'said_at']) : [],
            'scope' => $own->scope ?? $theirs->scope,
            'tax' => $own->tax === 'unknown' ? $theirs->tax : $own->tax, 'shipping' => $own->shipping === 'unknown' ? $theirs->shipping : $own->shipping,
            'needs' => self::both($own, $theirs),
        ]);
        $theirs->goInto($own);
    }

    private function pages(int $went, int $stayed): void
    {
        $own = self::of(StrategyRivalPage::class, $stayed)->get()->keyBy('address_digest');

        foreach (self::of(StrategyRivalPage::class, $went)->orderBy('id')->get() as $page) {
            $same = $own->get($page->address_digest);

            if ($same === null) {
                $page->update(['strategy_party_id' => $stayed]);

                continue;
            }

            // The last reading of either is the last reading of the page, and the next one is compared with it. Whether it is followed stays as it was said here.
            $same->update([
                ...self::isLater($page->tried_at, $same->tried_at) ? $page->only(['state', 'reason', 'tried_at']) : [],
                ...self::isLater($page->read_at, $same->read_at) ? $page->only(['read_at', 'taken_version_id', 'research_page_id']) : [],
                'needs' => self::both($same, $page),
            ]);

            foreach ([StrategyRivalItem::class, StrategyRivalSighting::class] as $kept) {
                $kept::query()->whateverItNeeds()->where('strategy_rival_page_id', $page->id)->update(['strategy_rival_page_id' => $same->id]);
            }

            $page->goInto($same);
        }
    }

    /** What is the same article by the rules it is found by, and stands at the same place, is one from here on. */
    private function items(int $went, StrategyParty $stays): void
    {
        $items = self::of(StrategyRivalItem::class, $went)->orderBy('id')->get();
        $same = [];

        // Looked for before any of them moves, so that none is found to be another one of its own.
        foreach ($items as $item) {
            $own = Items::known($stays, Items::asDraft($item), $item->strategy_rival_page_id === null ? null : (int) $item->strategy_rival_page_id,
                static fn (StrategyRivalItem $one): bool => ! in_array($one->id, $same, true) && Items::areOfOnePage($one, $item));

            if ($own !== null) {
                $same[$item->id] = $own->id;
            }
        }

        foreach ($items as $item) {
            isset($same[$item->id])
                ? $this->join($item, StrategyRivalItem::query()->whateverItNeeds()->findOrFail($same[$item->id]))
                : $item->update(['strategy_party_id' => $stays->id]);
        }
    }

    private function join(StrategyRivalItem $item, StrategyRivalItem $own): void
    {
        $isNewer = $item->last_seen_on->greaterThan($own->last_seen_on);
        [$last, $first] = $isNewer ? [$item, $own] : [$own, $item];
        $lastSeen = max($item->last_seen_on->toDateString(), $own->last_seen_on->toDateString());
        $firstSeen = $own->first_seen_on->toDateString();
        $own->update([
            'name_ar' => $own->name_ar ?? $item->name_ar, 'brand' => $own->brand ?? $item->brand, 'category' => $own->category ?? $item->category, 'identifiers' => $own->identifiers + $item->identifiers,
            'address' => $own->address ?? $item->address, 'strategy_rival_page_id' => $own->strategy_rival_page_id ?? $item->strategy_rival_page_id,
            'features' => $last->features === [] ? $first->features : $last->features, 'limits' => $last->limits === [] ? $first->limits : $last->limits,
            'first_seen_on' => min($item->first_seen_on->toDateString(), $firstSeen), 'last_seen_on' => $lastSeen,
            'gone_since' => self::goneSince($lastSeen, $item, $own), 'needs' => self::both($own, $item),
        ]);
        // Before its prices go: they go along with an article that went, and with nothing else.
        $item->goInto($own);
        $this->prices($item, $own);
        $this->matches($item, $own);
        $this->evidence->carryOver($item, $own);

        foreach ([StrategyRivalSighting::class, StrategyRivalChange::class, StrategyRivalOutlook::class] as $kept) {
            $kept::query()->whateverItNeeds()->where('strategy_rival_item_id', $item->id)->update(['strategy_rival_item_id' => $own->id]);
        }

        // It was new of the one, and had been known of the other for longer.
        StrategyRivalChange::query()->whateverItNeeds()->where('strategy_rival_item_id', $own->id)->where('kind', 'item_new')->whereNull('told_at')->where('seen_on', '>', min($firstSeen, $item->first_seen_on->toDateString()))->update(['is_news' => false]);
    }

    /** One series. A price both had on one day at one seller stands in it once, on what either of them rested. */
    private function prices(StrategyRivalItem $item, StrategyRivalItem $own): void
    {
        $twice = static fn (Rows $same): Rows => $same->from('strategy_rival_prices as own')->selectRaw('1')->where('own.legal_entity_id', $own->legal_entity_id)->where('own.strategy_rival_item_id', $own->id)
            ->whereColumn('own.kind', 'strategy_rival_prices.kind')->whereColumn('own.seen_on', 'strategy_rival_prices.seen_on')
            ->whereColumn('own.currency', 'strategy_rival_prices.currency')->whereColumn('own.amount', 'strategy_rival_prices.amount')
            ->whereRaw('(own.place is not distinct from strategy_rival_prices.place and own.seller is not distinct from strategy_rival_prices.seller)');
        $of = static fn (): Builder => StrategyRivalPrice::query()->whateverItNeeds()->where('strategy_rival_item_id', $item->id);

        foreach ($of()->whereExists($twice)->orderBy('id')->get() as $price) {
            $this->evidence->carryOver($price, StrategyRivalPrice::query()->whateverItNeeds()->where('strategy_rival_item_id', $own->id)
                ->where($price->only(['kind', 'currency', 'amount', 'place', 'seller']))->where('seen_on', $price->seen_on->toDateString())->firstOrFail());
        }

        $of()->whereNotExists($twice)->update(['strategy_rival_item_id' => $own->id]);
    }

    /** What a person decided about it stays with who decided it. Two who decided it in two ways are asked again. */
    private function matches(StrategyRivalItem $item, StrategyRivalItem $own): void
    {
        $here = StrategyItemMatch::query()->whateverItNeeds()->where('strategy_rival_item_id', $own->id)->get()->keyBy('offer_key');

        foreach (StrategyItemMatch::query()->whateverItNeeds()->where('strategy_rival_item_id', $item->id)->orderBy('id')->get() as $match) {
            $same = $here->get($match->offer_key);

            if ($same === null) {
                $match->update(['strategy_rival_item_id' => $own->id]);

                continue;
            }

            $isDecided = static fn (StrategyItemMatch $one): bool => $one->is_disputed || $one->state !== StrategyItemMatch::SUGGESTED;
            $same->fill(match (true) {
                ! $isDecided($match) => [],
                ! $isDecided($same) => $match->only(['verdict', 'state', 'is_disputed', 'basis', 'against', 'confidence', 'compared', 'decided_by', 'decided_at', 'decided_because']),
                $match->is_disputed || $same->is_disputed || $match->verdict !== $same->verdict => [
                    'state' => StrategyItemMatch::SUGGESTED, 'is_disputed' => true, 'confidence' => Confidence::of(Confidence::LOW, Said::of(self::DISPUTED))->toKept(),
                    'against' => [...array_filter($same->against, static fn (array $one): bool => $one['key'] !== self::DISPUTED), Said::of(self::DISPUTED)->toKept()],
                ],
                default => [],
            })->fill(['needs' => self::both($same, $match)])->save();
            $match->goInto($same);
        }
    }

    /** What was seen of both without a pause was seen once, from the first day of either to the last. */
    private function sightings(int $went, int $stayed): void
    {
        $theirs = self::of(StrategyRivalSighting::class, $went)->pluck('id')->flip();

        if ($theirs->isEmpty()) {
            return;
        }

        self::of(StrategyRivalSighting::class, $went)->update(['strategy_party_id' => $stayed]);
        $lines = self::of(StrategyRivalSighting::class, $stayed)->orderBy('seen_on')->orderBy('id')->get()->groupBy(static fn (StrategyRivalSighting $one): string => json_encode([
            $one->strategy_rival_item_id, $one->kind, $one->topic, $one->place, ...SightingKinds::isOneAtATime($one->kind) ? [null, $one->strategy_rival_item_id === null ? $one->strategy_rival_page_id : null] : [mb_strtolower($one->value)],
        ], JSON_THROW_ON_ERROR));

        foreach ($lines as $line) {
            // Something else that was seen in between ends the one and begins another.
            $runs = $line->chunkWhile(static fn (StrategyRivalSighting $one, int $key, Collection $run): bool => self::saysTheSame($run->last(), $one));

            foreach ($runs as $run) {
                $own = $run->first(static fn (StrategyRivalSighting $one): bool => ! $theirs->has($one->id));

                foreach ($own === null ? [] : $run->filter(static fn (StrategyRivalSighting $one): bool => $theirs->has($one->id)) as $one) {
                    $lastSeen = max($own->last_seen_on->toDateString(), $one->last_seen_on->toDateString());
                    $own->update([
                        'seen_on' => min($own->seen_on->toDateString(), $one->seen_on->toDateString()), 'last_seen_on' => $lastSeen, 'gone_since' => self::goneSince($lastSeen, $own, $one),
                        'valid_until' => $own->valid_until ?? $one->valid_until, 'needs' => self::both($own, $one),
                    ]);
                    $one->goInto($own);
                    $this->evidence->carryOver($one, $own);
                }
            }
        }
    }

    /** What was told of either was told of the one there is. The same movement of both is one, and whoever heard of it once heard of it. */
    private function changes(int $went, int $stayed): void
    {
        foreach (self::of(StrategyRivalChange::class, $went)->orderBy('id')->get() as $change) {
            $digest = Recorder::digest($stayed, $change->strategy_rival_item_id === null ? null : (int) $change->strategy_rival_item_id, $change->kind, $change->was, $change->is, $change->seen_on->toDateString());
            $same = StrategyRivalChange::query()->whateverItNeeds()->where('legal_entity_id', $change->legal_entity_id)->where('digest', $digest)->whereKeyNot($change->id)->first();

            if ($same === null) {
                $change->update(['strategy_party_id' => $stayed, 'digest' => $digest]);

                continue;
            }

            $same->update(['told_at' => $same->told_at ?? $change->told_at, 'needs' => self::both($same, $change)]);
            $change->goInto($same);
            $this->evidence->carryOver($change, $same);
            StrategyRivalResponse::query()->whateverItNeeds()->where('strategy_rival_change_id', $change->id)->update(['strategy_rival_change_id' => $same->id]);
        }
    }

    /** Once, when they were joined: what is worked after that is of both. */
    private static function isOfBefore(int $went, int $stayed): void
    {
        if (StrategyParty::query()->whateverItNeeds()->whereKey($went)->whereNull('went_over_at')->exists()) {
            self::of(StrategyRival::class, $stayed)->whereNotNull('fit_score_id')->update(['out_of_date_since' => now()]);
            self::of(StrategyRivalOutlook::class, $stayed)->where('state', StrategyRivalOutlook::CURRENT)->update(['out_of_date_since' => now()]);
        }
    }

    private static function saysTheSame(StrategyRivalSighting $one, StrategyRivalSighting $next): bool
    {
        return $one->value === $next->value && (int) $one->sample === (int) $next->sample && ($one->number === null ? $next->number === null : $next->number !== null && bccomp((string) $one->number, (string) $next->number, 6) === 0);
    }

    /** It is gone where it was missed after the last day either of them saw it. */
    private static function goneSince(string $lastSeen, StrategyRivalItem|StrategyRivalSighting ...$both): ?string
    {
        $gone = array_filter(array_map(static fn (Model $one): ?string => $one->gone_since?->toDateString(), $both), static fn (?string $day): bool => $day !== null && $day > $lastSeen);

        return $gone === [] ? null : min($gone);
    }

    private static function isLater(?\DateTimeInterface $one, ?\DateTimeInterface $other): bool
    {
        return $one !== null && ($other === null || $one > $other);
    }

    /** @return list<string> */
    private static function both(Model $one, Model $other): array
    {
        return array_values(array_unique([...$one->needs, ...$other->needs]));
    }

    /**
     * @template T of Model
     *
     * @param  class-string<T>  $kept
     * @return Builder<T>
     */
    private static function of(string $kept, int $party): Builder
    {
        return $kept::query()->whateverItNeeds()->where('strategy_party_id', $party);
    }
}
