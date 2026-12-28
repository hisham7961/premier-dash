<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Continuity\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Continuity\ContinuityTold;
use App\Domain\Enterprise\Continuity\Depends;
use App\Domain\Enterprise\Continuity\HowMuch;
use App\Domain\Enterprise\Continuity\Outage;
use App\Domain\Enterprise\Continuity\Outages;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\Written\Lasts;
use App\Domain\Enterprise\Written\ViewOfKeeping;
use App\Domain\Fabric\Contracts\Covered as Reached;
use App\Domain\Fabric\Contracts\TellsHowFarASourceGoes;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Strategy\Said;
use App\Models\ConnectSource;
use App\Models\EnterpriseEssential;
use App\Models\EnterpriseExercise;
use App\Models\EnterpriseRecoveryPlan;
use App\Models\EnterpriseRecoveryPlanVersion;
use App\Models\LegalEntity;

/** What is down now and what hangs on it, of what nobody knows, and whether there is a plan that somebody tried. */
final class ContinuityView implements View
{
    use ViewOfKeeping;

    public const KEY = 'excellence.continuity';

    public function __construct(private readonly Outages $outages, private readonly HowMuch $howMuch, private readonly EntityClock $clock, private readonly TellsHowFarASourceGoes $reach) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('views.continuity'), self::say('views.continuity_about'), [Permissions::ENTERPRISE_VIEW_OPERATIONS], ['D11.06', 'D11.06.a', 'D11.06.b'], [...HowMuch::DATASETS, ...Outages::WATCHING], isOfDays: false);
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $its = Depends::of($ask->companies);
        $outages = $this->outages->of($ask->companies);
        $today = array_map(fn (LegalEntity $one): string => $this->clock->today($one)->toDateString(), $companies);
        $plans = EnterpriseRecoveryPlan::query()->whereIn('legal_entity_id', $ask->companies)->whereNull('ended_at')->with(['essential', 'owner:id,name', 'versions.exercises'])->orderBy('name')->orderBy('id')->get()->all();
        $coverage = $this->coverage($ask->companies);

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): Figures => self::glance($its, $outages, $plans, $today, $coverage))
            ->block('outages', self::say('blocks.outages'), static fn (): ?Table => self::outages($ask, $companies, $its, $outages))
            ->block('at_stake', self::say('blocks.at_stake'), fn (): ?Table => $this->atStake($ask, $companies, $its, $outages))
            ->block('options', self::say('blocks.options'), static fn (): ?Sentences => self::options($its, $outages, $plans))
            ->block('plans', self::say('blocks.plans'), static fn (): ?Table => self::plans($ask, $companies, $plans, $today))
            ->block('without', self::say('blocks.without'), static fn (): ?Table => self::without($ask, $companies, $its, $plans))
            ->block('leads', self::say('blocks.leads'), static fn (): Leads => self::leads(($ask->isAboutOne() ? ['plans' => self::page('excellence/plans', $ask->companies[0]), 'things' => self::page('excellence/hangs-on', $ask->companies[0])] : []) + ['what_if' => '/what-if']))
            // Where nobody watches, no part of it says that all is well.
            ->answer($coverage, $coverage === [] ? [self::say('gaps.nobody_watches')] : [], self::say('views.continuity_method', ['days' => HowMuch::DAYS]), state: $coverage === [] ? Answer::PARTIAL : null);
    }

    /**
     * @param  array<int, Depends>  $its
     * @param  list<Outage>  $outages
     * @param  list<EnterpriseRecoveryPlan>  $plans
     * @param  array<int, string>  $today
     * @param  list<Covered>  $coverage
     */
    private static function glance(array $its, array $outages, array $plans, array $today, array $coverage): Figures
    {
        $down = count(array_filter($outages, static fn (Outage $one): bool => $one->isDown()));
        $states = array_count_values(array_map(static fn (EnterpriseRecoveryPlan $one): string => self::stateOf($one, $today[(int) $one->legal_entity_id]), $plans));
        // An outage is what was reported. Checks alone tell of none.
        $isTold = array_any($coverage, static fn (Covered $one): bool => $one->dataset === 'incidents' && $one->state === Covered::COMPLETE);

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            // Where nobody watches, nothing is down is no answer.
            new Tile('down', self::say('tiles.down'), $down === 0 && ! $isTold ? Metric::missing(Unavailable::NO_SOURCE_TELLS_IT, 'No source tells of outages now, so nobody can say.', 'لا يخبر أي مصدر الآن عن توقف الخدمات، فلا يمكن لأحد أن يحدد ذلك.') : Metric::ok($down), isMoreBetter: false, says: self::say('tiles.down_says')),
            new Tile('unknown', self::say('tiles.unknown'), Metric::ok(count($outages) - $down), isMoreBetter: false, says: self::say('tiles.unknown_says')),
            new Tile('never_tried', self::say('tiles.never_tried'), Metric::ok($states['never_tried'] ?? 0), isMoreBetter: false, says: self::say('tiles.never_tried_says')),
            new Tile('without', self::say('tiles.without'), Metric::ok(count(self::missing($its, $plans))), isMoreBetter: false, says: self::say('tiles.without_says')),
        ]);
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, Depends>  $its
     * @param  list<Outage>  $outages
     */
    private static function outages(Ask $ask, array $companies, array $its, array $outages): ?Table
    {
        return self::table($ask, 'outages', [self::column('thing', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('state', Column::STATE, true), self::column('since', Column::MOMENT), self::column('hangs'), self::column('says')], array_map(static function (Outage $one) use ($ask, $companies, $its): array {
            $all = $its[$one->company];

            return self::row('outage-'.$one->source.'-'.md5((string) $one->service), ['thing' => $one->thing === null ? self::told($one->name) : Depends::named($all->things[$one->thing])] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one->company])]) + [
                'state' => Column::state(self::say('outage.'.$one->state), $one->isDown() ? Block::ACT : Block::UNKNOWN), 'since' => $one->since?->toIso8601String(),
                'hangs' => $one->thing === null ? self::say('outage.not_written_down') : $all->inOneLine(array_keys($all->web->hangsOn($one->thing))) ?? self::say('outage.nothing_hangs'),
                'says' => self::say('outage.'.($one->isDown() ? 'down' : $one->why).'_says'),
            ], $one->thing === null ? null : self::page('excellence/hangs-on?thing='.$one->thing, $one->company), $one->isDown() ? Block::ACT : null);
        }, $outages), self::say('blocks.outages_says'));
    }

    /**
     * What hangs on what is down, each with what went by it in the last months. The amounts stand beside each other: an order
     * that was sold, paid and sent is one, so nothing is added.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, Depends>  $its
     * @param  list<Outage>  $outages
     */
    private function atStake(Ask $ask, array $companies, array $its, array $outages): ?Table
    {
        $rows = [];
        $figures = [];

        foreach ($outages as $one) {
            if (! $one->isDown() || $one->thing === null) {
                continue;
            }

            $all = $its[$one->company];

            foreach ([$one->thing, ...array_keys($all->web->hangsOn($one->thing))] as $id) {
                $thing = $all->things[$id];

                if ($thing->share_of === null || isset($rows[$id])) {
                    continue;
                }

                $figures[$one->company] ??= $this->howMuch->of($companies[$one->company], $this->clock->today($companies[$one->company]));
                $right = isset(HowMuch::OF[$thing->share_of]) ? array_find(MetricRegistry::get(HowMuch::OF[$thing->share_of][0])->needs(), static fn (string $need): bool => ! $ask->has($need)) : null;
                $amount = $figures[$one->company][HowMuch::keyOf($thing)]['amount'] ?? null;
                $others = $all->web->instead($id);
                $rows[$id] = self::row('stake-'.$id, ['thing' => Depends::named($thing)] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$one->company])]) + [
                    'share' => HowMuch::shown($thing, $ask->has(...)), 'share_of' => self::say('shares_of.'.$thing->share_of), 'amount' => $right === null ? $amount : Metric::unavailable(Unavailable::NOT_PERMITTED),
                    'bears' => $thing->bears_minutes === null ? self::say('not_said') : Lasts::said($thing->bears_minutes), 'instead' => $all->inOneLine($others) ?? self::say('nothing_named'),
                ], self::page('excellence/hangs-on?thing='.$id, $one->company));
            }
        }

        return self::table($ask, 'at_stake', [
            self::column('thing', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('share', Column::FIGURE, true), self::column('share_of'), self::column('amount', Column::FIGURE), self::column('bears'), self::column('instead'),
        ], array_values($rows), self::say('blocks.at_stake_says', ['days' => HowMuch::DAYS]));
    }

    /**
     * What could be done, laid out for a person. Nothing is switched over, ordered or written from here.
     *
     * @param  array<int, Depends>  $its
     * @param  list<Outage>  $outages
     * @param  list<EnterpriseRecoveryPlan>  $plans
     */
    private static function options(array $its, array $outages, array $plans): ?Sentences
    {
        $lines = [];
        $planned = [];

        foreach ($plans as $plan) {
            $planned[(int) $plan->essential_id] ??= $plan;
        }

        foreach ($outages as $one) {
            $all = $its[$one->company];
            $name = $one->thing === null ? self::told($one->name) : Depends::named($all->things[$one->thing]);
            $with = ['what' => ['en' => $name->in('en'), 'ar' => $name->in('ar')]];
            $plan = $one->thing === null ? null : $planned[$one->thing] ?? null;
            $others = $one->thing === null ? null : $all->inOneLine($all->web->instead($one->thing));
            $line = static fn (string $key, array $more, ?string $link): array => ['said' => self::say('options.'.$key, $with + $more), 'tone' => null, 'link' => $link];

            if (! $one->isDown()) {
                $lines[] = $line([Outage::NOT_SAID => 'ask', Outage::ONLY_CHECKED => 'reports'][$one->why] ?? 'look', [], self::page('integrations/sources', $one->company));

                continue;
            }

            $plan === null || $lines[] = $line('plan', ['plan' => $plan->name], self::page('excellence/plans/'.$plan->id, $one->company));
            $others === null || $lines[] = $line('instead', ['other' => ['en' => $others->in('en'), 'ar' => $others->in('ar')]], self::page('excellence/hangs-on?thing='.$one->thing, $one->company));
            $plan === null && $others === null && $lines[] = $line('nothing', [], $one->thing === null ? self::page('excellence/hangs-on', $one->company) : self::page('excellence/hangs-on?thing='.$one->thing, $one->company));
        }

        return $lines === [] ? null : new Sentences('options', self::say('blocks.options'), array_slice($lines, 0, 20), self::say('blocks.options_says'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<EnterpriseRecoveryPlan>  $plans
     * @param  array<int, string>  $today
     */
    private static function plans(Ask $ask, array $companies, array $plans, array $today): ?Table
    {
        $aim = static fn (?int $minutes): Said => $minutes === null ? self::say('not_agreed') : Lasts::said($minutes);

        return self::table($ask, 'plans', [
            self::column('plan', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('for'), self::column('state', Column::STATE, true), self::column('owner'), self::column('back_within'), self::column('loses_at_most'), self::column('last_tried', Column::DAY), self::column('review_on', Column::DAY),
        ], array_map(static function (EnterpriseRecoveryPlan $one) use ($ask, $companies, $today, $aim): array {
            $company = (int) $one->legal_entity_id;
            $now = self::now($one, $today[$company]);
            $state = self::stateOf($one, $today[$company]);
            $last = $one->versions->flatMap->exercises->sortByDesc('on_day')->first();

            return self::row('plan-'.$one->id, ['plan' => $one->name] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$company])]) + [
                'for' => Depends::named($one->essential), 'state' => Column::state(self::say('plan_states.'.$state), ['tried' => $last?->outcome === 'held' ? Block::GOOD : Block::WATCH, 'due' => Block::ACT][$state] ?? Block::WATCH), 'owner' => $one->owner?->name,
                'back_within' => $aim($now?->back_within_minutes), 'loses_at_most' => $aim($now?->loses_at_most_minutes), 'last_tried' => $last instanceof EnterpriseExercise ? $last->on_day->toDateString() : null, 'review_on' => $now?->review_on->toDateString(),
            ], self::page('excellence/plans/'.$one->id, $company));
        }, $plans), self::say('blocks.plans_says'));
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, Depends>  $its
     * @param  list<EnterpriseRecoveryPlan>  $plans
     */
    private static function without(Ask $ask, array $companies, array $its, array $plans): ?Table
    {
        return self::table($ask, 'without', [self::column('thing', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('kind', isMain: true), self::column('hangs')], array_map(static fn (EnterpriseEssential $one): array => self::row(
            'without-'.$one->id, ['thing' => Depends::named($one)] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[(int) $one->legal_entity_id])]) + ['kind' => self::say('kinds.'.$one->kind), 'hangs' => $its[(int) $one->legal_entity_id]->inOneLine(array_keys($its[(int) $one->legal_entity_id]->web->hangsOn((int) $one->id)))],
            self::page('excellence/plans?thing='.$one->id, (int) $one->legal_entity_id),
        ), self::missing($its, $plans)), self::say('blocks.without_says'));
    }

    /**
     * What somebody called critical and nobody wrote a plan for.
     *
     * @param  array<int, Depends>  $its
     * @param  list<EnterpriseRecoveryPlan>  $plans
     * @return list<EnterpriseEssential>
     */
    private static function missing(array $its, array $plans): array
    {
        $planned = array_flip(array_map(static fn (EnterpriseRecoveryPlan $one): int => (int) $one->essential_id, $plans));

        return array_merge(...array_map(static fn (Depends $one): array => array_values(array_filter($one->things, static fn (EnterpriseEssential $thing): bool => $thing->state === EnterpriseEssential::STANDS && $thing->weight === 'critical' && ! isset($planned[(int) $thing->id]))), array_values($its)));
    }

    private static function now(EnterpriseRecoveryPlan $one, string $today): ?EnterpriseRecoveryPlanVersion
    {
        return $one->versions->first(static fn (EnterpriseRecoveryPlanVersion $its): bool => $its->standingOn($today) === EnterpriseRecoveryPlanVersion::IN_FORCE);
    }

    private static function stateOf(EnterpriseRecoveryPlan $one, string $today): string
    {
        $now = self::now($one, $today);

        return ContinuityTold::state($one, $now, $now !== null && $now->exercises->isNotEmpty(), $today);
    }

    /**
     * @param  list<int>  $companies
     * @return list<Covered> of whatever watches services
     */
    private function coverage(array $companies): array
    {
        $names = ConnectSource::query()->whereIn('legal_entity_id', $companies)->get(['id', 'legal_entity_id', 'name', 'key'])->keyBy('id');
        $lines = [];

        foreach (Outages::WATCHING as $dataset) {
            foreach ($this->reach->among($companies, $dataset) as $one) {
                $source = $names[$one->source] ?? null;

                if ($source !== null && $one->state !== Reached::NOT_READ) {
                    $state = match ($one->state) {
                        Reached::WHOLE => Outages::goesOn($one) ? Covered::COMPLETE : Covered::STALE,
                        Reached::HOLES => Outages::goesOn($one) ? Covered::PARTIAL : Covered::STALE,
                        Reached::NEVER => Covered::UNAVAILABLE,
                        default => Covered::STALE,
                    };
                    $lines[] = new Covered((int) $source->legal_entity_id, $dataset, $one->source, self::told((string) ($source->name ?? $source->key)), $state, $one->from?->toDateString(), $one->to?->toDateString(), why: $state === Covered::COMPLETE ? null : self::say('watched.'.$state));
                }
            }
        }

        return $lines;
    }
}
