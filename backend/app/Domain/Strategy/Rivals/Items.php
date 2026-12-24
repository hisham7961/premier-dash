<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Rivals;

use App\Domain\Intelligence\Comparable\Measure;
use App\Domain\Strategy\Parties\PublicPlace;
use App\Models\StrategyParty;
use App\Models\StrategyRivalItem;
use App\Models\StrategyRivalPage;
use Brick\Math\BigDecimal;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/** Finds the item a page speaks of among those already known of the same competitor. */
final class Items
{
    /**
     * By the number on it, then by its own page, then by its name in the same size and period. A competitor who sells the
     * same article on two sites has it twice, each with its own prices, so the one of the page that is read goes first,
     * and then one of the same site.
     *
     * @param  (Closure(StrategyRivalItem): bool)|null  $among  which of them can be meant at all
     */
    public static function known(StrategyParty $party, ItemDraft $draft, ?int $pageId = null, ?Closure $among = null): ?StrategyRivalItem
    {
        $folded = self::folded($draft->name);
        $could = StrategyRivalItem::query()->whateverItNeeds()->where('strategy_party_id', $party->id)->where(static function (Builder $any) use ($draft, $folded): void {
            $any->where('folded', $folded);
            $draft->address === null || $any->orWhere('address', $draft->address);

            foreach (OurOffer::PUBLIC_NUMBERS as $kind) {
                ! isset($draft->identifiers[$kind]) || $any->orWhereRaw('jsonb_exists(identifiers, ?)', [$kind]);
            }
        })->orderBy('id')->get()->filter(static fn (StrategyRivalItem $one): bool => $one->kind === $draft->kind && ($among === null || $among($one)));
        $could = $could->count() < 2 ? $could->values() : self::nearestFirst($could, $draft, $pageId);

        foreach (OurOffer::PUBLIC_NUMBERS as $kind) {
            $number = isset($draft->identifiers[$kind]) ? OfferMatcher::number($kind, $draft->identifiers[$kind]) : null;
            $found = $number === null ? null : $could->first(static fn (StrategyRivalItem $one): bool => isset($one->identifiers[$kind]) && OfferMatcher::number($kind, $one->identifiers[$kind]) === $number);

            if ($found !== null) {
                return $found;
            }
        }

        // Another number on the same page is another size of it.
        $could = $could->reject(static fn (StrategyRivalItem $one): bool => isset($one->identifiers['gtin'], $draft->identifiers['gtin']));
        $isSameSize = static fn (StrategyRivalItem $one): bool => $one->period === $draft->period && self::sameMeasure(self::measureOf($one), $draft->measure);

        return $could->first(static fn (StrategyRivalItem $one): bool => $one->folded === $folded && $isSameSize($one) && ($one->address === null || $draft->address === null || $one->address === $draft->address))
            ?? $could->first(static fn (StrategyRivalItem $one): bool => $draft->address !== null && $one->address === $draft->address && $isSameSize($one));
    }

    /**
     * @param  Collection<int, StrategyRivalItem>  $could
     * @return Collection<int, StrategyRivalItem>
     */
    private static function nearestFirst(Collection $could, ItemDraft $draft, ?int $pageId): Collection
    {
        $pages = StrategyRivalPage::query()->whateverItNeeds()->whereKey(array_filter([$pageId, ...$could->pluck('strategy_rival_page_id')->all()]))->pluck('address', 'id');
        $here = PublicPlace::of($draft->address ?? $pages->get($pageId));

        return $could->sortBy(static function (StrategyRivalItem $one) use ($draft, $pageId, $pages, $here): int {
            $there = PublicPlace::of($one->address ?? $pages->get($one->strategy_rival_page_id));

            return match (true) {
                ($draft->address !== null && $one->address === $draft->address) || ($pageId !== null && (int) $one->strategy_rival_page_id === $pageId) => 0,
                $here !== null && $there !== null && $here->isTheSameAs($there) => 1,
                default => 2,
            };
        })->values();
    }

    /** What it would be read as again. */
    public static function asDraft(StrategyRivalItem $item): ItemDraft
    {
        return new ItemDraft($item->kind, $item->name, $item->name_ar, $item->brand, $item->category, $item->identifiers, null, $item->period, $item->features, $item->limits, $item->address, self::measureOf($item));
    }

    /**
     * Whether two items that were written down of two who are one were seen at one place: they have one address or stand
     * on one page, or nobody said of either where. One that was read at a place and one a person wrote down without a
     * place may show two prices at once, so they stay two.
     */
    public static function areOfOnePage(StrategyRivalItem $one, StrategyRivalItem $other): bool
    {
        return match (true) {
            $one->address !== null && $other->address !== null => $one->address === $other->address,
            $one->strategy_rival_page_id !== null && $other->strategy_rival_page_id !== null => (int) $one->strategy_rival_page_id === (int) $other->strategy_rival_page_id,
            default => ($one->address ?? $one->strategy_rival_page_id ?? $other->address ?? $other->strategy_rival_page_id) === null,
        };
    }

    public static function measureOf(StrategyRivalItem $item): ?Measure
    {
        return $item->measure_kind === null ? null : Measure::of($item->measure_kind, (string) $item->measure_amount, $item->pack ?? 1);
    }

    public static function folded(string $name): string
    {
        return mb_substr(OfferMatcher::fold($name) ?: mb_strtolower(trim($name)), 0, 500);
    }

    private static function sameMeasure(?Measure $one, ?Measure $other): bool
    {
        return $one === null || $other === null ? $one === $other
            : $one->kind === $other->kind && $one->pack === $other->pack && BigDecimal::of($one->amount)->isEqualTo($other->amount);
    }

    /** A percentage in a sentence: without its sign, which the words say, and without a nought that says nothing. */
    public static function share(string $percent): string
    {
        return (string) preg_replace('/\.0+$/', '', ltrim(bcadd($percent, '0', 1), '-'));
    }
}
