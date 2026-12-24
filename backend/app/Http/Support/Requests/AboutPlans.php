<?php

declare(strict_types=1);

namespace App\Http\Support\Requests;

use App\Domain\Approvals\ApprovalOperation;
use App\Domain\Business\ExpenseKinds\ExpenseKind;
use App\Domain\Legal\Rules\RuleCitation;
use App\Domain\Support\Figures;
use App\Models\Approval;
use Brick\Math\BigDecimal;

/**
 * What is asked about running the business: money somebody expects that no document holds yet, and what
 * to buy next and how much of it. And what kind of expense an account is for.
 */
final class AboutPlans implements SaysWhatIsAsked
{
    public function say(Approval $request, array $asked, Said $said): void
    {
        match ((string) $request->operation) {
            ApprovalOperation::PLANNED_CASH_APPROVE => $this->plannedCash($asked, $said),
            ApprovalOperation::REORDER_APPROVE => $this->buying($asked, $said),
            ApprovalOperation::EXPENSE_KIND_APPROVE => $this->expenseKind($asked, $said),
        };
    }

    /** @param array<string, mixed> $asked */
    private function plannedCash(array $asked, Said $said): void
    {
        $said->typed('about', $asked['label'] ?? null)
            ->code('kind', 'planned_cash', $asked['direction'] ?? null)
            ->money('amount', $asked['amount'] ?? null, $asked['currency'] ?? null)
            ->day('expected_on', $asked['expected_on'] ?? null);

        if (is_string($asked['pays_for'] ?? null)) {
            // The company, the place, the tax and the two days of its period, as the statement of cash names one.
            [, , $tax, $from, $to] = [...explode(':', $asked['pays_for']), '', '', '', '', ''];

            $said->among('tax', RuleCitation::taxes(), $tax)->days('period', $from, $to);
        }

        $said->typed('note', $asked['note'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function expenseKind(array $asked, Said $said): void
    {
        $kind = ExpenseKind::named((string) ($asked['kind'] ?? ''));

        $said->expenseAccount('expense_account', $asked['account_id'] ?? null)
            ->words('kind', ['en' => $kind['en'], 'ar' => $kind['ar']])
            ->days('period', $asked['valid_from'] ?? null, $asked['valid_to'] ?? null)
            ->typed('why', $asked['reason'] ?? null)
            ->typed('evidence', $asked['evidence'] ?? null);
    }

    /** @param array<string, mixed> $asked */
    private function buying(array $asked, Said $said): void
    {
        $unit = $asked['unit'] ?? null;

        $said->typed('product', $asked['product'] ?? null)
            ->code('decision', 'buying', $asked['decision'] ?? null);

        ($asked['quantity'] ?? null) === null
            ? $said->words('quantity', Said::both('no_quantity_worked_out'))
            : $said->typed('quantity', self::measured($asked['quantity'], $unit));

        $said->typed('reorder_point', self::measured($asked['reorder_point'] ?? null, $unit))
            ->money('expected_cost', $asked['cost'] ?? null, $asked['cost_currency'] ?? null)
            ->code('stock', 'stock', $asked['risk'] ?? null)
            ->typed('reference', $asked['reference'] ?? null);
    }

    /** A quantity as it is read: without the noughts after the point, and with what it is counted in. */
    public static function measured(mixed $figure, mixed $unit): ?string
    {
        if (! is_string($figure) || ! is_numeric($figure)) {
            return null;
        }

        return trim(Figures::group((string) BigDecimal::of($figure)->strippedOfTrailingZeros()).' '.(is_string($unit) ? $unit : ''));
    }
}
