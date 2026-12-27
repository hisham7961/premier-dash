<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Marketing\AdAccounts;
use App\Domain\Enterprise\Marketing\AdFigures;
use App\Domain\Enterprise\Marketing\Attention;
use App\Domain\Enterprise\Marketing\ChangedBudgets;
use App\Domain\Enterprise\Marketing\CountriesSoldTo;
use App\Domain\Enterprise\Marketing\MonthOfMoney;
use App\Domain\Enterprise\Marketing\Pace;
use App\Domain\Enterprise\Marketing\Pooled;
use App\Domain\Enterprise\Marketing\WhatElse;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Course;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Shares;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\WhatIf\Page;
use App\Domain\Enterprise\WhatIf\ToAQuestion;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\Seasons\Seasons;
use Carbon\CarbonImmutable;

/** The money of the month against its plan, where it went, and which budgets were moved sharply. */
final readonly class BudgetView implements View
{
    use OfMarketing;
    use TellsOfChanges;

    public const KEY = 'marketing.budget';

    public function __construct(private AdAccounts $accounts, private MonthOfMoney $month, private ChangedBudgets $budgets) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'marketing', self::say('budget.title'), self::say('budget.about'), [P::ENTERPRISE_VIEW_MARKETING], ['D03.03', 'D03.04', 'X6.3'], ['ad_days', 'campaigns']);
    }

    public function answer(Ask $ask): Answer
    {
        if ($this->accounts->of($ask->companies) === []) {
            return Overview::nothingYet($ask, $this->accounts);
        }

        $figures = AdFigures::for($ask);
        $month = $this->month->of($figures);
        $changed = $this->budgets->in($figures);
        $gaps = [...($month['pace']->state === Pace::NO_PLAN ? [self::say('budget.no_plan')] : []), ...($month['without'] === null ? [] : [self::say('budget.without', ['names' => $month['without']])]), ...($changed['left'] === 0 ? [] : [Attention::notLookedAt($changed['left'])])];

        return Building::for($ask)
            ->block('pace', self::say('budget.pace'), static fn (): Figures => self::pace($month))
            ->block('says', self::say('budget.says'), static fn (): Sentences => self::says($ask, $month))
            ->block('course', self::say('budget.course'), static fn (): ?Course => self::course($month))
            ->block('went', self::say('budget.went'), static fn (): ?Shares => self::went($figures))
            ->block('changed', self::say('changes.title'), fn (): ?Table => $this->changed($ask, $changed))
            ->block('compared', self::say('changes.compared'), static fn () => self::compared($changed['found']))
            ->block('else', self::say('else.title'), static fn () => self::elseOf($changed['found']))
            ->block('ways', self::say('budget.ways'), static fn (): Leads => new Leads('ways', self::say('budget.ways'), [
                ...($month['pace']->state === Pace::KEPT ? [] : [['key' => 'plan', 'title' => self::say('budget.plan'), 'says' => self::say('budget.plan_how'), 'link' => '/budgets']]),
                ...array_map(static fn (array $one): array => ['title' => self::say('budget.try'), 'says' => self::say('budget.try_how')] + $one, ToAQuestion::of('marketing_budget', $ask)), ...ToAQuestion::ahead('marketing', $ask),
                ...($ask->has(P::ENTERPRISE_VIEW_COMMERCE) && $ask->has(P::FINANCE_VIEW_PROFIT) ? [['key' => 'scaling', 'title' => Page::word('scaling.title'), 'says' => Page::word('scaling.about'), 'link' => self::way('scaling', ['companies' => implode(',', $ask->companies)])]] : []),
            ]))
            ->answer($this->accounts->coverage($ask->companies, 'ad_days', 'campaigns'), $gaps, self::say('changes.method'));
    }

    /** @param  array<string, mixed>  $month */
    private static function pace(array $month): Figures
    {
        /** @var Pace $pace */
        $pace = $month['pace'];

        return new Figures('pace', self::say('budget.pace'), [
            new Tile('spent', self::say('budget.spent'), $pace->spent, says: $month['on'] === null ? null : self::say('budget.until', ['day' => $month['on']])),
            new Tile('planned', self::say('budget.planned'), $pace->planned), new Tile('by_now', self::say('budget.by_now'), $pace->byNow, says: self::say('budget.by_now_how', ['gone' => $pace->gone, 'of' => $pace->of])),
            new Tile('left', self::say('budget.left'), $pace->left), new Tile('a_day', self::say('budget.a_day'), $pace->aDayLeft), new Tile('would_end', self::say('budget.would_end'), $pace->wouldEnd, says: self::say('budget.would_end_how')),
        ], self::say('budget.month', ['first' => $month['first'], 'last' => $month['last']]));
    }

    /** @param  array<string, mixed>  $month */
    private static function says(Ask $ask, array $month): Sentences
    {
        $pace = $month['pace'];
        $these = [['said' => $pace->state === Pace::UNKNOWN ? $pace->whyUnknown() : self::say('budget.states.'.$pace->state), 'tone' => match ($pace->state) {
            Pace::ON_PLAN => Block::GOOD, Pace::SPENT, Pace::AHEAD => Block::ACT, Pace::BEHIND => Block::WATCH, default => Block::UNKNOWN
        }, 'link' => null]];
        $month['without'] === null || $these[] = ['said' => self::say('budget.without', ['names' => $month['without']]), 'tone' => Block::UNKNOWN, 'link' => null];
        $from = max($month['on'] ?? $month['first'], $month['first']);

        foreach (Seasons::between(CarbonImmutable::parse($from)->addDay()->toDateString(), $month['last'], CountriesSoldTo::in($ask->companies)) as $one) {
            $these[] = ['said' => self::say('budget.season_ahead', ['season' => WhatElse::named($one), 'from' => $one->from, 'to' => $one->to]), 'tone' => Block::WATCH, 'link' => self::way('seasons')];
        }

        return new Sentences('says', self::say('budget.says'), $these);
    }

    /** What was spent up to each day of the month, and what an even spending would have come to. @param  array<string, mixed>  $month */
    private static function course(array $month): ?Course
    {
        if ($month['on'] === null || $month['by_day'] === []) {
            return null;
        }

        $steps = $spent = $even = $so = [];
        $planned = $month['pace']->planned;

        for ($day = CarbonImmutable::parse($month['first']); $day->toDateString() <= $month['on']; $day = $day->addDay()) {
            $steps[] = $day->toDateString();
            $told = $month['by_day'][$day->toDateString()]['ad_spend'] ?? null;
            $so = $told === null ? $so : [...$so, $told];
            $spent[] = $so === [] ? Metric::unavailable('no_activity') : Pooled::sum($so);
            $even[] = $planned->money() === null ? $planned : Metric::ok($planned->money()->multipliedBy(count($steps))->dividedBy($month['pace']->of));
        }

        return new Course('course', self::say('budget.course'), 'day', $steps, [['key' => 'spent', 'title' => self::say('budget.spent'), 'values' => $spent], ...($planned->isAvailable() ? [['key' => 'even', 'title' => self::say('budget.even'), 'values' => $even]] : [])]);
    }

    private static function went(AdFigures $figures): ?Shares
    {
        $whole = $figures->totals(['ad_spend'])['ad_spend'];
        $rows = $figures->rows(['ad_spend'], ['source']);

        if (! $whole->isAvailable() || $whole->money()?->isPositive() !== true || $rows === []) {
            return null;
        }

        return new Shares('went', self::say('budget.went'), $whole, array_map(static fn (ResultRow $one): array => [
            'key' => 'account-'.$one->keys['source'], 'title' => (string) $one->labels['source'], 'value' => $one->metrics['ad_spend'], 'share' => Pooled::ratio($one->metrics['ad_spend'], $whole, 100)->decimal(), 'link' => self::way('campaigns', ['source' => (int) $one->keys['source']]),
        ], $rows), self::inOneCurrency($figures));
    }
}
