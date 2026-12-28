<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Guard;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Enterprise\Center\EnterpriseSwitch;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Watch\Questions as OfAdvertising;
use App\Domain\Enterprise\Marketing\WhatElse;
use App\Domain\Enterprise\Operations\Standing;
use App\Domain\Enterprise\Supply\Watch\Questions as OfSupply;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Intelligence\Commerce\CommercialAudit as Audit;
use App\Domain\Intelligence\Commerce\CostsOfASale;
use App\Domain\Intelligence\Insights\AnswersNobody;
use App\Domain\Intelligence\Insights\Detector;
use App\Domain\Intelligence\MoneyAnomalies\MoneyAnomalies;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Domain\Strategy\Contracts\AsksForAGuardian;
use App\Domain\Strategy\Guard\Guardians as G;
use App\Domain\Strategy\Guard\Question;
use App\Domain\Strategy\Said;
use App\Models\FabricDrift;
use App\Models\LegalEntity;
use Illuminate\Contracts\Container\Container;

/**
 * What the guardians of a connected company ask, whose detector answers it, and what it rests on. What an area
 * worked out for its own pages is asked for here and nothing is reckoned a second time. A company whose center is
 * closed or whose work is stopped is asked nothing.
 */
final class Questions implements AsksForAGuardian
{
    /**
     * By the guardian: the cause, the ways, the datasets it rests on, and what is not as usual: `why` where a figure of
     * some days is held against the days before, `each` where every subject is a matter of its own, `grave` where it may
     * be critical, `joins` where it is a part of a matter that another guardian owns, `whole` where it tells all of such a
     * matter, `before` where days before of which nothing is known would look like a change, `rests` where it rests on more
     * days up to the last one than those asked about and as many before.
     */
    private const ASKED = [
        G::CONNECTED_SOURCES => [
            'account_needs_somebody' => ['source_stands_still', 'data', [], 'each'],
            'source_tells_otherwise' => ['source_changed', 'data', [], 'each'],
        ],
        G::MARKETING => [
            'ad_budget_was_moved' => ['ad_budget_moved', 'advertising', ['ad_days', 'campaigns'], 'each', 'why'],
            'ad_spend_leaves_its_plan' => ['ad_spend_off_plan', 'advertising', ['ad_days'], 'each', 'why'],
            'ad_new_customers_cost_more' => ['new_customers_dearer', 'advertising', ['ad_days', 'orders'], 'why', 'before'],
            'ad_claims_beyond_sales' => ['ad_claims_beyond_sales', 'look', ['ad_days', 'orders'], 'why'],
            'ad_people_tire_of_it' => ['ads_tire', 'advertising', ['ad_days'], 'each', 'why'],
            'ads_run_without_stock' => ['ads_without_stock', 'advertising_stock', ['ad_days', 'orders', 'stock'], 'grave'],
            'less_is_left_by_advertising' => ['margin_erodes', 'margin', ['orders', 'ad_days'], 'why', 'before', 'joins' => [G::PROFIT, 'margin_erodes']],
        ],
        G::COMMERCE => [
            'store_sales_fell' => ['sales_fall', 'sales', ['orders'], 'why', 'grave', 'whole', 'rests' => Ask\SalesFell::RESTS_ON, 'joins' => [G::REVENUE, 'sales_fall']],
            'less_is_left_of_a_sale' => ['margin_erodes', 'margin', ['orders'], 'why', 'grave', 'whole', 'before', 'joins' => [G::PROFIT, 'margin_erodes']],
            'sold_below_its_cost' => ['sold_below_cost', 'price', ['orders'], 'each'],
            'an_offer_loses' => ['offer_loses', 'price', ['orders'], 'each'],
            'little_is_left' => ['little_left', 'price', ['orders'], 'each'],
            'prices_stand_apart' => ['prices_apart', 'price', ['orders', 'listings'], 'each'],
            'more_comes_back' => ['returns_rise', 'returns', ['orders', 'returns'], 'each', 'why', 'before'],
            'orders_nobody_paid' => ['orders_unpaid', 'unpaid', ['orders'], 'why', 'before'],
        ],
        G::TREASURY => [
            'payout_did_not_come' => ['payout_late', 'payer', ['payouts', 'movements'], 'each', 'grave'],
            'payout_came_short' => ['payout_short', 'payer', ['payouts', 'movements'], 'each'],
            'cash_at_the_door' => ['cod_overdue', 'payer', ['parcels'], 'each'],
            'a_fee_rose' => ['fee_rose', 'payer', ['orders'], 'each'],
            'a_fee_is_new' => ['fee_rose', 'payer', ['charges'], 'each'],
            'a_fee_at_the_bank' => ['fee_rose', 'payer', ['movements'], 'each'],
            'money_nobody_explains' => ['money_unexplained', 'look', ['movements'], 'each'],
            'records_do_not_agree' => ['records_apart', 'look', ['orders'], 'each'],
            'dispute_can_be_answered' => ['dispute_ends', 'dispute', ['disputes'], 'each', 'grave'],
            'cash_ahead' => ['cash_runs_short', 'cash', [], 'grave', 'joins' => [G::CASH, 'cash_runs_short']],
            'budget_passed_a_limit' => ['budget_limit', 'costs', [], 'each', 'grave'],
            'money_is_missing' => ['money_missing', 'look', [], 'each'],
            'less_is_left_by_fees' => ['margin_erodes', 'margin', ['orders'], 'why', 'before', 'joins' => [G::PROFIT, 'margin_erodes']],
        ],
        G::SUPPLY => [
            'supply_order_is_late' => ['order_late', 'supply_late', ['supplies'], 'each'],
            'supply_goods_cost_more_here' => ['goods_dearer', 'supply_price', ['supplies'], 'each'],
            'supply_runs_out_first' => ['stock_ends', 'stock_out', ['stock'], 'each', 'grave'],
            'supply_lot_is_not_sold_in_time' => ['lot_expires', 'overstock', ['stock'], 'each'],
            'supply_hangs_on_one' => ['hangs_on_one_supplier', 'one_supplier', ['supplies'], 'joins' => [G::SUPPLIER, 'hangs_on_one_supplier']],
            'supply_carrier_does_worse' => ['carrier_worse', 'carrier', ['parcels'], 'each'],
            'bought_beside_the_agreement' => ['beside_agreement', 'agreed', [], 'each'],
            'less_is_left_by_goods' => ['margin_erodes', 'margin', ['orders'], 'why', 'before', 'joins' => [G::PROFIT, 'margin_erodes']],
        ],
        G::TECHNOLOGY => [
            'service_is_down' => ['service_down', 'service', [], 'each', 'grave'],
            'tool_costs_jump' => ['cloud_cost_jumps', 'tool_costs', ['cost_lines'], 'each'],
            'paid_and_idle' => ['paid_and_idle', 'tool_costs', ['resources'], 'each'],
            'contract_ends' => ['contract_ends', 'contract', ['resources'], 'each'],
            'subscribers_are_leaving' => ['subscribers_leave', 'renewals', ['subscriptions'], 'before', 'joins' => [G::CUSTOMER, 'subscribers_leave']],
            'project_leaves_its_plan' => ['project_off_plan', 'project', ['work_items'], 'each'],
            'warning_got_old' => ['warning_old', 'warning', ['incidents'], 'each'],
        ],
        G::EXCELLENCE => [
            'work_misses_its_target' => ['work_off_target', 'process', [], 'each'],
            'work_is_late' => ['work_late', 'process', [], 'each'],
            'work_waits' => ['work_waits', 'process', [], 'each'],
            'work_comes_back' => ['work_sent_back', 'process', [], 'each'],
            'work_goes_another_way' => ['work_another_way', 'process', [], 'each'],
            'work_slows' => ['work_slows', 'process', [], 'each'],
            'tool_is_paid_twice' => ['paid_twice', 'tool_costs', ['resources'], 'each'],
        ],
    ];

    /** @var array<string, bool> */
    private array $open = [];

    public function __construct(private readonly Container $app, private readonly EnterpriseSwitch $switch, private readonly HowItIsRead $read) {}

    public function questions(): array
    {
        $all = [];

        foreach (self::ASKED as $guardian => $its) {
            foreach ($its as $key => $one) {
                $all[] = new Question(
                    $key, $guardian, $one[0], $one[1], in_array('why', $one, true) ? 'connected' : null, $one[2], forEach: in_array('each', $one, true), mayBeCritical: in_array('grave', $one, true),
                    isConnected: true, joins: $one['joins'] ?? null, tellsTheWhole: in_array('whole', $one, true), isHeldAgainstBefore: in_array('before', $one, true), restsOnDays: $one['rests'] ?? 0,
                );
            }
        }

        return $all;
    }

    public function detector(string $key): (AnswersNobody&Detector)|null
    {
        $make = fn (string $class, string $right, array $with = []): Detector => $this->app->make($class, ['key' => $key, 'right' => $right, ...$with]);
        $selling = fn (string $kind, string $right = P::ENTERPRISE_VIEW_COMMERCE): Detector => $make(Ask\SellingIsOdd::class, $right, ['kind' => $kind]);
        $left = static fn (string $right, array $mine, array $also = []): Detector => $make(Ask\LessIsLeft::class, $right, ['mine' => $mine, 'also' => [P::FINANCE_VIEW_PROFIT, ...$also]]);
        $work = static fn (string ...$kinds): Detector => $make(Ask\WorkStandsOut::class, P::ENTERPRISE_VIEW_OPERATIONS, ['kinds' => $kinds]);
        $money = static fn (string ...$kinds): Detector => $make(Ask\MoneyAsks::class, P::ENTERPRISE_VIEW_TREASURY, ['kinds' => $kinds, 'also' => [P::ENTERPRISE_VIEW_BANK_DETAILS]]);

        return OfAdvertising::detector($key) ?? OfSupply::detector($key) ?? match ($key) {
            'account_needs_somebody' => $make(Ask\AccountNeedsSomebody::class, P::ENTERPRISE_VIEW),
            'source_tells_otherwise' => $make(Ask\SourceTellsOtherwise::class, P::ENTERPRISE_VIEW_TRUST),
            'ads_run_without_stock' => $make(Ask\SpendWithoutStock::class, P::ENTERPRISE_VIEW_MARKETING, ['also' => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_SUPPLY]]),
            'less_is_left_by_advertising' => $left(P::ENTERPRISE_VIEW_MARKETING, [CostsOfASale::ADVERTISING], [P::ENTERPRISE_VIEW_COMMERCE]),
            'store_sales_fell' => $make(Ask\SalesFell::class, P::ENTERPRISE_VIEW_COMMERCE),
            'less_is_left_of_a_sale' => $left(P::ENTERPRISE_VIEW_COMMERCE, [Ask\LessIsLeft::WHOLE, 'price', 'marketplace_fee', 'way_back', 'dispute']),
            'sold_below_its_cost' => $selling(Audit::BELOW_COST),
            'an_offer_loses' => $selling(Audit::OFFER_LOSES),
            'little_is_left' => $selling(Audit::LITTLE_LEFT),
            'prices_stand_apart' => $selling(Audit::PRICES_APART),
            'more_comes_back' => $selling(Audit::RETURNS),
            'orders_nobody_paid' => $make(Ask\OrdersNobodyPaid::class, P::ENTERPRISE_VIEW_COMMERCE),
            'payout_did_not_come' => $make(Ask\PayoutsInTrouble::class, P::ENTERPRISE_VIEW_TREASURY, ['areShort' => false]),
            'payout_came_short' => $make(Ask\PayoutsInTrouble::class, P::ENTERPRISE_VIEW_TREASURY, ['areShort' => true]),
            'cash_at_the_door' => $make(Ask\CashAtTheDoor::class, P::ENTERPRISE_VIEW_TREASURY),
            'a_fee_rose' => $selling(Audit::FEE_ROSE, P::ENTERPRISE_VIEW_TREASURY),
            'a_fee_is_new' => $money(MoneyAnomalies::RATE_HIGHER),
            'a_fee_at_the_bank' => $money(MoneyAnomalies::FEE_NEW, MoneyAnomalies::FEE_HIGHER),
            'money_nobody_explains' => $money(MoneyAnomalies::GAP, MoneyAnomalies::TWICE, MoneyAnomalies::UNEXPLAINED, MoneyAnomalies::UNUSUAL),
            'records_do_not_agree' => $selling(Audit::RECORDS_APART, P::ENTERPRISE_VIEW_TREASURY),
            'dispute_can_be_answered' => $make(Ask\DisputeEnds::class, P::ENTERPRISE_VIEW_TREASURY),
            'cash_ahead' => $make(Ask\CashAhead::class, P::ENTERPRISE_VIEW_TREASURY),
            'budget_passed_a_limit' => $make(Ask\BudgetPassedALimit::class, P::ENTERPRISE_VIEW_TREASURY),
            'money_is_missing' => $make(Ask\MoneyIsMissing::class, P::ENTERPRISE_VIEW_TREASURY),
            'less_is_left_by_fees' => $left(P::ENTERPRISE_VIEW_TREASURY, ['payment_fee'], [P::ENTERPRISE_VIEW_COMMERCE]),
            'bought_beside_the_agreement' => $make(Ask\BoughtBesideTheAgreement::class, P::ENTERPRISE_VIEW_SUPPLY),
            'less_is_left_by_goods' => $left(P::ENTERPRISE_VIEW_SUPPLY, ['goods', 'delivery'], [P::ENTERPRISE_VIEW_COMMERCE]),
            'service_is_down' => $make(Ask\ServiceIsDown::class, P::ENTERPRISE_VIEW_TECHNOLOGY),
            'tool_costs_jump' => $make(Ask\CostJumped::class, P::ENTERPRISE_VIEW_TECHNOLOGY),
            'paid_and_idle' => $make(Ask\PaidAndIdle::class, P::ENTERPRISE_VIEW_TECHNOLOGY),
            'contract_ends' => $make(Ask\ContractEnds::class, P::ENTERPRISE_VIEW_TECHNOLOGY),
            'subscribers_are_leaving' => $make(Ask\SubscribersLeave::class, P::ENTERPRISE_VIEW_TECHNOLOGY),
            'project_leaves_its_plan' => $make(Ask\ProjectOffPlan::class, P::ENTERPRISE_VIEW_TECHNOLOGY),
            'warning_got_old' => $make(Ask\WarningGotOld::class, P::ENTERPRISE_VIEW_TECHNOLOGY),
            'work_misses_its_target' => $work(Standing::TARGET_MISSED),
            'work_is_late' => $work(Standing::LATE),
            'work_waits' => $work(Standing::WAITING),
            'work_comes_back' => $work(Standing::DONE_AGAIN),
            'work_goes_another_way' => $work(Standing::ANOTHER_WAY),
            'work_slows' => $make(Ask\WorkSlows::class, P::ENTERPRISE_VIEW_OPERATIONS),
            'tool_is_paid_twice' => $make(Ask\PaidTwice::class, P::ENTERPRISE_VIEW_OPERATIONS),
            default => null,
        };
    }

    public function isOpenFor(LegalEntity $company): bool
    {
        return $this->switch->worksFor($company);
    }

    public function standing(LegalEntity $company, array $sources, DateRange $days, int $atLeast = 0): array
    {
        return $this->read->of($company, $sources, $days, $atLeast);
    }

    public function besides(Question $question, LegalEntity $company, DateRange $days): array
    {
        $before = $days->previous();
        $its = $this->app->make(InsideOneCompany::class)->run($company, fn (): array => WhatElse::between(
            AdFigures::within(MetricContext::from($this->app->make(CompanyContext::class), $days, FigureNow::currencyOf($company)), null), [$before->startDate(), $before->endDate()], [$days->startDate(), $days->endDate()],
        ));
        $needs = ['season' => [], 'promotion' => [P::ENTERPRISE_VIEW_COMMERCE], 'outage' => [P::ENTERPRISE_VIEW_COMMERCE], 'stock' => [P::ENTERPRISE_VIEW_COMMERCE, P::ENTERPRISE_VIEW_SUPPLY]];
        $told = array_map(static fn (array $one): array => ['key' => $one['kind'], 'said' => $one['said'], 'needs' => $needs[$one['kind']] ?? [P::ENTERPRISE_VIEW_MARKETING]], array_values(array_filter($its['found'], static fn (array $one): bool => isset($needs[$one['kind']]) || $one['kind'] === 'others')));
        $changed = FabricDrift::query()->where('legal_entity_id', $company->id)->where('state', FabricDrift::OPEN)->whereIn('dataset', $question->sources)->where('from_day', '<=', $days->endDate())->count();

        return $changed === 0 ? $told : [...$told, ['key' => 'source', 'said' => Said::of('enterprise_guard.besides.source', ['n' => $changed]), 'needs' => [P::ENTERPRISE_VIEW]]];
    }
}
