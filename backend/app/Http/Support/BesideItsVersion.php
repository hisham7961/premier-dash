<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Budgeting\Versions\OnTheBudgetsPage;
use App\Models\BudgetVersion;

/** Which version says an amount, for every page that shows budgets by their rows. */
final class BesideItsVersion
{
    /**
     * Beside each period the version that says its amount, where there is one. Its amounts are the ones shown.
     *
     * @param  list<array<string, mixed>>  $groups  as the engine of budgets measures them
     * @return list<array<string, mixed>>
     */
    public static function of(array $groups): array
    {
        $its = OnTheBudgetsPage::versions(array_values(array_unique(array_filter(array_merge(...array_map(static fn (array $one): array => array_column($one['periods'], 'budget_version_id'), $groups))))));

        foreach ($groups as &$group) {
            foreach ($group['periods'] as &$period) {
                $period['version'] = self::said($its[$period['budget_version_id'] ?? 0] ?? null);
            }
        }

        return $groups;
    }

    /** @return ?array{id: int, number: int, legal_entity_id: int, approved_at: ?string} */
    public static function said(?BudgetVersion $one): ?array
    {
        return $one === null ? null : ['id' => (int) $one->id, 'number' => $one->number, 'legal_entity_id' => (int) $one->legal_entity_id, 'approved_at' => $one->decided_at?->toIso8601String()];
    }
}
