<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Watching;

use App\Domain\Strategy\Discovery\ReadWords;
use App\Models\StrategyWatchChange;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What is different between two times the same page was read, and how much that weighs.
 *
 * Something that is not on the page any more is told as that and never as a price of nought. Something read with
 * doubts weighs a step less until it has been read without.
 *
 * @phpstan-import-type Fact from WatchedValue
 */
final class PagesCompared
{
    private const OF = [
        'price' => 'price', 'low_price' => 'price', 'high_price' => 'price', 'amount' => 'price', 'availability' => 'availability', 'rating' => 'reviews', 'reviews' => 'reviews',
        'legal_name' => 'about_them', 'country' => 'about_them', 'version' => 'about_them',
    ];

    /** Three times what somebody wants to hear of is more than notable. */
    private const MAJOR_TIMES = 3;

    /** The heaviest are told one by one, and more than these would be read by nobody. */
    private const ONE_BY_ONE = 30;

    /**
     * @param  array<string, mixed>  $before  as {@see WatchedValue::ofPage()} gives them
     * @param  array<string, mixed>  $now
     * @param  string  $threshold  a share of the price before, in percent
     * @return list<array<string, mixed>> rows of `strategy_watch_changes`, the heaviest first
     */
    public static function between(array $before, array $now, string $threshold): array
    {
        /** @var array<string, Fact> $was */
        $was = $before['facts'];
        /** @var array<string, Fact> $is */
        $is = $now['facts'];
        $changes = [];

        foreach (array_intersect_key($is, $was) as $key => $one) {
            $changes = [...$changes, ...self::ofOne($was[$key], $one, $threshold)];
        }

        foreach (self::inOtherMoney(array_diff_key($was, $is), array_diff_key($is, $was)) as [$old, $new]) {
            // No rate is worked out here, so it is told in both and never as a share.
            $changes[] = [...self::row('price', $new, $old['value'].' '.$old['currency'], $new['value'].' '.$new['currency'], StrategyWatchChange::NOTABLE), 'currency' => null];
        }

        usort($changes, static fn (array $a, array $b): int => self::heaviness($b['weight']) <=> self::heaviness($a['weight']));
        $changes = array_slice($changes, 0, self::ONE_BY_ONE);
        $appeared = array_diff_key($is, $was);
        $left = array_diff_key($was, $is);

        foreach (['new_item' => [$appeared, $was], 'item_not_shown' => [$left, $is]] as $kind => [$facts, $others]) {
            $changes = [...$changes, ...self::ofItems($kind, $facts, $others)];
        }

        foreach ($appeared as $one) {
            // A price before beside a price now is an offer, where the thing itself was there already.
            if ($one['what'] === 'list_price' && self::isAmong($one, $was)) {
                $changes[] = self::row('offer', $one, null, $one['value'], StrategyWatchChange::NOTABLE);
            }
        }

        return $changes === [] && $before['wording'] !== $now['wording']
            ? [['kind' => 'wording', 'weight' => StrategyWatchChange::MINOR, 'about' => $now['title'] === null ? null : mb_substr((string) $now['title'], 0, 300)]]
            : $changes;
    }

    /**
     * The same price of the same thing, told in another currency than before.
     *
     * @param  array<string, Fact>  $gone
     * @param  array<string, Fact>  $came
     * @return list<array{0: Fact, 1: Fact}>
     */
    private static function inOtherMoney(array $gone, array $came): array
    {
        $what = static fn (array $one): string => implode('|', [$one['thing'], $one['what'], ReadWords::of($one['about'])->text, $one['unit'], $one['place']]);
        $prices = static fn (array $facts): array => array_filter($facts, static fn (array $one): bool => $one['currency'] !== null && $one['what'] !== 'list_price' && (self::OF[$one['what']] ?? null) === 'price');
        [$before, $now, $pairs] = [[], [], []];

        foreach ($prices($gone) as $one) {
            $before[$what($one)][] = $one;
        }

        foreach ($prices($came) as $one) {
            $now[$what($one)][] = $one;
        }

        foreach (array_intersect_key($now, $before) as $key => $its) {
            // With several of them on either side nobody can tell which took the place of which.
            $pairs = count($its) === 1 && count($before[$key]) === 1 ? [...$pairs, [$before[$key][0], $its[0]]] : $pairs;
        }

        return $pairs;
    }

    /**
     * @param  Fact  $was
     * @param  Fact  $is
     * @return list<array<string, mixed>>
     */
    private static function ofOne(array $was, array $is, string $threshold): array
    {
        $kind = self::OF[$is['what']] ?? null;

        if ($was['value'] === $is['value']) {
            return $kind === 'price' && $is['until'] !== null && $was['until'] !== $is['until']
                ? [self::row('offer', $is, $was['until'], $is['until'], StrategyWatchChange::MINOR)]
                : [];
        }

        return match ($kind) {
            null => [],
            'price' => [self::ofPrice($was, $is, $threshold)],
            'reviews' => [self::row($kind, $is, $was['value'], $is['value'], StrategyWatchChange::MINOR)],
            default => [self::row($kind, $is, $was['value'], $is['value'], StrategyWatchChange::NOTABLE)],
        };
    }

    /**
     * @param  Fact  $was
     * @param  Fact  $is
     * @return array<string, mixed>
     */
    private static function ofPrice(array $was, array $is, string $threshold): array
    {
        [$before, $now] = array_map(static fn (array $one): ?BigDecimal => preg_match('/^\d+(\.\d+)?$/', $one['value']) === 1 ? BigDecimal::of($one['value']) : null, [$was, $is]);

        if ($before === null || $now === null || $before->isZero()) {
            return self::row('price', $is, $was['value'], $is['value'], StrategyWatchChange::NOTABLE);
        }

        // Compared before it is rounded, so that a change just under the threshold stays under it.
        $moved = $now->minus($before)->abs()->multipliedBy(100);
        $weight = match (true) {
            $moved->isGreaterThanOrEqualTo($before->multipliedBy($threshold)->multipliedBy(self::MAJOR_TIMES)) => StrategyWatchChange::MAJOR,
            $moved->isGreaterThanOrEqualTo($before->multipliedBy($threshold)) => StrategyWatchChange::NOTABLE,
            default => StrategyWatchChange::MINOR,
        };
        $percent = $now->minus($before)->multipliedBy(100)->dividedBy($before, 2, RoundingMode::HalfUp);

        return [...self::row('price', $is, $was['value'], $is['value'], $weight), 'percent' => $percent->abs()->isGreaterThan('9999999') ? null : (string) $percent];
    }

    /**
     * Things that came or are not shown any more, told together.
     *
     * @param  array<string, Fact>  $facts
     * @param  array<string, Fact>  $others  what stood there the other time
     * @return list<array<string, mixed>>
     */
    private static function ofItems(string $kind, array $facts, array $others): array
    {
        $groups = [];

        foreach ($facts as $one) {
            if ($one['about'] !== '' && in_array($one['thing'], ['product', 'app', 'article', 'video', 'entry', 'row'], true) && ! self::isAmong($one, $others)) {
                $isNews = in_array($one['thing'], ['article', 'video', 'entry'], true);

                // A list of news lets go of the old ones by itself.
                if (! ($isNews && $kind === 'item_not_shown')) {
                    $groups[$isNews ? 'published' : $kind][$one['about']] ??= $one;
                }
            }
        }

        return array_values(array_map(static fn (string $its, array $items): array => [
            ...self::row($its, reset($items), null, null, $its === 'item_not_shown' ? StrategyWatchChange::MINOR : StrategyWatchChange::NOTABLE),
            'how_many' => count($items), 'names' => array_slice(array_map(strval(...), array_keys($items)), 0, 20),
        ], array_keys($groups), $groups));
    }

    /**
     * @param  Fact  $one
     * @param  array<string, Fact>  $others
     */
    private static function isAmong(array $one, array $others): bool
    {
        return array_any($others, static fn (array $other): bool => $other['thing'] === $one['thing'] && $other['about'] === $one['about']);
    }

    /**
     * @param  Fact  $is
     * @return array<string, mixed>
     */
    private static function row(string $kind, array $is, ?string $before, ?string $now, string $weight): array
    {
        return [
            'kind' => $kind, 'about' => $is['about'] === '' ? null : $is['about'], 'before' => $before, 'now' => $now, 'unit' => $is['unit'], 'currency' => $is['currency'], 'place' => $is['place'],
            'weight' => $is['doubts'] === [] ? $weight : StrategyWatchChange::WEIGHTS[max(0, self::heaviness($weight) - 1)], 'doubts' => $is['doubts'],
            'published_on' => $is['published'], 'research_observation_id' => $is['observation'],
        ];
    }

    private static function heaviness(string $weight): int
    {
        return (int) array_search($weight, StrategyWatchChange::WEIGHTS, true);
    }
}
