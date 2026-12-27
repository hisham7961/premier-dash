<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What was paid for an article by quantity and by supplier, and what can be asked for on the strength of it. Nothing is asked by it. */
final class Bought
{
    /** A step in quantity is one from this share more on, of a hundred: 100 and 105 pieces are one step. */
    private const A_STEP = 20;

    /** What is less than this, of a hundred, is not worth asking about. */
    private const WORTH_ASKING = 2;

    /**
     * Prices of different currencies are never laid beside each other.
     *
     * @param  list<Purchase>  $purchases  the last first
     * @return list<array{article: string, name: string, currency: string, times: int, last: array{price: string, pieces: string, on: string, supplier: string}, before: ?array{price: string, pieces: string, on: string, supplier: string}, least: array{price: string, pieces: string, on: string, supplier: string}, steps: list<array{from: string, price: string, times: int}>, ask: ?array{kind: string, price: string, pieces: string, on: string, supplier: string, saves: string}}>
     */
    public static function of(array $purchases): array
    {
        $by = [];

        foreach ($purchases as $one) {
            foreach ($one->state === 'cancelled' || $one->state === 'asked' || $one->currency === null ? [] : $one->lines as $line) {
                if ($line['price'] !== null && BigDecimal::of($line['price'])->isPositive() && BigDecimal::of($line['ordered'])->isPositive()) {
                    $key = $one->company.'|'.$line['article'].'|'.$one->currency;
                    $by[$key] ??= ['article' => $line['article'], 'name' => $line['name'], 'currency' => $one->currency, 'all' => []];
                    $by[$key]['all'][] = ['price' => $line['price'], 'pieces' => $line['ordered'], 'on' => $one->orderedOn, 'supplier' => $one->supplierName];
                }
            }
        }

        $found = [];

        foreach ($by as ['article' => $article, 'name' => $name, 'currency' => $currency, 'all' => $all]) {
            $least = $all[0];

            foreach ($all as $one) {
                $least = BigDecimal::of($one['price'])->isLessThan($least['price']) ? $one : $least;
            }

            $found[] = ['article' => $article, 'name' => $name, 'currency' => $currency, 'times' => count($all), 'last' => $all[0], 'before' => $all[1] ?? null, 'least' => $least, 'steps' => self::steps($all), 'ask' => self::ask($all)];
        }

        return $found;
    }

    /**
     * From which quantity on which price was paid last, each step for its own and none that is dearer than a smaller one.
     *
     * @param  non-empty-list<array{price: string, pieces: string, on: string, supplier: string}>  $all  the last first
     * @return list<array{from: string, price: string, times: int}>
     */
    private static function steps(array $all): array
    {
        usort($all, static fn (array $one, array $other): int => BigDecimal::of($one['pieces'])->compareTo($other['pieces']) ?: $other['on'] <=> $one['on']);
        $steps = [];

        foreach ($all as $one) {
            $last = array_key_last($steps);

            if ($last === null || BigDecimal::of($one['pieces'])->isGreaterThan(BigDecimal::of($steps[$last]['from'])->multipliedBy(100 + self::A_STEP)->dividedBy(100, 6, RoundingMode::HalfUp))) {
                $steps[] = ['from' => $one['pieces'], 'price' => $one['price'], 'on' => $one['on'], 'times' => 1];
            } else {
                $steps[$last] = ['from' => $steps[$last]['from'], 'price' => $one['on'] > $steps[$last]['on'] ? $one['price'] : $steps[$last]['price'], 'on' => max($one['on'], $steps[$last]['on']), 'times' => $steps[$last]['times'] + 1];
            }
        }

        return array_map(static fn (array $one): array => ['from' => $one['from'], 'price' => $one['price'], 'times' => $one['times']], $steps);
    }

    /**
     * The lowest price of a year that the last order had the quantity for. One that needs more pieces is a step, and is
     * told as one.
     *
     * @param  non-empty-list<array{price: string, pieces: string, on: string, supplier: string}>  $all  the last first
     * @return ?array{kind: string, price: string, pieces: string, on: string, supplier: string, saves: string}
     */
    private static function ask(array $all): ?array
    {
        $last = $all[0];
        $best = null;

        foreach (array_slice($all, 1) as $one) {
            if (BigDecimal::of($one['pieces'])->isLessThanOrEqualTo($last['pieces']) && BigDecimal::of($one['price'])->isLessThan($best['price'] ?? $last['price'])) {
                $best = $one;
            }
        }

        if ($best === null || BigDecimal::of($last['price'])->minus($best['price'])->multipliedBy(100)->isLessThan(BigDecimal::of($last['price'])->multipliedBy(self::WORTH_ASKING))) {
            return null;
        }

        return ['kind' => $best['supplier'] === $last['supplier'] ? 'as_before' : 'as_the_other', ...$best, 'saves' => (string) BigDecimal::of($last['price'])->minus($best['price'])->multipliedBy($last['pieces'])];
    }
}
