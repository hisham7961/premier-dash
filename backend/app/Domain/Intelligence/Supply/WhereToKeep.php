<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Supply;

use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * From which store to which an article could be moved so that none runs out while another has more than it needs. It is
 * a proposal over what is free: whole pieces, never below what the giving store needs itself, never above what the other
 * holds, and counted with the days the goods are on the way. Nobody moves anything by it.
 */
final class WhereToKeep
{
    /**
     * @param  list<StoreHolds>  $stores  of one article
     * @return array{moves: list<array{from: string, to: string, pieces: string, lasts: int}>, silent: list<string>} `silent` are stores nothing can be said about; `lasts` the days the receiving one had left
     */
    public static function of(array $stores): array
    {
        $isTold = static fn (StoreHolds $one): bool => $one->aDay !== null && $one->least !== null && $one->most !== null;
        $silent = array_values(array_map(static fn (StoreHolds $one): string => $one->key, array_filter($stores, static fn (StoreHolds $one): bool => ! $isTold($one))));
        $needs = [];
        $spare = [];

        foreach (array_filter($stores, $isTold) as $one) {
            [$pace, $free] = [BigDecimal::of((string) $one->aDay), BigDecimal::of($one->free)];
            // While the goods travel, the store goes on selling: that much is gone when they arrive.
            $when = $free->minus($pace->multipliedBy($one->daysToReach));
            $wanted = $pace->multipliedBy((int) $one->least);

            if ($pace->isPositive() && $when->isLessThan($wanted)) {
                $needs[$one->key] = ['store' => $one, 'pieces' => self::least($wanted->minus($when->isNegative() ? BigDecimal::zero() : $when)->toScale(0, RoundingMode::Up), $one->room), 'lasts' => $free->dividedBy($pace, 0, RoundingMode::Down)->toInt()];
            }

            $over = $free->minus($pace->multipliedBy((int) $one->most))->toScale(0, RoundingMode::Down);

            if ($over->isPositive()) {
                $spare[$one->key] = $over;
            }
        }

        // Whoever runs out first is served first, from whoever has most to give.
        uasort($needs, static fn (array $one, array $other): int => [$one['lasts'], $one['store']->key] <=> [$other['lasts'], $other['store']->key]);
        $moves = [];

        foreach ($needs as $to => $need) {
            $open = $need['pieces'];
            uasort($spare, static fn (BigDecimal $one, BigDecimal $other): int => $other->compareTo($one));

            foreach ($spare as $from => $has) {
                $goes = $has->isLessThan($open) ? $has : $open;

                if ($goes->isPositive()) {
                    $moves[] = ['from' => (string) $from, 'to' => (string) $to, 'pieces' => (string) $goes, 'lasts' => $need['lasts']];
                    $spare[$from] = $has->minus($goes);
                    $open = $open->minus($goes);
                }
            }
        }

        return ['moves' => $moves, 'silent' => $silent];
    }

    private static function least(BigDecimal $pieces, ?string $room): BigDecimal
    {
        return $room !== null && $pieces->isGreaterThan($room) ? BigDecimal::of($room)->toScale(0, RoundingMode::Down) : $pieces;
    }
}
