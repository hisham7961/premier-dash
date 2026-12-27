<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\Versions\HeldPeriod;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Enterprise\Planning\GroupPlan;
use App\Domain\Enterprise\Planning\GroupPlans;
use App\Domain\Enterprise\Planning\PlanLine;
use App\Domain\Enterprise\Planning\PlanReading;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Money\Money;
use App\Models\LegalEntity;

/** The budgets that hold beside what happened: the difference, what it is made of, what is bound and what is still free. */
class PlanView implements View
{
    use OfPlans;

    public const KEY = 'treasury.plan';

    private const array PARTS = ['day', 'rate', 'number', 'mix', 'price', 'not_explained'];

    public function __construct(private readonly PlanReading $plans, private readonly GroupPlans $groups) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('views.plan'), self::say('views.plan_about'), self::needs(), ['D11.03', 'D05.12'], [], isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        ['lines' => $lines, 'hidden' => $hidden] = $this->plans->of($companies, $ask->days->startDate(), $ask->days->endDate(), $ask->has(...), isWanted: $this->isWanted(...));
        $told = array_values(array_unique(array_column($lines, 'company')));

        return Building::for($ask)
            ->block('plans', self::say('blocks.plans'), static fn (): ?Table => self::table($lines, $companies))
            ->block('group', self::say('blocks.group'), fn (): ?Table => self::together($this->groups->of($lines, self::currency($ask, $companies[array_key_first($companies)]), $ask->has(P::FINANCE_VIEW_CONSOLIDATION))))
            ->block('group_says', self::say('blocks.group_says'), fn (): ?Sentences => self::whatWasAdded($this->groups->of($lines, self::currency($ask, $companies[array_key_first($companies)]), $ask->has(P::FINANCE_VIEW_CONSOLIDATION)), GroupPlans::overOtherDays($lines)))
            ->block('course', self::say('blocks.course'), static fn (): ?Course => self::course($lines))
            ->block('parts', self::say('blocks.parts'), fn (): ?Table => $this->madeOf($lines))
            ->block('to_know', self::say('blocks.to_know'), static fn (): ?Sentences => $hidden === 0 ? null : new Sentences('to_know', self::say('blocks.to_know'), [['said' => self::say('views.hidden', ['n' => $hidden]), 'tone' => null, 'link' => null]]))
            ->answer(array_values(array_map(static fn (int $id, $one) => self::covered($one, in_array($id, $told, true), $hidden === 0 ? 'views.no_plan' : 'views.no_plan_you_may_see'), array_keys($companies), $companies)), method: self::say('views.plan_method'),
                state: $lines === [] ? Answer::UNAVAILABLE : null);
    }

    protected function isWanted(HeldPlan $one): bool
    {
        return true;
    }

    /**
     * @param  list<PlanLine>  $lines
     * @param  array<int, LegalEntity>  $companies
     */
    private static function table(array $lines, array $companies): ?Table
    {
        return $lines === [] ? null : new Table('plans', self::say('blocks.plans'), array_values(array_filter([
            self::column('budget', isMain: true), count($companies) === 1 ? null : self::column('company'), self::column('counted'), ...array_map(static fn (string $one): Column => self::column($one, Column::FIGURE), ['planned', 'actual', 'difference', 'difference_percent', 'committed', 'free']), self::column('standing', Column::STATE),
        ])), array_map(static function (PlanLine $one) use ($companies): array {
            [$state, $tone] = self::standing($one);

            return ['key' => $one->plan->key, 'cells' => [
                'budget' => self::called($one->plan), 'counted' => self::say('counted', ['basis' => self::say('bases.'.$one->plan->basis()), 'tax' => self::say('tax.'.match ($one->plan->withTax()) {
                    true => 'with', false => 'without', null => 'not_said'
                })]),
                'planned' => $one->planned, 'actual' => $one->actual, 'difference' => $one->compared['variance'], 'difference_percent' => $one->compared['variance_percent'], 'committed' => $one->committed, 'free' => $one->free, 'standing' => Column::state(self::say('standing.'.$state), $tone),
            ] + (count($companies) === 1 ? [] : ['company' => self::whose($companies[$one->company])]), 'link' => self::pageOf($one->plan, $one->company), 'tone' => $tone === Block::GOOD ? null : $tone];
        }, $lines), all: count($lines), says: self::say('views.plans_say'));
    }

    /** @return array{string, ?string} whether it goes well, by the kind of figure: more is good of what is earned and bad of what is spent */
    private static function standing(PlanLine $one): array
    {
        $status = (string) $one->compared['status'];

        return match ($status) {
            'over' => [$status, Block::WATCH],
            'at_risk' => [$status, Block::WATCH],
            'met' => [$status, Block::GOOD],
            'unknown' => [$status, null],
            default => $one->free->money()?->isNegative() === true ? ['bound_beyond', Block::WATCH] : [$status, Block::GOOD],
        };
    }

    /** @param  list<GroupPlan>  $groups */
    private static function together(array $groups): ?Table
    {
        return $groups === [] ? null : new Table('group', self::say('blocks.group'), [self::column('figure', isMain: true), self::column('begins', Column::DAY), self::column('ends', Column::DAY), self::column('companies'), ...array_map(static fn (string $one): Column => self::column($one, Column::FIGURE), ['planned', 'actual', 'difference', 'committed', 'between'])],
            array_map(static fn (GroupPlan $one): array => ['key' => implode('-', ['group', $one->measure, $one->from(), $one->until()]), 'cells' => [
                'figure' => self::say('as_told', ['what' => self::figure($one->measure)]), 'begins' => $one->from(), 'ends' => $one->until(), 'companies' => (string) count(array_unique(array_column($one->lines, 'company'))), 'planned' => $one->planned, 'actual' => $one->actual,
                'difference' => $one->planned->isAvailable() && $one->actual->isAvailable() ? Metric::ok($one->actual->money()->minus($one->planned->money()))->asSureAs($one->planned, $one->actual) : ($one->actual->isAvailable() ? $one->planned : $one->actual), 'committed' => $one->committed, 'between' => $one->between,
            ], 'link' => null, 'tone' => null], $groups), all: count($groups), says: self::say('views.group_says'));
    }

    /**
     * @param  list<GroupPlan>  $groups
     * @param  array<string, int>  $apart
     */
    private static function whatWasAdded(array $groups, array $apart): ?Sentences
    {
        $said = [];

        foreach ($groups as $one) {
            foreach ($one->rates as $rate) {
                $said[$rate['from'].$rate['on']] = ['said' => self::say('views.rate', $rate), 'tone' => null, 'link' => null];
            }
        }

        foreach ($apart as $measure => $n) {
            $said[$measure] = ['said' => self::say('views.other_days', ['what' => self::figure($measure), 'n' => $n]), 'tone' => null, 'link' => null];
        }

        return $said === [] ? null : new Sentences('group_says', self::say('blocks.group_says'), array_values($said));
    }

    /** @param  list<PlanLine>  $lines */
    private static function course(array $lines): ?Course
    {
        $line = array_find($lines, static fn (PlanLine $one): bool => count($one->periods) > 1);

        return $line === null ? null : new Course('course', self::say('views.course_of', ['budget' => self::called($line->plan)]), $line->plan->periodType, array_map(static fn (HeldPeriod $one): string => $one->start, $line->periods), [
            ['key' => 'actual', 'title' => self::say('columns.actual'), 'values' => array_map(static fn (HeldPeriod $one): Metric => $line->actuals[$one->start], $line->periods)],
            ['key' => 'planned', 'title' => self::say('columns.planned'), 'values' => array_map(static fn (HeldPeriod $one): Metric => Metric::ok(Money::of($one->amount, $line->plan->currency)), $line->periods)],
        ]);
    }

    /** @param  list<PlanLine>  $lines */
    private function madeOf(array $lines): ?Table
    {
        $rows = $seen = [];

        foreach ($lines as $one) {
            $parts = array_column($this->plans->parts($one), 'amount', 'part');

            if ($parts !== []) {
                $rows[] = ['key' => 'parts-'.$one->plan->key, 'cells' => ['budget' => self::called($one->plan), 'difference' => $one->compared['variance']] + $parts, 'link' => self::pageOf($one->plan, $one->company), 'tone' => null];
                $seen += $parts;
            }
        }

        return $rows === [] ? null : new Table('parts', self::say('blocks.parts'), [self::column('budget', isMain: true), self::column('difference', Column::FIGURE), ...array_map(static fn (string $one): Column => new Column($one, self::say('parts.'.$one), Column::FIGURE), array_values(array_filter(self::PARTS, static fn (string $one): bool => isset($seen[$one]))))], $rows, all: count($rows), says: self::say('views.parts_say'));
    }

    /** @return array{en: string, ar: string} */
    private static function figure(string $id): array
    {
        $one = MetricRegistry::get($id);

        return ['en' => $one->label, 'ar' => $one->labelAr];
    }
}
