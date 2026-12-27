<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\AuthorityInView;
use App\Domain\Access\CompanyContext;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\BusinessTime;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\CashFlow\CashFlowEngine;
use App\Domain\Intelligence\CashFlow\CashFlowStatement;
use App\Domain\Intelligence\CashFlow\Horizon;
use App\Domain\Intelligence\CashFlow\ToldReceipt;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Legal\EntityBooks;
use App\Models\LegalEntity;

/** The forecast of cash of one company, with what payers tell beside what the books hold, and what may not be used taken off. */
final class AheadView implements View
{
    use OfMoney;

    public const KEY = 'treasury.ahead';

    private const DAYS = 90;

    /** What comes and goes, each with how sure it is: where it stands in the statement, and whether it comes in. */
    private const PARTS = [
        'receivables' => ['receivables', 'in_window', true], 'told_money' => ['told_money', 'in_window', true], 'plans_in' => ['planning_assumptions', 'expected_in', true],
        'payables' => ['payables', 'in_window', false], 'commitments' => ['commitments', 'in_window', false], 'recurring' => ['recurring_costs', 'in_window', false], 'tax_filed' => ['taxes.filed', 'in_window', false],
        'tax_worked_out' => ['taxes.worked_out', 'in_window', false], 'legal_costs' => ['legal_costs', 'in_window', false], 'plans_out' => ['planning_assumptions', 'expected_out', false],
    ];

    public function __construct(private readonly CashFlowEngine $engine, private readonly CompanyContext $context, private readonly AuthorityInView $authority) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('ahead.title'), self::say('ahead.about'), [P::ENTERPRISE_VIEW_TREASURY, P::FINANCE_VIEW, P::FINANCE_VIEW_BANK_BALANCES], ['S8.1.3'],
            ['odoo:ledger', 'payouts', 'parcels', 'subscriptions', 'balances'], isOfDays: false, takesSeveral: false, isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        $company = self::companies($ask)[$ask->companies[0]];
        $books = EntityBooks::verifiedCompanies($company);
        $none = $books === [] ? EntityBooks::whyNotOnOdoo($company) : EntityBooks::whyKeptApart($books);

        if ($none !== null) {
            return Building::for($ask)->answer([new Covered((int) $company->id, 'odoo:ledger', null, self::whose($company), Covered::UNAVAILABLE, why: self::say('ahead.needs_books'))], method: self::say('ahead.method'), state: Answer::UNAVAILABLE);
        }

        app(SaysHowFarItIsRead::class)->ahead($ask->companies, ['payouts', 'balances', 'movements', 'subscriptions']);
        $told = $this->statement($ask, $company, $books);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures => self::atAGlance($told))
            ->block('course', self::say('blocks.course'), static fn (): Course => new Course('course', self::say('blocks.course'), 'week', array_column($told->buckets, 'bucket'), [
                ['key' => 'closing_with_assumptions', 'title' => self::say('ahead.with_assumptions'), 'values' => array_column($told->buckets, 'closing_with_assumptions')],
                ['key' => 'closing', 'title' => self::say('ahead.on_paper'), 'values' => array_column($told->buckets, 'closing')],
            ]))
            ->block('parts', self::say('blocks.parts'), static fn (): Table => self::parts($told))
            ->block('told', self::say('blocks.told'), static fn (): ?Table => self::told($told))
            ->block('restrictions', self::say('blocks.restrictions'), static fn (): ?Table => self::restricted($told))
            ->block('to_know', self::say('blocks.to_know'), static fn (): ?Sentences => $told->warnings === [] ? null : new Sentences('to_know', self::say('blocks.to_know'),
                array_map(static fn (array $one): array => ['said' => self::say('as_told', ['what' => ['en' => $one['en'], 'ar' => $one['ar']]]), 'tone' => str_starts_with((string) $one['code'], 'restricted') || str_ends_with((string) $one['code'], '_late') ? Block::WATCH : null, 'link' => null], $told->warnings)))
            ->answer([new Covered((int) $company->id, 'odoo:ledger', null, self::whose($company), Covered::COMPLETE), ...array_values(array_filter(self::coverage($ask, ['payouts', 'balances']), static fn (Covered $one): bool => $one->source !== null))], [self::say('ahead.loans')], self::say('ahead.method'));
    }

    /**
     * As the page of the forecast would tell this reader, with what they may not see left out of it by its name.
     *
     * @param  list<int>  $books
     */
    private function statement(Ask $ask, LegalEntity $company, array $books): CashFlowStatement
    {
        return $this->context->preserving(function () use ($ask, $company, $books): CashFlowStatement {
            $this->context->resolve($ask->reader, $books);
            $today = BusinessTime::today();

            return $this->authority->about($books, fn (): CashFlowStatement => $this->engine->statement(MetricContext::from($this->context, DateRange::of($today, $today), self::currency($ask, $company)), Horizon::of($today, self::DAYS, 'week')));
        });
    }

    private static function atAGlance(CashFlowStatement $told): Figures
    {
        $restricted = $told->inputs['restricted_money']['at_the_banks'] ?? null;
        $lowest = $told->hasAssumptions ? $told->minimumWithAssumptions : $told->minimum;
        $on = $told->hasAssumptions ? $told->minimumWithAssumptionsOn : $told->minimumOn;

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), array_values(array_filter([
            new Tile('opening', self::say('tiles.opening'), $told->opening, says: self::say('tiles.opening_says')),
            $restricted === null ? null : new Tile('restricted', self::say('tiles.restricted'), $restricted, says: self::say('tiles.restricted_says')),
            new Tile('lowest', self::say('tiles.lowest'), $lowest, says: $on === null ? null : self::say('tiles.lowest_says', ['day' => $on])),
            $restricted === null ? null : new Tile('lowest_usable', self::say('tiles.lowest_usable'), Liquidity::less($lowest, $restricted), says: self::say('tiles.lowest_usable_says')),
            new Tile('closing', self::say('tiles.closing'), $told->hasAssumptions ? $told->closingWithAssumptions : $told->closing, says: self::say('tiles.closing_says', ['n' => self::DAYS])),
        ])));
    }

    private static function parts(CashFlowStatement $told): Table
    {
        $rows = [];

        foreach (self::PARTS as $part => [$at, $figure, $isIn]) {
            $of = data_get($told->inputs, $at);

            if (is_array($of) && ($of[$figure] ?? null) instanceof Metric) {
                $rows[] = self::row($part, ['part' => self::say('ahead_parts.'.$part), 'way' => self::say($isIn ? 'ahead.comes_in' : 'ahead.goes_out'), 'amount' => $of[$figure], 'sure' => self::say('sure.'.($of['stratum'] ?? 'assumed'))]);
            }
        }

        return new Table('parts', self::say('blocks.parts'), [self::column('part', isMain: true), new Column('way', self::say('columns.direction')), self::column('amount', Column::FIGURE), self::column('sure')], $rows, all: count($rows), says: self::say('ahead.parts_say'));
    }

    private static function told(CashFlowStatement $told): ?Table
    {
        $items = array_slice($told->inputs['told_money']['items'] ?? [], 0, 50);

        return $items === [] ? null : new Table('told', self::say('blocks.told'), [self::column('what', isMain: true), self::column('payer'), self::column('day', Column::DAY), self::column('amount', Column::FIGURE), self::column('state', Column::STATE)],
            array_map(static fn (array $one): array => self::row($one['key'], [
                'what' => self::say('told_kinds.'.$one['kind'], ['n' => $one['count']]), 'payer' => $one['from'], 'day' => $one['on'], 'amount' => $one['amount'], 'state' => Column::state(self::say('told_standing.'.$one['standing']), $one['standing'] === ToldReceipt::LATE ? Block::WATCH : null),
            ], $one['page']), $items), all: count($told->inputs['told_money']['items']), says: self::say('ahead.told_says'));
    }

    private static function restricted(CashFlowStatement $told): ?Table
    {
        $items = $told->inputs['restricted_money']['items'] ?? [];

        return $items === [] ? null : new Table('restrictions', self::say('blocks.restrictions'), [self::column('account', isMain: true), self::column('amount', Column::FIGURE)],
            array_map(static fn (array $one): array => self::row($one['key'], ['account' => $one['account'], 'amount' => $one['amount']], $one['page']), $items), all: count($items));
    }
}
