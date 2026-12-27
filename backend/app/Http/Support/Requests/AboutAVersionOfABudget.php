<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Budgeting\BudgetMeasure;
use App\Models\Approval;

/** Which budget, for which year and in which version. Its amounts are on its page, for whoever may read the figure. */
final class AboutAVersionOfABudget implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        $figure = (string) ($asked['figure'] ?? '');
        $its = BudgetMeasure::has($figure) ? BudgetMeasure::definition($figure) : null;
        $said->words('budget_figure', $its === null ? null : ['en' => $its->label, 'ar' => $its->labelAr], isset($asked['budget']) && $request->legal_entity_id !== null ? '/enterprise/budgets/'.(int) $asked['budget'].'?entity='.(int) $request->legal_entity_id : null)
            ->from('budget_scope', 'enterprise_plan.scopes', $asked['scope'] ?? null)->days('budget_days', $asked['from'] ?? null, $asked['to'] ?? null)->from('budget_period', 'enterprise_plan.period_types', $asked['period'] ?? null)
            ->from('budget_basis', 'enterprise_plan.bases', $asked['basis'] ?? null)->typed('budget_currency', $asked['currency'] ?? null)->typed('version', $asked['version'] ?? null);
    }
}
