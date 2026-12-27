<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Enterprise\Planning\Outlooks;
use App\Domain\Enterprise\Planning\PlanLine;
use App\Domain\Enterprise\Planning\SeenPeriod;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Money\Money;
use App\Models\BudgetOutlook;

/** Where one budget is going, in the parts every page of the center knows how to show. */
final class OutlookOfABudget
{
    use OfPlans;

    /**
     * @param  list<SeenPeriod>  $seen
     * @param  list<array{part: string, amount: Metric}>  $parts
     * @param  list<BudgetOutlook>  $kept  the newest first
     * @return list<Block>
     */
    public static function blocks(PlanLine $line, array $seen, array $parts, array $kept): array
    {
        $plan = $line->plan;
        $total = Outlooks::total($seen, $plan->currency);
        $figure = static fn (?Money $one, Metric $like): ?Metric => $one === null ? null : Metric::ok($one)->asSureAs($like);

        return array_values(array_filter([
            new Figures('at_a_glance', self::say('blocks.at_a_glance'), array_values(array_filter([
                new Tile('actual', self::say('columns.actual'), $line->actual), new Tile('planned', self::say('columns.planned_whole'), $line->planned), new Tile('seen', self::say('columns.seen'), $total->amount),
                new Tile('committed', self::say('columns.committed'), $line->committed), $line->isSpent() ? new Tile('free', self::say('columns.free'), $line->free) : null,
            ]))),
            count($seen) > 1 ? self::course($plan, $seen) : null,
            new Table('periods', self::say('blocks.course'), [new Column('begins', self::say('columns.begins'), Column::DAY, true), self::column('planned', Column::FIGURE), self::column('seen', Column::FIGURE), self::column('lowest', Column::FIGURE), self::column('highest', Column::FIGURE), self::column('told', Column::STATE)],
                array_map(static fn (SeenPeriod $one): array => ['key' => $one->planned->start, 'cells' => [
                    'begins' => $one->planned->start, 'planned' => Metric::ok(Money::of($one->planned->amount, $plan->currency)), 'seen' => $one->amount, 'lowest' => $figure($one->low, $one->amount), 'highest' => $figure($one->high, $one->amount), 'told' => Column::state(self::say('seen_kinds.'.$one->kind)),
                ], 'link' => null, 'tone' => null], $seen), all: count($seen)),
            $parts === [] ? null : new Table('parts', self::say('blocks.parts'), [self::column('part', isMain: true), self::column('amount', Column::FIGURE)],
                array_map(static fn (array $one): array => ['key' => $one['part'], 'cells' => ['part' => self::say('parts.'.$one['part']), 'amount' => $one['amount']], 'link' => null, 'tone' => null], $parts), all: count($parts), says: self::say('views.parts_say')),
            $kept === [] ? null : new Table('kept', self::say('blocks.kept'), [new Column('kept_on', self::say('columns.kept_on'), Column::DAY, true), self::column('kept', Column::FIGURE), self::column('by'), self::column('why')],
                array_map(static fn (BudgetOutlook $one): array => ['key' => 'kept-'.$one->id, 'cells' => [
                    'kept_on' => $one->made_on->toDateString(), 'kept' => ($then = $one->total()) === null ? null : Metric::estimated($then, 'As it was seen on that day.', [], 'كما بدا في ذلك اليوم.'), 'by' => $one->madeBy?->name, 'why' => $one->why,
                ], 'link' => null, 'tone' => null], $kept), all: count($kept)),
        ]));
    }

    /** @param  list<SeenPeriod>  $seen */
    public static function course(HeldPlan $plan, array $seen): Course
    {
        return new Course('course', self::say('views.course_of', ['budget' => self::called($plan)]), $plan->periodType, array_map(static fn (SeenPeriod $one): string => $one->planned->start, $seen), [
            ['key' => 'seen', 'title' => self::say('columns.seen'), 'values' => array_map(static fn (SeenPeriod $one): Metric => $one->amount, $seen)],
            ['key' => 'planned', 'title' => self::say('columns.planned'), 'values' => array_map(static fn (SeenPeriod $one): Metric => Metric::ok(Money::of($one->planned->amount, $plan->currency)), $seen)],
        ], band: array_any($seen, static fn (SeenPeriod $one): bool => $one->low !== null) ? array_map(static fn (SeenPeriod $one): array => ['low' => $one->low?->toDecimalString(), 'high' => $one->high?->toDecimalString()], $seen) : null);
    }
}
