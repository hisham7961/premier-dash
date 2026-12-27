<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity\Views;

use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Continuity\Depends;
use App\Domain\Enterprise\Continuity\HowMuch;
use App\Domain\Enterprise\Continuity\Weak;
use App\Domain\Enterprise\Continuity\WeakSaid;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\Written\Lasts;
use App\Domain\Enterprise\Written\ViewOfKeeping;
use App\Models\EnterpriseEssential;
use App\Models\LegalEntity;

/** What the company hangs on, how much on each, and where nothing else could take over. */
final class HangsOnView implements View
{
    use ViewOfKeeping;

    public const KEY = 'excellence.hangs_on';

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('views.hangs_on'), self::say('views.hangs_on_about'), [Permissions::ENTERPRISE_VIEW_OPERATIONS], ['D11.06', 'D07.15', 'D06.13'], HowMuch::DATASETS, isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $its = Depends::of($ask->companies);
        $weak = array_map(static fn (Depends $one): array => Weak::in($one, $ask->has(...)), $its);
        $waiting = array_sum(array_map(static fn (Depends $one): int => count(array_filter($one->things, static fn (EnterpriseEssential $thing): bool => $thing->state === EnterpriseEssential::PROPOSED)), $its));
        $gaps = $waiting === 0 ? [] : [self::say('gaps.waiting', ['n' => $waiting])];

        foreach ($its as $id => $one) {
            if (! array_any($one->things, static fn (EnterpriseEssential $thing): bool => $thing->state === EnterpriseEssential::STANDS)) {
                $gaps[] = self::say('gaps.nothing_said', ['company' => ['en' => $companies[$id]->displayName('en'), 'ar' => $companies[$id]->displayName('ar')]]);
            }
        }

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): ?Figures => self::glance($ask, $its, $weak))
            ->block('weak', self::say('blocks.weak'), static fn (): ?Table => self::weak($ask, $companies, $its, $weak))
            ->block('things', self::say('blocks.things'), static fn (): ?Table => self::things($ask, $companies, $its))
            ->block('leads', self::say('blocks.leads'), static fn (): Leads => self::leads($ask->isAboutOne() ? ['things' => self::page('excellence/hangs-on', $ask->companies[0]), 'plans' => self::page('excellence/plans', $ask->companies[0])] : ['what_if' => '/what-if']))
            ->answer(gaps: $gaps, method: self::say('views.hangs_on_method', ['share' => Weak::TOO_MUCH, 'days' => HowMuch::DAYS]));
    }

    /**
     * @param  array<int, Depends>  $its
     * @param  array<int, list<Weak>>  $weak
     */
    private static function glance(Ask $ask, array $its, array $weak): ?Figures
    {
        $standing = array_merge(...array_map(static fn (Depends $one): array => array_filter($one->things, static fn (EnterpriseEssential $thing): bool => $thing->state === EnterpriseEssential::STANDS), array_values($its)));

        if ($standing === []) {
            return null;
        }

        $of = static fn (string $kind): int => array_sum(array_map(static fn (array $all): int => count(array_filter($all, static fn (Weak $one): bool => $one->kind === $kind)), $weak));
        $measured = array_filter($standing, static fn (EnterpriseEssential $one): bool => ! in_array($one->kind, ['process', 'role'], true));

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            new Tile('single', self::say('tiles.single'), Metric::ok($of(Weak::SINGLE)), isMoreBetter: false, says: self::say('tiles.single_says')),
            new Tile('most_by_one', self::say('tiles.most_by_one'), array_all($standing, static fn (EnterpriseEssential $one): bool => HowMuch::isOpen($one, $ask->has(...))) ? Metric::ok($of(Weak::MOST_BY_ONE)) : Metric::unavailable(Unavailable::NOT_PERMITTED), isMoreBetter: false, says: self::say('tiles.most_by_one_says', ['share' => Weak::TOO_MUCH])),
            new Tile('things', self::say('tiles.things'), Metric::ok(count($standing))),
            new Tile('unmeasured', self::say('tiles.unmeasured'), Metric::ok(count(array_filter($measured, static fn (EnterpriseEssential $one): bool => $one->share === null))), isMoreBetter: false, says: self::say('tiles.unmeasured_says')),
        ]);
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, Depends>  $its
     * @param  array<int, list<Weak>>  $weak
     */
    private static function weak(Ask $ask, array $companies, array $its, array $weak): ?Table
    {
        $rows = [];

        foreach ($weak as $id => $all) {
            foreach ($all as $at => $one) {
                $thing = $its[$id]->things[$one->things[0]];
                $rows[] = self::row("weak-{$id}-{$at}", ['thing' => Depends::named($thing)] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$id])]) + [
                    'why' => Column::state(self::say('weak_kinds.'.$one->kind), in_array($one->kind, [Weak::SINGLE, Weak::MOST_BY_ONE], true) && $thing->weight !== 'helpful' ? Block::ACT : Block::WATCH), 'says' => WeakSaid::of($its[$id], $one),
                    'share' => $thing->share === null ? null : HowMuch::shown($thing, $ask->has(...)), 'as_of' => $thing->share_to?->toDateString(), 'hangs' => $its[$id]->inOneLine(array_keys($its[$id]->web->hangsOn((int) $thing->id))),
                ], self::page('excellence/hangs-on?thing='.$thing->id, $id));
            }
        }

        return self::table($ask, 'weak', [self::column('thing', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('why', Column::STATE, true), self::column('share', Column::FIGURE), self::column('as_of', Column::DAY), self::column('says'), self::column('hangs')], $rows, self::say('blocks.weak_says'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, Depends>  $its
     */
    private static function things(Ask $ask, array $companies, array $its): ?Table
    {
        $rows = [];

        foreach ($its as $id => $one) {
            foreach (array_filter($one->things, static fn (EnterpriseEssential $thing): bool => $thing->state === EnterpriseEssential::STANDS) as $thing) {
                $rows[] = self::row('thing-'.$thing->id, ['thing' => Depends::named($thing)] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$id])]) + [
                    'kind' => self::say('kinds.'.$thing->kind), 'weight' => Column::state(self::say($thing->weight === null ? 'not_said' : 'weights.'.$thing->weight)), 'share' => $thing->share === null ? null : HowMuch::shown($thing, $ask->has(...)),
                    'share_of' => $thing->share_of === null ? null : self::say('shares_of.'.$thing->share_of), 'as_of' => $thing->share_to?->toDateString(), 'bears' => $thing->bears_minutes === null ? self::say('not_said') : Lasts::said($thing->bears_minutes),
                    'instead' => $one->inOneLine($one->web->instead((int) $thing->id)) ?? self::say('nothing_named'),
                ], self::page('excellence/hangs-on?thing='.$thing->id, $id));
            }
        }

        return self::table($ask, 'things', [
            self::column('thing', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('kind'), self::column('weight', Column::STATE), self::column('share', Column::FIGURE, true), self::column('share_of'), self::column('as_of', Column::DAY), self::column('bears'), self::column('instead'),
        ], $rows, self::say('blocks.things_says'));
    }
}
