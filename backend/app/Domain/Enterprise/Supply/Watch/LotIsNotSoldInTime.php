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

/** A lot of which pieces will be left on its last day, at the pace of the last weeks. One that is over, or under doubt, is no goods to sell. */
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
        $found = [];

        foreach ($this->lots->of($companies, $withBooks) as ['lying' => $lot, 'outlook' => $outlook, 'state' => $state]) {
            $left = BigDecimal::of((string) ($outlook->left->decimal() ?? '0'));
            $all = BigDecimal::of($lot->free ?? $lot->onHand);

            if ($state !== LotOutlook::LEFT_OVER || $outlook->daysLeft > (int) $this->at('days') || ! $all->isPositive() || $left->multipliedBy(100)->isLessThan($all->multipliedBy($this->at('percent')))) {
                continue;
            }

            $found[] = $this->found('lot', ['name' => $lot->name, 'lot' => (string) $lot->lot, 'n' => self::short($left), 'of' => self::short($all), 'day' => (string) $lot->expiresOn, 'days' => (string) $outlook->daysLeft],
                $outlook->daysLeft <= (int) $this->at('urgent') ? Insight::URGENT : Insight::NOTABLE, 'lots', ['left' => self::short($left), 'free' => self::short($all), 'days_left' => $outlook->daysLeft], $left, $lot->store.'|'.$lot->article.'|'.$lot->lot, 'pace', ['search' => (string) $lot->lot]);
        }

        return array_slice($found, 0, self::MOST);
    }
}
