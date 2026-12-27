<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\WhatIf\Grounds;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\WhatIf\Asked;
use App\Domain\Enterprise\WhatIf\FiguresOfTheGround;
use App\Domain\Enterprise\WhatIf\GroundTold;
use App\Domain\Enterprise\WhatIf\Present;
use App\Domain\Enterprise\WhatIf\TellsAGround;
use App\Domain\Enterprise\WhatIf\WeeksOfAdvertising;
use App\Domain\Intelligence\Commerce\CostsOfASale;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\WhatIf\Models\MarketingBudget;
use App\Domain\Intelligence\WhatIf\Models\Unit;
use App\Domain\Strategy\Said;

/**
 * What was spent by account or campaign and what the shops sold in the same days.
 *
 * The return a platform claims for itself is not taken: two of them claim one order. Where the past shows how sales
 * follow the spend, that is taken; elsewhere all sales over all spend stand for each, and the answer says what that hides.
 */
final readonly class MarketingGround implements TellsAGround
{
    private const int MOST = 8;

    public function __construct(private WeeksOfAdvertising $weeks) {}

    public function model(): string
    {
        return MarketingBudget::KEY;
    }

    public function permissions(): array
    {
        return [P::ENTERPRISE_VIEW_MARKETING];
    }

    public function takesSeveral(): bool
    {
        return true;
    }

    public function tellsWhatCame(): bool
    {
        return true;
    }

    public function of(Asked $ask): GroundTold
    {
        $by = ($ask->of['by'] ?? 'source') === 'campaign' ? 'campaign' : 'source';
        $figures = new FiguresOfTheGround($ask);
        $told = $figures->totals(['store_sales_net', 'store_order_count', 'store_new_customers', 'marketing_efficiency']);
        $rows = array_values(array_filter($figures->figures->rows(['ad_spend'], [$by]), static fn (ResultRow $one): bool => $one->metrics['ad_spend']->money()?->isPositive() === true));
        usort($rows, static fn (ResultRow $one, ResultRow $other): int => $other->metrics['ad_spend']->money()?->compareTo($one->metrics['ad_spend']->money()) ?? 0);
        $rest = array_slice($rows, self::MOST);
        $rows = array_slice($rows, 0, self::MOST);
        $return = $figures->present($told['marketing_efficiency'], Unit::TIMES, 'marketing_efficiency');
        // What came is what the shops sold beside the spend, and not what was learned of it.
        $learned = isset($ask->of['came']) ? [] : $this->weeks->learnedOf($ask, $by, array_map(static fn (ResultRow $one): string => (string) $one->keys[$by], $rows));
        $parts = [];

        foreach ($rows as $row) {
            $key = (string) $row->keys[$by];
            $curve = ($learned[$key] ?? null)?->curve;
            $why = ['en' => (string) __('enterprise_whatif.ground.learned_weeks', ['n' => $learned[$key]->weeks ?? 0], 'en'), 'ar' => (string) __('enterprise_whatif.ground.learned_weeks', ['n' => $learned[$key]->weeks ?? 0], 'ar')];
            $needs = FiguresOfTheGround::needsOf('ad_spend', 'store_sales_net');
            $parts['p'.$key] = ['name' => (string) ($row->labels[$by] ?? $key), 'is_learned' => $curve !== null, 'values' => [
                'spend' => $figures->present($row->metrics['ad_spend'], Unit::MONEY, 'ad_spend'),
                // Where no bend was seen the slope is what each amount brought, inside what was ever spent.
                'return' => $curve !== null && $curve->half === null ? Present::told($curve->top->told(3), $why, null, ...$needs) : $return,
                'top' => Present::told($curve?->half === null ? null : $curve->top->told(2), $why, null, ...$needs), 'half' => Present::told($curve?->half?->told(2), $why, null, ...$needs),
                'seen_most' => Present::told(($learned[$key] ?? null)?->seenMost, $why, null, ...$needs),
            ]];
        }

        $kept = $ask->has(P::FINANCE_VIEW_PROFIT) ? $figures->totals(['store_sales_kept', ...array_values(CostsOfASale::FIGURES)], ['cost_known' => ['known']]) : null;
        $left = $kept === null ? null : CostsOfASale::left($kept);

        return new GroundTold([
            'margin' => $left === null ? Present::withheld(P::FINANCE_VIEW_PROFIT) : Present::of($left->before === [] || $kept['store_goods_cost']->isAvailable() ? $left->share : $kept['store_goods_cost'], Unit::PERCENT, $ask->days, ...FiguresOfTheGround::needsOf('store_sales_kept', ...array_values(CostsOfASale::FIGURES))),
            'order_value' => $figures->present(Pooled::ratio($told['store_sales_net'], $told['store_order_count']), Unit::MONEY, 'store_sales_net', 'store_order_count'),
            'new_share' => $figures->present(Pooled::ratio($told['store_new_customers'], $told['store_order_count'], 100), Unit::PERCENT, 'store_new_customers', 'store_order_count'),
            'weeks' => Present::told(self::weeksIn($ask)), 'beside' => $rest === [] ? Present::told('0') : $figures->present(Pooled::sum(array_map(static fn (ResultRow $one): Metric => $one->metrics['ad_spend'], $rest)), Unit::MONEY, 'ad_spend'),
        ], $parts, [
            Said::of('enterprise_whatif.ground.marketing_return'), ...($rest === [] ? [] : [Said::of('enterprise_whatif.ground.rest_of_the_accounts', ['n' => count($rest)])]),
        ], [['key' => 'by', 'options' => array_map(static fn (string $one): array => ['value' => $one, 'title' => Said::of('enterprise_whatif.by.'.$one)], ['source', 'campaign']), 'value' => $by]]);
    }

    private static function weeksIn(Asked $ask): string
    {
        return (string) min(52, max(1, (int) round($ask->days->days() / 7)));
    }
}
