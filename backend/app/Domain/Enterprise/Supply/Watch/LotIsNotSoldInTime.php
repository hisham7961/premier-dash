<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Enterprise\Supply\Lots;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Supply\LotOutlook;
use Brick\Math\BigDecimal;

/**
 * A lot of which pieces will be left on its last day, at the pace of the last weeks. What was left on that day is the same
 * matter until the store no longer counts it, and so is what is held back under doubt while its day comes: none of either
 * may be sold.
 */
final class LotIsNotSoldInTime extends OverSupply
{
    protected const USUAL = ['days' => '90', 'urgent' => '30', 'percent' => '10'];

    protected const SCALES = ['percent'];

    protected const RESTS_ON = 'stock';

    protected const BOOKS = Permissions::INVENTORY_VIEW;

    public function __construct(private readonly Lots $lots) {}

    public function key(): string
    {
        return 'supply_lot_is_not_sold_in_time';
    }

    protected function look(MetricContext $context, array $companies, bool $withBooks): array|Unavailable
    {
        [$ahead, $unsold] = [[], []];

        foreach ($this->lots->of($companies, $withBooks) as ['lying' => $lot, 'outlook' => $outlook, 'state' => $state]) {
            $isSold = ! in_array($state, [LotOutlook::EXPIRED, LotOutlook::HELD], true);
            $left = BigDecimal::of((string) ($outlook->left->decimal() ?? '0'));
            $all = BigDecimal::of($isSold ? ($lot->free ?? $lot->onHand) : $lot->onHand);

            if (($isSold && $state !== LotOutlook::LEFT_OVER) || $outlook->daysLeft === null || $outlook->daysLeft > (int) $this->at('days') || ! $all->isPositive() || $left->multipliedBy(100)->isLessThan($all->multipliedBy($this->at('percent')))) {
                continue;
            }

            [$word, $else] = match ($state) {
                LotOutlook::EXPIRED => ['lot_over', 'still_counted'], LotOutlook::HELD => ['lot_held', 'still_counted'], default => ['lot', 'pace'],
            };
            $one = $this->found($word, ['name' => $lot->name, 'lot' => (string) $lot->lot, 'n' => self::short($left), 'of' => self::short($all), 'day' => (string) $lot->expiresOn, 'days' => (string) $outlook->daysLeft],
                $outlook->daysLeft <= (int) $this->at('urgent') ? Insight::URGENT : Insight::NOTABLE, 'lots', ['left' => self::short($left), 'free' => $isSold ? self::short($all) : '0', 'days_left' => $outlook->daysLeft], $left, $lot->store.'|'.$lot->article.'|'.$lot->lot, $else, ['search' => (string) $lot->lot]);
            $isSold ? $ahead[] = $one : $unsold[] = $one;
        }

        // Neither hides the other: for the first something can still be done, and the last to pass its day is the news of the second.
        usort($unsold, static fn (Insight $one, Insight $other): int => $other->figures['days_left'] <=> $one->figures['days_left']);

        return [...array_slice($ahead, 0, self::MOST), ...array_slice($unsold, 0, self::MOST)];
    }
}
