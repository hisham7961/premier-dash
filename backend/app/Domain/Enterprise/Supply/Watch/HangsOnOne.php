<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Watch;

use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Enterprise\Supply\Purchases;
use App\Domain\Enterprise\Supply\Suppliers;
use App\Domain\Intelligence\Insights\Insight;
use App\Domain\Intelligence\Insights\Unavailable;
use App\Domain\Intelligence\Supply\Concentration;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** How much of what a company bought in a year came from one supplier. */
final class HangsOnOne extends OverSupply
{
    protected const USUAL = ['percent' => '60', 'urgent' => '85', 'orders' => '10'];

    protected const SCALES = ['percent', 'urgent'];

    public function __construct(private readonly Suppliers $suppliers) {}

    public function key(): string
    {
        return 'supply_hangs_on_one';
    }

    protected function look(MetricContext $context, array $companies, bool $withBooks): array|Unavailable
    {
        $found = [];

        // Two companies buy each for itself: together they hang on nobody.
        foreach ($companies as $company) {
            $all = $this->suppliers->of([$company], Purchases::of([$company], ...[...Suppliers::year(), $withBooks]), $context->reportingCurrency);
            $known = array_filter($all, static fn (object $one): bool => $one->worth->money() !== null);

            // What some of them came to is not known: no share is told of a part.
            if ($known === [] || count($known) !== count($all) || array_sum(array_map(static fn (object $one): int => $one->orders, $all)) < (int) $this->at('orders')) {
                continue;
            }

            $told = Concentration::of(array_map(static fn (object $one): mixed => $one->worth->money(), $all));
            $share = $told['share']->isAvailable() ? BigDecimal::of((string) $told['share']->decimal()) : null;

            if ($share === null || $share->isLessThan($this->at('percent'))) {
                continue;
            }

            $first = $all[$told['first']];
            $found[] = $this->found('one', ['name' => $first->name, 'percent' => self::short($share->toScale(0, RoundingMode::HalfUp)), 'n' => (string) count($all)], $share->isGreaterThanOrEqualTo($this->at('urgent')) ? Insight::URGENT : Insight::NOTABLE,
                'suppliers', ['share' => self::short($share), 'suppliers' => count($all)], $share, $company.'|'.$first->key, 'one');
        }

        return $found;
    }
}
