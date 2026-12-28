<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\PlansOfAMonth;
use App\Domain\Enterprise\Technology\SharedOut;
use App\Domain\Enterprise\Technology\SubscribedFigures;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Steps;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Economics\UnitEconomics;
use App\Domain\Intelligence\Technology\ModelledMonth;
use App\Domain\Money\Money;
use App\Models\LegalEntity;
use Brick\Math\RoundingMode;

/** What a subscriber pays, costs and leaves, by plan, in one whole month, and what that comes to over a horizon with a name. */
final class PlansView implements OffersItsOwn, View
{
    use OfTechnology;

    private const array HORIZONS = [12, 24];

    public function __construct(private readonly SubscribedFigures $subscribed, private readonly PlansOfAMonth $plans, private readonly SharedOut $shared) {}

    public function definition(): ViewDefinition
    {
        return self::defined('plans', [P::ENTERPRISE_VIEW_TECHNOLOGY], ['D07.03', 'D07.04', 'S10.1.2'], ['subscriptions', 'plans', 'cost_lines', 'ad_days']);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $month = PlansOfAMonth::month($ask->days);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), fn (): Figures|Table => $this->atAGlance($ask, $companies, $month))
            ->block('one_month', self::say('blocks.one_month'), fn (): ?Steps => $this->oneMonth($ask, $companies, $month))
            ->block('by_plan', self::say('blocks.by_plan'), fn (): ?Table => $this->byPlan($ask, $companies, $month))
            ->block('horizons', self::say('blocks.horizons'), fn (): ?Table => $this->horizons($ask, $companies, $month))
            ->block('shared', self::say('blocks.shared'), fn (): ?Table => $this->sharedOut($ask, $companies, $month))
            ->block('begin', self::say('blocks.begin'), static fn () => self::begin($ask, 'subscriptions'))
            ->answer(self::coverage($ask, ['subscriptions', 'cost_lines']), method: self::say('plans.method', ['month' => $month->startDate(), 'end' => $month->endDate()]));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function atAGlance(Ask $ask, array $companies, DateRange $month): Figures|Table
    {
        return self::glance('plans', $companies, array_map(function (LegalEntity $company) use ($ask, $month): array {
            $its = $this->plans->model($company, $month, $this->subscribed->currency($company, $ask->currency), self::project($ask));

            return ['subscribers' => $its['subscribers'], 'price' => $its['price'], 'cost_of_one' => $its['cost'], 'left_of_one' => $its['model']->leftOfOne, 'anyway' => $its['anyway'], 'leaves' => $its['model']->leaves, 'break_even' => $its['model']->breakEven];
        }, $companies), good: ['subscribers', 'price', 'left_of_one', 'leaves'], bad: ['cost_of_one', 'anyway', 'break_even']);
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function oneMonth(Ask $ask, array $companies, DateRange $month): ?Steps
    {
        $company = $companies[array_key_first($companies)];
        $its = $this->plans->model($company, $month, $this->subscribed->currency($company, $ask->currency), self::project($ask));
        $grows = $its['cost']->money() === null || $its['subscribers']->decimal() === null ? $its['cost'] : Metric::ok($its['cost']->money()->multipliedBy((string) $its['subscribers']->decimal())->negated())->asSureAs($its['cost']);
        $anyway = $its['anyway']->money() === null ? $its['anyway'] : Metric::ok($its['anyway']->money()->negated())->asSureAs($its['anyway']);

        return ! $ask->isAboutOne() || ! $its['model']->brings->isAvailable() ? null : new Steps('one_month', self::say('blocks.one_month'), self::say('plans.brings'), $its['model']->brings, [
            ['key' => 'grows', 'title' => self::say('columns.grows'), 'value' => $grows, 'share' => null, 'link' => null], ['key' => 'anyway', 'title' => self::say('columns.anyway'), 'value' => $anyway, 'share' => null, 'link' => null],
        ], self::say('columns.leaves'), $its['model']->leaves, self::say('plans.one_month_how'));
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function byPlan(Ask $ask, array $companies, DateRange $month): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            foreach ($this->plans->plans($company, $month, $this->subscribed->currency($company, $ask->currency), self::project($ask)) as $one) {
                $left = array_find([$one['monthly'], $one['grows'], $one['anyway']], static fn (Metric $its): bool => $its->money() === null);
                $left = $left === null ? Metric::ok($one['monthly']->money()->minus($one['grows']->money())->minus($one['anyway']->money()))->asSureAs($one['monthly'], $one['grows'], $one['anyway']) : Metric::missingAs($left);
                $rows[] = self::row('plan-'.$id.'-'.md5($one['key']), ['company' => self::whose($company), 'plan_name' => $one['name'] === null ? self::say('of_no_plan') : self::named($one['name']), 'project' => self::projectNamed($id, $one['project']), 'subscribers' => Metric::ok($one['subscribers']), 'monthly' => $one['monthly'],
                    'grows' => $one['grows'], 'anyway' => $one['anyway'], 'leaves' => $left, 'left_of_one' => self::leftOfOne($one)], tone: ($left->money()?->isNegative() ?? false) ? Block::ACT : null);
            }
        }

        return self::table($ask, 'by_plan', [self::whoseColumn($ask), self::column('plan_name', isMain: true), self::column('project'), self::column('subscribers', Column::FIGURE), self::column('monthly', Column::FIGURE, true), self::column('grows', Column::FIGURE), self::column('anyway', Column::FIGURE), self::column('leaves', Column::FIGURE), self::column('left_of_one', Column::FIGURE)], $rows, self::say('plans.by_plan_how'));
    }

    /**
     * What winning one costs, what one leaves over so many months, and when the first is paid back by the second.
     *
     * @param  array<int, LegalEntity>  $companies
     */
    private function horizons(Ask $ask, array $companies, DateRange $month): ?Table
    {
        $rows = [];

        foreach ($companies as $id => $company) {
            $currency = $this->subscribed->currency($company, $ask->currency);
            $its = $this->plans->model($company, $month, $currency, self::project($ask));

            if (! $its['model']->leftOfOne->isAvailable()) {
                continue;
            }

            $moved = $this->subscribed->moved($company, $month, $currency, self::project($ask));
            $before = $this->subscribed->whyNotBefore($company, $month);
            // What is spent on advertising names no project, so it is told for the whole company only.
            $spent = self::project($ask) === null ? self::figures($ask, $company, ['ad_spend'], $currency, $month)['ad_spend'] : Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_tech.untold.no_project', locale: 'en'), (string) __('enterprise_tech.untold.no_project', locale: 'ar'));
            $won = $before !== null ? Metric::unavailable(Unavailable::BEFORE_COVERAGE) : UnitEconomics::perOne($spent, Metric::ok($moved->counts['new'] ?? 0));

            foreach (self::HORIZONS as $months) {
                $worth = ModelledMonth::over($its['model']->leftOfOne, $its['told']['churn'], $months);
                $rows[] = self::row("over-{$id}-{$months}", ['company' => self::whose($company), 'horizon' => self::say('plans.over', ['n' => $months]), 'worth' => $worth, 'win_cost' => $won, 'stays_after' => self::less($worth, $won), 'pays_back' => UnitEconomics::monthsToPayBack($won, $its['model']->leftOfOne)]);
            }
        }

        return self::table($ask->onPage(1), 'horizons', [self::whoseColumn($ask), self::column('horizon', isMain: true), self::column('worth', Column::FIGURE, true), self::column('win_cost', Column::FIGURE), self::column('stays_after', Column::FIGURE), self::column('pays_back', Column::FIGURE)], $rows, self::say('plans.horizons_how'));
    }

    /** What stays of one after what it took to win them, from the least to the most where that is all that is known. */
    private static function less(Metric $worth, Metric $won): Metric
    {
        return match (true) {
            $won->money() === null => Metric::missingAs($won),
            $worth->low instanceof Money && $worth->high instanceof Money => Metric::range($worth->low->minus($won->money()), $worth->high->minus($won->money()), (string) $worth->basis, basisAr: $worth->basisAr),
            $worth->money() === null => Metric::missingAs($worth),
            default => Metric::ok($worth->money()->minus($won->money()))->asSureAs($worth, $won),
        };
    }

    /** @param  array<int, LegalEntity>  $companies */
    private function sharedOut(Ask $ask, array $companies, DateRange $month): ?Table
    {
        $rows = [];

        foreach (self::project($ask) === null ? $companies : [] as $id => $company) {
            $told = $this->shared->among($company, $month, $this->subscribed->currency($company, $ask->currency));

            $projects = $told['projects'] ?? [];
            // Who bears most stands first, and of two that bear the same always the same one.
            uksort($projects, static fn (int $one, int $other): int => $projects[$other]->money()->compareTo($projects[$one]->money()) ?: $one <=> $other);

            foreach ($projects as $project => $amount) {
                $rows[] = self::row("bears-{$id}-{$project}", ['company' => self::whose($company), 'project' => self::projectNamed($id, $project), 'amount' => $amount, 'means' => self::say('plans.bears', ['by' => implode(', ', array_unique(array_map(static fn (array $one): string => 'v'.$one['rule']->version, $told['said'])))])]);
            }

            if ($told !== null && ! ($told['left']->money()?->isZero() ?? false)) {
                $why = array_find($told['said'], static fn (array $one): bool => $one['why'] !== null);
                $rows[] = self::row("nobody-{$id}", ['company' => self::whose($company), 'project' => self::say('plans.nobody'), 'amount' => $told['left'], 'means' => $why === null ? self::say('plans.no_rule') : self::named(['en' => $why['why'], 'ar' => $why['why_ar']])], tone: Block::WATCH);
            }
        }

        return self::table($ask->onPage(1), 'shared', [self::whoseColumn($ask), self::column('project', isMain: true), self::column('amount', Column::FIGURE, true), self::column('means')], $rows, self::say('plans.shared_how'));
    }

    /**
     * What one brings beyond the costs that grow with it, before those that come anyway: what break-even is worked out from.
     *
     * @param  array{subscribers: int, monthly: Metric, grows: Metric}  $one
     */
    private static function leftOfOne(array $one): Metric
    {
        [$monthly, $grows] = [$one['monthly']->money(), $one['grows']->money()];

        return $monthly === null || $grows === null ? Metric::missingAs($monthly === null ? $one['monthly'] : $one['grows']) : Metric::ok($monthly->minus($grows)->dividedBy($one['subscribers'], RoundingMode::HalfUp))->asSureAs($one['monthly'], $one['grows']);
    }
}
