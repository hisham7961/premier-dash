<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Guard;

use App\Domain\Access\Permissions;
use App\Domain\Intelligence\FactSource as From;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\Insights\Detectors;
use App\Domain\Intelligence\Insights\Watch;
use App\Domain\Intelligence\Insights\Watch\WhyItMoved as Why;
use App\Domain\Strategy\Contracts\AsksForAGuardian;
use App\Domain\Strategy\Profile\Knowledge;
use Illuminate\Contracts\Container\Container;

/**
 * Every question the guardians ask, each with the detector of the platform that answers it.
 *
 * Nothing is worked out here. A detector that the Insights Center asks is the same class with the same
 * method; what a company sets otherwise is the limit it speaks from.
 */
final class Questions
{
    /** Not asked of an engine of figures. */
    public const SOURCES = 'sources_behind';

    public const OUTSIDE = 'told_by_another_part';

    /** @var array<string, array{0: class-string<AnswersNobody&Detector>, 1?: array<string, mixed>}> */
    private const ANSWERED_BY = [
        'revenue_shift' => [Detectors\RevenueShift::class],
        'anomalous_period' => [Detectors\AnomalousPeriod::class],
        'slowing_sales' => [Watch\SlowingSales::class],
        'falling_product' => [Watch\LinesOfSales::class, ['dimension' => 'product']],
        'falling_category' => [Watch\LinesOfSales::class, ['dimension' => 'category']],
        'falling_country' => [Watch\LinesOfSales::class, ['dimension' => 'country']],
        'falling_sales_team' => [Watch\LinesOfSales::class, ['dimension' => 'sales_team']],
        'recurring_revenue_shift' => [Detectors\RecurringRevenueShift::class],
        'sales_ahead' => [Watch\SalesAhead::class],
        'behind_target' => [Watch\BehindTarget::class],
        'margin_compression' => [Detectors\MarginCompression::class],
        'creeping_cost' => [Watch\CreepingCost::class],
        'unfavourable_mix' => [Watch\UnfavourableMix::class],
        'costs_outgrow_revenue' => [Watch\CostsOutgrowRevenue::class],
        'unusual_expense' => [Detectors\UnusualExpense::class],
        'budget_variance' => [Detectors\BudgetVariance::class],
        'important_customers_buy_less' => [Watch\ImportantCustomersBuyLess::class],
        'customer_inactivity' => [Detectors\CustomerInactivity::class],
        'fewer_customers_return' => [Watch\FewerCustomersReturn::class],
        'customer_concentration' => [Detectors\Concentration::class],
        'churn_rising' => [Detectors\ChurnRising::class],
        'upcoming_renewals' => [Detectors\UpcomingRenewals::class],
        'stock_runs_out' => [Watch\ShelvesAhead::class],
        'inventory_shortage' => [Detectors\InventoryShortage::class],
        'growth_without_stock' => [Watch\ShelvesAhead::class, ['growing' => true]],
        'excess_inventory' => [Detectors\ExcessInventory::class],
        'supplier_price_increase' => [Detectors\SupplierPriceIncrease::class],
        'creeping_supplier_prices' => [Watch\CreepingSupplierPrices::class],
        'late_supply' => [Watch\SupplyInTrouble::class, ['which' => 'late_supply']],
        'incomplete_supply' => [Watch\SupplyInTrouble::class, ['which' => 'incomplete_supply']],
        'one_supplier' => [Watch\SupplyInTrouble::class, ['which' => 'one_supplier']],
        'forecast_cash_shortage' => [Detectors\CashShortage::class],
        'commitments_ahead' => [Watch\CommitmentsAhead::class],
        'receivables_growth' => [Detectors\Receivables::class],
        'growing_product' => [Watch\LinesOfSales::class, ['dimension' => 'product', 'rising' => true]],
        'growing_category' => [Watch\LinesOfSales::class, ['dimension' => 'category', 'rising' => true]],
        'growing_country' => [Watch\LinesOfSales::class, ['dimension' => 'country', 'rising' => true]],
        'late_deliveries' => [Watch\WorkInTrouble::class, ['which' => 'late_deliveries']],
        'work_piles_up' => [Watch\WorkInTrouble::class, ['which' => 'work_piles_up']],
        'data_quality_issues' => [Detectors\DataQualityIssues::class],
    ];

    /** @var array<string, Question>|null */
    private ?array $all = null;

    /** @var array<string, AsksForAGuardian> whoever brought a question from a module above */
    private array $broughtBy = [];

    /** @param  iterable<AsksForAGuardian>  $askers */
    public function __construct(private readonly Container $app, private readonly iterable $askers = []) {}

    /** @return array<string, Question> */
    public function all(): array
    {
        if ($this->all !== null) {
            return $this->all;
        }

        $sales = [From::SALES_LINES];
        $lines = static fn (string $of, string $family = 'sales'): array => ['falls_'.$of, $family, Why::SALES, $sales, 'of' => $of];
        $questions = [
            Guardians::REVENUE => [
                'revenue_shift' => ['sales_fall', 'sales', Why::SALES, $sales, 'badWhen' => 'down'],
                'slowing_sales' => ['sales_fall', 'sales', Why::SALES, $sales],
                'anomalous_period' => ['unusual_days', 'look', Why::SALES, $sales, 'forEach' => false],
                'falling_product' => $lines('product'), 'falling_category' => $lines('category'),
                'falling_country' => $lines('country'), 'falling_sales_team' => $lines('sales_team'),
                'recurring_revenue_shift' => ['subscriptions_shrink', 'renewals', null, [From::SUBSCRIPTIONS], 'badWhen' => 'down'],
                'sales_ahead' => ['sales_ahead_fall', 'sales', Why::SALES, $sales, 'ahead' => 'days'],
                // What these two rest on follows from what was set, and `RestsOnWhatWasSet` tells it.
                'behind_target' => ['behind_target', 'target', Why::SALES, []],
            ],
            Guardians::PROFIT => [
                'margin_compression' => ['margin_erodes', 'margin', Why::MARGIN, $sales, 'badWhen' => 'down'],
                'creeping_cost' => ['margin_erodes', 'margin', Why::MARGIN, $sales],
                'unfavourable_mix' => ['mix_shifts', 'mix', Why::MARGIN, $sales],
                'costs_outgrow_revenue' => ['costs_outgrow_revenue', 'costs', Why::COSTS, [From::OPERATING_EXPENSE_LINES, From::INCOME_LINES]],
                'unusual_expense' => ['unusual_expense', 'costs', Why::COSTS, [From::OPERATING_EXPENSE_LINES], 'badWhen' => 'up'],
                'budget_variance' => ['off_budget', 'costs', null, []],
            ],
            Guardians::CUSTOMER => [
                'important_customers_buy_less' => ['customer_buys_less', 'customers', Why::CUSTOMERS, $sales, 'of' => 'customer'],
                'customer_inactivity' => ['customer_buys_less', 'customers', Why::CUSTOMERS, $sales, 'of' => 'customer'],
                'fewer_customers_return' => ['fewer_return', 'customers', Why::CUSTOMERS, $sales],
                'customer_concentration' => ['hangs_on_one_customer', 'spread', null, $sales, 'forEach' => false],
                'churn_rising' => ['subscribers_leave', 'renewals', null, [From::SUBSCRIPTIONS]],
                'upcoming_renewals' => ['renewal_due', 'renewals', null, [From::SUBSCRIPTIONS], 'ahead' => 'days'],
            ],
            Guardians::INVENTORY => [
                'stock_runs_out' => ['stock_runs_out', 'stock_out', Why::STOCK, [From::INVENTORY, From::SALES_LINES], 'of' => 'product', 'ahead' => 'days'],
                'inventory_shortage' => ['stock_runs_out', 'stock_out', Why::STOCK, [From::INVENTORY, From::SALES_LINES], 'of' => 'product'],
                'growth_without_stock' => ['stock_runs_out', 'stock_out', Why::STOCK, [From::INVENTORY, From::SALES_LINES], 'of' => 'product', 'ahead' => 'days'],
                'excess_inventory' => ['too_much_stock', 'overstock', Why::STOCK, [From::INVENTORY, From::SALES_LINES], 'of' => 'product'],
            ],
            Guardians::SUPPLIER => [
                'supplier_price_increase' => ['supplier_dearer', 'supply_price', Why::SUPPLY, [From::PURCHASE_LINES]],
                'creeping_supplier_prices' => ['supplier_dearer', 'supply_price', Why::SUPPLY, [From::PURCHASE_LINES]],
                'late_supply' => ['supplier_late', 'supply_late', Why::SUPPLY, [From::RECEIPTS], 'of' => 'supplier'],
                'incomplete_supply' => ['supplier_late', 'supply_late', Why::SUPPLY, [From::PURCHASE_LINES], 'of' => 'supplier'],
                'one_supplier' => ['hangs_on_one_supplier', 'one_supplier', null, [From::PURCHASE_LINES], 'forEach' => false],
            ],
            Guardians::CASH => [
                'forecast_cash_shortage' => ['cash_runs_short', 'cash', Why::CASH, [From::INVOICES], 'ahead' => 'days', 'forEach' => false, 'mayBeCritical' => true],
                'commitments_ahead' => ['cash_runs_short', 'cash', Why::CASH, [From::INVOICES], 'ahead' => 'days'],
                'receivables_growth' => ['customers_pay_late', 'collect', Why::CASH, [From::INVOICES]],
            ],
            Guardians::MARKET => [
                'growing_product' => ['grows_product', 'growth', Why::GROWTH, $sales, 'of' => 'product', 'isAChance' => true],
                'growing_category' => ['grows_category', 'growth', Why::GROWTH, $sales, 'of' => 'category', 'isAChance' => true],
                'growing_country' => ['grows_country', 'growth', Why::GROWTH, $sales, 'of' => 'country', 'isAChance' => true],
                self::OUTSIDE => ['told_from_outside', 'outside', null, []],
            ],
            Guardians::OPERATIONAL => [
                'late_deliveries' => ['deliveries_late', 'delivery', Why::DELIVERY, [From::DELIVERIES]],
                'work_piles_up' => ['deliveries_late', 'delivery', Why::DELIVERY, [From::DELIVERIES]],
                'data_quality_issues' => ['data_doubtful', 'data', null, [], 'forEach' => false],
                self::SOURCES => ['data_late', 'data', null, []],
            ],
        ];

        $this->all = [];

        foreach ($questions as $guardian => $of) {
            foreach ($of as $key => $one) {
                [$cause, $ways, $why, $sources] = array_slice(array_values($one), 0, 4);
                $class = self::ANSWERED_BY[$key][0] ?? null;
                $this->all[$key] = new Question(
                    $key, $guardian, $cause, $ways, $why, $sources, $one['badWhen'] ?? null, $one['of'] ?? null, $one['ahead'] ?? null,
                    $one['forEach'] ?? true, $one['isAChance'] ?? false, $one['mayBeCritical'] ?? false, $class === null ? null : class_basename($class),
                );
            }
        }

        // A company whose books are kept by hand is asked by the month, by whichever guardian has the question.
        $this->all[Watch\OwnBooksMonths::INCOME] = new Question(Watch\OwnBooksMonths::INCOME, Guardians::REVENUE, 'sales_fall', 'sales', engine: 'OwnBooksMonths');
        $this->all[Watch\OwnBooksMonths::COSTS] = new Question(Watch\OwnBooksMonths::COSTS, Guardians::PROFIT, 'costs_outgrow_revenue', 'costs', engine: 'OwnBooksMonths');

        foreach (Together::questions() as $one) {
            $this->all[$one->key] = $one;
        }

        foreach ($this->askers as $asker) {
            foreach ($asker->questions() as $one) {
                $this->all[$one->key] = $one;
                $this->broughtBy[$one->key] = $asker;
            }
        }

        return $this->all;
    }

    public function get(string $key): ?Question
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, Question> */
    public function of(string $guardian): array
    {
        return array_filter($this->all(), static fn (Question $one): bool => $one->guardian === $guardian);
    }

    /** @return list<string> what a reader has to be allowed for the answer of a question to be theirs */
    public function needs(Question $question): array
    {
        if ($question->isConnected) {
            // A page of the center above opens with its own right, and the detector names it.
            return array_values(array_filter([$this->detector($question->key)?->permission()]));
        }

        return array_values(array_unique([...($question->ways === 'data' || $question->key === self::OUTSIDE ? [] : [Permissions::STRATEGY_VIEW_FINANCE]), ...array_filter([$this->detector($question->key)?->permission()])]));
    }

    /** Null where the question is not put to a detector of figures. */
    public function detector(string $key): (AnswersNobody&Detector)|null
    {
        [$class, $with] = [...self::ANSWERED_BY[$key] ?? [null], []];

        return $class === null ? $this->broughtBy($key)?->detector($key) : $this->app->make($class, $with);
    }

    /** Null where the question is one of ours. */
    public function broughtBy(string $key): ?AsksForAGuardian
    {
        $this->all();

        return $this->broughtBy[$key] ?? null;
    }

    /** @return list<string> the guardians there are for a company, in their order: those of connected sources only where these may be asked */
    public function guardiansOf(Knowledge $who): array
    {
        foreach ($this->askers as $asker) {
            if ($asker->isOpenFor($who->company)) {
                return Guardians::EVERY;
            }
        }

        return Guardians::ALL;
    }

    /** @return array<string, string> the limits of a question that a company may set */
    public function usual(string $key): array
    {
        return Watch\OwnBooksMonths::USUAL[$key] ?? Together::USUAL[$key] ?? $this->detector($key)?->usual() ?? [];
    }
}
