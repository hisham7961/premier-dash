<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Watch;

use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;

/** Budgets that were moved sharply with something else moving since. */
final class BudgetWasMoved extends OverAdvertising
{
    /** By how many of a hundred claimed orders a day have to have moved. */
    protected const USUAL = ['percent' => '15', 'urgent' => '50'];

    protected const SCALES = ['percent', 'urgent'];

    public function __construct(AdAccounts $accounts, private readonly Attention $attention)
    {
        parent::__construct($accounts);
    }

    public function key(): string
    {
        return 'ad_budget_was_moved';
    }

    protected function look(AdFigures $figures): array|Unavailable
    {
        $found = [];
        ['told' => $told, 'left' => $left] = $this->attention->budgets($figures);
        $more = $left === 0 ? [] : [self::both(Attention::notLookedAt($left))];

        foreach ($told as $one) {
            $by = $one['of']['moved']['attributed_orders'];

            if ($by === null || $by->abs()->isLessThan($this->at('percent'))) {
                continue;
            }

            $isWorse = $by->isNegative() && $by->abs()->isGreaterThanOrEqualTo($this->at('urgent'));
            $found[] = $this->found('budget', $one['said'], $isWorse ? Insight::URGENT : Insight::NOTABLE, 'campaigns', ['percent' => (string) $by, 'changes' => count($one['of']['its']->changes), 'first' => $one['of']['its']->first(), 'last' => $one['of']['its']->last()],
                $by, $one['campaign'].'@'.$one['of']['its']->first(), $by->isNegative() ? Insight::DOWN : Insight::UP, $more);
        }

        return $found === [] && $left > 0 ? self::notKnown(Attention::notLookedAt($left)) : $found;
    }
}
