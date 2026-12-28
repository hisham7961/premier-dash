<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Planning\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Budgeting\Compared;
use App\Domain\Budgeting\Versions\HeldPlan;
use App\Domain\Enterprise\Planning\Outlooks;
use App\Domain\Enterprise\Planning\PlanLine;
use App\Domain\Enterprise\Planning\PlanReading;
use App\Domain\Enterprise\Planning\SeenPeriod;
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
use App\Models\BudgetOutlook;
use App\Models\LegalEntity;

/** Where each approved budget is going: what happened so far, what the months to come may bring, and what was seen before. */
final class OutlookView implements View
{
    use OfPlans;

    public const KEY = 'treasury.outlook';

    /** So many budgets are worked out ahead at once. Each reads three years of months. */
    private const int MOST = 40;

    public function __construct(private readonly PlanReading $plans, private readonly Outlooks $outlooks) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'treasury', self::say('views.outlook'), self::say('views.outlook_about'), self::needs(), ['D11.03', 'D05.12'], [], isKept: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        ['lines' => $lines, 'hidden' => $hidden] = $this->plans->of($companies, $ask->days->startDate(), $ask->days->endDate(), $ask->has(...), isWanted: static fn (HeldPlan $one): bool => $one->isApproved() && ! $one->isBeside);
        $all = count($lines);
        $lines = array_slice($lines, 0, self::MOST);
        $seen = array_map(fn (PlanLine $one): array => $this->outlooks->of($companies[$one->company], $one->plan), $lines);
        $told = array_unique(array_column($lines, 'company'));

        return Building::for($ask)
            ->block('outlooks', self::say('blocks.outlooks'), static fn (): ?Table => self::table($lines, $seen, $companies))
            ->block('course', self::say('blocks.course'), static fn (): ?Course => self::course($lines, $seen))
            ->block('to_know', self::say('blocks.to_know'), static fn (): ?Sentences => ($said = array_values(array_filter([
                $hidden === 0 ? null : self::say('views.hidden', ['n' => $hidden]), $all <= self::MOST ? null : self::say('views.more_outlooks', ['n' => $all - self::MOST]),
            ]))) === [] ? null : new Sentences('to_know', self::say('blocks.to_know'), array_map(static fn ($one): array => ['said' => $one, 'tone' => null, 'link' => null], $said)))
            ->answer(array_values(array_map(static fn (int $id, $one) => self::covered($one, in_array($id, $told, true), $hidden === 0 ? 'views.no_approved_plan' : 'views.no_plan_you_may_see'), array_keys($companies), $companies)),
                method: self::say('views.outlook_method'), state: $lines === [] ? Answer::UNAVAILABLE : null);
    }

    /**
     * @param  list<PlanLine>  $lines
     * @param  list<list<SeenPeriod>>  $seen
     * @param  array<int, LegalEntity>  $companies
     */
    private static function table(array $lines, array $seen, array $companies): ?Table
    {
        $versions = array_filter(array_map(static fn (PlanLine $one): ?int => $one->plan->version, $lines));
        $kept = $versions === [] ? collect() : BudgetOutlook::query()->withoutGlobalScopes()->whereIn('budget_version_id', $versions)->with(['periods' => static fn ($its) => $its->withoutGlobalScopes()])->orderBy('id')->get()->keyBy('budget_version_id');

        return $lines === [] ? null : new Table('outlooks', self::say('blocks.outlooks'), array_values(array_filter([
            self::column('budget', isMain: true), count($companies) === 1 ? null : self::column('company'), ...array_map(static fn (string $one): Column => self::column($one, Column::FIGURE), ['planned_whole', 'seen', 'lowest', 'highest', 'against_plan']), self::column('kept_on', Column::DAY), self::column('kept', Column::FIGURE),
        ])), array_map(static function (PlanLine $one, array $its) use ($kept, $companies): array {
            $total = Outlooks::total($its, $one->plan->currency);
            $planned = $one->plan->total();
            $was = $kept->get($one->plan->version);
            $difference = $total->amount->isAvailable() ? Metric::ok($total->amount->money()->minus($planned))->asSureAs($total->amount) : $total->amount;
            $isWelcome = $total->amount->isAvailable() ? Compared::isFavourable($one->plan->direction(), $total->amount->money()->minus($planned)) : null;

            return ['key' => $one->plan->key, 'cells' => [
                'budget' => self::called($one->plan), 'planned_whole' => Metric::ok($planned), 'seen' => $total->amount, 'lowest' => $total->low === null ? null : Metric::ok($total->low)->asSureAs($total->amount), 'highest' => $total->high === null ? null : Metric::ok($total->high)->asSureAs($total->amount),
                'against_plan' => $difference, 'kept_on' => $was?->made_on->toDateString(), 'kept' => ($then = $was?->total()) === null ? null : Metric::ok($then)->asSureAs($total->amount),
            ] + (count($companies) === 1 ? [] : ['company' => self::whose($companies[$one->company])]), 'link' => self::pageOf($one->plan, $one->company), 'tone' => $isWelcome === false ? Block::WATCH : null];
        }, $lines, $seen), all: count($lines), says: self::say('views.outlooks_say'));
    }

    /**
     * @param  list<PlanLine>  $lines
     * @param  list<list<SeenPeriod>>  $seen
     */
    private static function course(array $lines, array $seen): ?Course
    {
        $at = array_find_key($seen, static fn (array $its): bool => count($its) > 1);

        if ($at === null) {
            return null;
        }

        return OutlookOfABudget::course($lines[$at]->plan, $seen[$at]);
    }
}
