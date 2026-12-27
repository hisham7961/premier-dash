<?php

declare(strict_types=1);

namespace App\Domain\Connect\Adapters\Shapes;

use App\Domain\Connect\Contracts\ShapesARow;

/** What Microsoft tells of the budget of a campaign: one number, and beside it whether it is that of a day, of the whole time, or shared with others. */
final class MicrosoftAds implements ShapesARow
{
    public function shape(string $dataset, array $told): array
    {
        // Each campaign that shares one is told the whole of it, and it would count as often as there are campaigns.
        $isShared = (int) ($told['BudgetId'] ?? 0) !== 0;
        $isOfADay = str_starts_with((string) ($told['BudgetType'] ?? ''), 'DailyBudget');

        return [$told + [
            '@of_a_day' => $isOfADay && ! $isShared ? $told['DailyBudget'] ?? null : null,
            '@of_all' => ($told['BudgetType'] ?? null) === 'LifetimeBudgetStandard' && ! $isShared ? $told['DailyBudget'] ?? null : null,
        ]];
    }
}
