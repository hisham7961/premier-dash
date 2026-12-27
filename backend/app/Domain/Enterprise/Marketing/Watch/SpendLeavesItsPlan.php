<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Enterprise\Marketing\Pace;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;

/** The advertising budget of the month against what was spent of it by now. */
final class SpendLeavesItsPlan extends OverAdvertising
{
    public function __construct(AdAccounts $accounts, private readonly Attention $attention)
    {
        parent::__construct($accounts);
    }

    public function key(): string
    {
        return 'ad_spend_leaves_its_plan';
    }

    protected function look(AdFigures $figures): array|Unavailable
    {
        return array_map(function (array $one) use ($figures): Insight {
            /** @var Pace $pace */
            $pace = $one['of']['pace'];
            $by = self::number($pace->spent) / max(self::number($pace->byNow), 0.001) * 100 - 100;

            return $this->found('pace', $one['said'], $pace->state === Pace::SPENT ? Insight::URGENT : Insight::NOTABLE, 'budget', ['percent' => sprintf('%.1F', $by), 'days' => $pace->gone, 'of' => $pace->of], abs($by), substr($figures->days()->endDate(), 0, 7), $by < 0 ? Insight::DOWN : Insight::UP);
        }, $this->attention->pace($figures));
    }
}
