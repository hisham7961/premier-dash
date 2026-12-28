<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\ProjectPlans;
use App\Domain\Enterprise\Technology\SoftwareWork;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Technology\PlannedItem;
use App\Domain\Intelligence\Technology\ProjectProgress;
use App\Models\EnterpriseProjectPlan;
use App\Models\LegalEntity;

/** Software work: what was done, which is no progress, and beside it how far each approved plan is, item by item. */
final class WorkView implements OffersItsOwn, View
{
    use OfTechnology;

    public function __construct(private readonly SoftwareWork $work) {}

    public function definition(): ViewDefinition
    {
        return self::defined('work', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.11', 'S10.1.3', 'S10.1.4'], ['work_items', 'usage_days']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies))
            ->block('progress', self::say('blocks.progress'), fn (): ?Table => $this->progress($ask, $companies))
            ->block('items', self::say('blocks.items'), fn (): ?Table => $this->items($ask, $companies))
            ->block('activity', self::say('blocks.activity'), fn (): ?Table => $this->activity($ask, $companies))
            ->block('ways', self::say('blocks.ways'), static fn (): Leads => new Leads('ways', self::say('blocks.ways'), [['key' => 'plans', 'title' => self::say('work.plans'), 'says' => self::say('work.plans_how'), 'link' => '/enterprise/technology/plans?entity='.$ask->companies[0]]]))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'work_items'))
            ->answer(self::coverage($ask, ['work_items']), method: self::say('work.method'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies): Figures|Table
    {
        return self::glance('work', $companies, array_map(function (LegalEntity $company) use ($ask): array {
            $its = $this->its($ask, $company);
            $sum = static fn (string $one): Metric => $its === [] ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(array_sum(array_column($its, $one)));

            return ['merged' => $sum('merged'), 'closed' => $sum('closed'), 'released' => $sum('released'), 'passed' => self::share($sum('passed'), self::ran($its)), 'open_issues' => $sum('open_issues'), 'open_changes' => $sum('open_changes')];
        }, $companies));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function progress(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $plans = array_filter(ProjectPlans::holding($id), static fn (int $project): bool => self::project($ask) === null || $project === self::project($ask), ARRAY_FILTER_USE_KEY);
            $told = $this->work->progress($company, $plans);
            $worked = $this->its($ask, $company);

            foreach ($plans as $project => $plan) {
                $its = $told[$project];
                $step = static fn (string $one): Metric => match ($untold = $its->steps[$one]['not_told']) {
                    count($its->items) => Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT),
                    0 => Metric::ok($its->steps[$one]['yes']),
                    default => Metric::range($its->steps[$one]['yes'], $its->steps[$one]['yes'] + $untold, (string) __('enterprise_tech.untold.items', ['n' => $untold], 'en'), basisAr: (string) __('enterprise_tech.untold.items', ['n' => $untold], 'ar')),
                };
                $rows[] = self::row("plan-{$id}-{$project}", ['company' => self::whose($company), 'project' => self::projectNamed($id, $project), 'by_plan' => self::say('work.version', ['name' => $plan->name, 'n' => $plan->version]), 'plan' => Unit::on($its->share, Unit::PERCENT), 'items' => Metric::ok(count($its->items))] + array_combine($steps = array_map(static fn (string $one): string => 'is_'.$one, PlannedItem::STEPS), array_map($step, PlannedItem::STEPS)),
                    '/enterprise/technology/plans/'.$plan->id.'?entity='.$id);
            }

            $several = array_filter(ProjectPlans::several($id), static fn (int $project): bool => self::project($ask) === null || $project === self::project($ask), ARRAY_FILTER_USE_KEY);

            foreach ($several as $project => $those) {
                $rows[] = self::row("plan-{$id}-{$project}", ['company' => self::whose($company), 'project' => self::projectNamed($id, $project), 'by_plan' => self::named(implode(', ', array_map(static fn (EnterpriseProjectPlan $one): string => $one->name.' (v'.$one->version.')', $those))), 'plan' => Unit::on(self::ofSeveralPlans(), Unit::PERCENT)],
                    '/enterprise/technology/plans?entity='.$id, Block::WATCH);
            }

            // One that nobody planned is told as such, beside what was seen of it.
            foreach (array_keys(array_diff_key($worked, $plans, $several, [0 => true])) as $project) {
                $rows[] = self::row("plan-{$id}-{$project}", ['company' => self::whose($company), 'project' => self::projectNamed($id, $project), 'by_plan' => self::say('work.no_plan'), 'plan' => Unit::on(ProjectProgress::of(null)->share, Unit::PERCENT)], tone: Block::UNKNOWN);
            }
        }

        return self::table($ask, 'progress', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('by_plan'), self::column('plan', Column::FIGURE, true), self::column('items', Column::FIGURE), ...array_map(static fn (string $one): Column => self::column('is_'.$one, Column::FIGURE), PlannedItem::STEPS)], $rows, self::say('work.progress_how'));
    }

    /**
     * The items of the plan of one project.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function items(Ask $ask, array $companies): ?Table
    {
        $company = $companies[array_key_first($companies)];
        $plan = self::project($ask) === null ? null : (ProjectPlans::holding((int) $company->id)[self::project($ask)] ?? null);

        if ($plan === null) {
            return null;
        }

        $rows = [];

        foreach ($this->work->progress($company, [$plan])[0]->items as $one) {
            $done = $one->isDone();
            $rows[] = self::row('item-'.$one->code, ['code' => $one->code, 'item' => self::named($one->title), 'needs' => self::say('steps.'.$one->needs), 'reached' => $one->reached() === null ? self::say('steps.none') : self::say('steps.'.$one->reached()),
                'is_done' => Column::state(self::say('work.'.($done === null ? 'not_told' : ($done ? 'done' : 'open'))), $done === null ? Block::UNKNOWN : ($done ? Block::GOOD : null))]);
        }

        return self::table($ask, 'items', [self::column('code'), self::column('item', isMain: true), self::column('needs'), self::column('reached'), self::column('is_done', Column::STATE)], $rows, self::say('work.items_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function activity(Ask $ask, array $companies): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->its($ask, $company) as $project => $one) {
                $rows[] = self::row("work-{$id}-{$project}", ['company' => self::whose($company), 'project' => self::projectNamed($id, $project === 0 ? null : $project), 'opened' => Metric::ok($one['opened']), 'closed' => Metric::ok($one['closed']), 'merged' => Metric::ok($one['merged']), 'passed' => self::share(Metric::ok($one['passed']), self::ran([$one])), 'released' => Metric::ok($one['released']), 'open_issues' => Metric::ok($one['open_issues']), 'last_release' => $one['last_release']]);
            }
        }

        return self::table($ask, 'activity', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('opened', Column::FIGURE), self::column('closed', Column::FIGURE), self::column('merged', Column::FIGURE, true), self::column('passed', Column::FIGURE), self::column('released', Column::FIGURE), self::column('open_issues', Column::FIGURE), self::column('last_release', Column::MOMENT)], $rows, self::say('work.activity_how'));
    }

    /** @param  array<array{passed: int, failed: int}>  $its */
    private static function ran(array $its): Metric
    {
        return Metric::ok(array_sum(array_column($its, 'passed')) + array_sum(array_column($its, 'failed')));
    }

    /** @return array<int, array<string, int|string|null>> */
    private function its(Ask $ask, LegalEntity $company): array
    {
        return array_filter($this->work->done($company, $ask->days), static fn (int $project): bool => self::project($ask) === null || $project === self::project($ask), ARRAY_FILTER_USE_KEY);
    }
}
