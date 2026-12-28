<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Enterprise\Operations\Costs;
use App\Domain\Enterprise\Operations\Hypotheses;
use App\Domain\Enterprise\Operations\LookedAt;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\WhatStandsOut;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Paths;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\Process\Mined;
use App\Domain\Strategy\Said;
use App\Models\EnterpriseHypothesis;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** One process: the way most cases take and the others, where they wait, what goes back, what nobody saw, and what one costs. */
final readonly class ProcessView implements OffersItsOwn, View
{
    use OfWork;

    public const KEY = 'excellence.process';

    /** So many ways are drawn. The rest is told in one line of the table with how many cases took them. */
    private const DRAWN = 30;

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('process.title'), self::say('process.about'), [P::ENTERPRISE_VIEW_OPERATIONS], ['D08.03', 'D08.04', 'D08.06', 'D08.07', 'D08.08', 'S11.1.2', 'T13'], self::RESTS, [Filter::PROCESS]);
    }

    public function choices(User $reader, array $companies): array
    {
        $found = [];

        foreach (NamedCompanies::of($companies) as $company) {
            foreach (array_keys(app(Processes::class)->openTo($reader, $company)) as $process) {
                $found[$process] ??= ['value' => $process, 'title' => app(Processes::class)->name($company, $process)];
            }
        }

        return [Filter::PROCESS => array_values($found)];
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $asked = $ask->only(Filter::PROCESS);
        $asked ??= array_key_first(array_merge(...array_values(array_map(fn ($one): array => app(Processes::class)->openTo($ask->reader, $one), $companies))));
        $looks = $asked === null ? [] : array_filter(self::looks($ask, (string) $asked));

        if (count($looks) !== 1) {
            // Several companies have it: their cases are never mixed, and each has its own page of it.
            return Building::for($ask)->block('by_company', self::say('blocks.by_company'), static fn (): ?Table => self::byCompany($ask, $looks))->answer(self::coverage($ask), self::gaps($ask, $looks), self::say('process.method'));
        }

        $id = array_key_first($looks);
        $look = $looks[$id][$asked];
        $mined = $look->mined;
        $building = Building::for($ask)->block('at_a_glance', self::name($look), static fn (): Figures => self::glance($ask, $look));

        if ($mined !== null) {
            $building
                ->block('map', self::say('blocks.map'), static fn (): ?Paths => self::map($look))
                ->block('ways', self::say('blocks.ways'), static fn (): ?Table => self::ways($ask, $look))
                ->block('waits', self::say('blocks.waits'), static fn (): ?Table => self::waits($look))
                ->block('agreed', self::say('blocks.agreed'), static fn (): ?Table => self::agreed($look))
                ->block('against', self::say('blocks.against'), static fn (): ?Sentences => self::against($look))
                ->block('goes_with', self::say('blocks.goes_with'), static fn (): ?Table => self::goesWith($look))
                ->block('teams', self::say('blocks.teams'), static fn (): ?Table => self::teams($look))
                ->block('cost', self::say('blocks.cost'), static fn (): ?Figures => self::cost($ask, $look))
                ->block('not_whole', self::say('blocks.not_whole'), static fn (): ?Sentences => self::notWhole($look))
                ->block('thoughts', self::say('blocks.thoughts'), static fn (): ?Table => self::thoughts($id, (string) $asked));
        }

        return $building->answer(self::coverage($ask, $look->cases->datasets() ?: ['case_events']), self::gaps($ask, $looks), self::say('process.method'), $look->toldAt);
    }

    /** @param  array<int, array<string, LookedAt>>  $looks */
    private static function byCompany(Ask $ask, array $looks): ?Table
    {
        [$rows, $companies] = [[], self::companies($ask)];

        foreach ($looks as $id => $some) {
            foreach ($some as $process => $look) {
                $of = static fn (callable $which): Metric => self::figure($look, $which);
                $rows[] = self::row("{$id}|{$process}", ['company' => self::whose($companies[$id]), 'process' => self::name($look), 'cases' => $of(static fn (LookedAt $one): Metric => self::count($one->mined->cases())), 'usual' => $of(static fn (LookedAt $one): Metric => $one->mined->usual()), 'done_again' => $of(static fn (LookedAt $one): Metric => $one->mined->doneAgain())], self::view('process', $id, ['process' => $process]));
            }
        }

        return self::whole('by_company', [self::column('company', isMain: true), self::column('process', isMain: true), self::figures('cases', true), self::figures('usual'), self::figures('done_again')], $rows, self::say('process.each_apart'));
    }

    private static function glance(Ask $ask, LookedAt $look): Figures
    {
        $of = static fn (callable $which): Metric => self::figure($look, $which);
        $tile = static fn (string $key, callable $which, ?bool $isMoreBetter = null, ?array $with = null): Tile => new Tile($key, self::say('tiles.'.$key), $of($which), isMoreBetter: $isMoreBetter, says: self::say('tiles.'.$key.'_says', $with ?? []));

        return new Figures('at_a_glance', self::name($look), [
            $tile('cases', static fn (LookedAt $one): Metric => self::count($one->mined->cases())),
            $tile('open', static fn (LookedAt $one): Metric => self::count($one->mined->cases('open'))),
            $tile('usual', static fn (LookedAt $one): Metric => $one->mined->usual()),
            $tile('usual_working', static fn (LookedAt $one): Metric => $one->mined->usualOnWorkingDays()),
            $tile('usual_with_open', static fn (LookedAt $one): Metric => $one->mined->usualWithTheOpen()),
            $tile('mostly', static fn (LookedAt $one): Metric => $one->mined->mostlyUnder()),
            $tile('in_time', static fn (LookedAt $one): Metric => $one->mined->inTime(), true),
            $tile('done_again', static fn (LookedAt $one): Metric => $one->mined->doneAgain(), false),
            $tile('as_meant', static fn (LookedAt $one): Metric => $one->mined->asMeant(), true),
        ]);
    }

    private static function map(LookedAt $look): ?Paths
    {
        $told = $look->mined->told;
        $ways = array_slice($told['ways'], 0, self::DRAWN);

        return $ways === [] ? null : new Paths('map', self::say('blocks.map'),
            array_map(static fn (array $one): array => ['key' => $one['key'], 'title' => Processes::step($look->process, $one['key']), 'number' => $one['cases'], 'takes' => $one['waiting_median'] === null ? null : $look->mined->hours($one['waiting_median'], $one['waiting'])], $told['activities']),
            array_map(static fn (array $one): array => ['from' => $one['from'], 'to' => $one['to'], 'number' => $one['number'], 'waits' => $one['median'] === null ? null : $look->mined->hours($one['median'], $one['number'], $one['of_a_day']), 'is_planned' => $one['is_planned']], $ways),
            self::say('process.map_says'));
    }

    /** The ways with how many cases took each: the line at the end is what the others came to, so that they add up to all. */
    private static function ways(Ask $ask, LookedAt $look): ?Table
    {
        ['variants' => $variants, 'other_variants' => $others] = $look->mined->told;
        $all = $look->mined->cases();
        $rows = array_map(static fn (int $at, array $one): array => self::row('way-'.$at, [
            'way' => self::say('process.way', ['steps' => self::inOrder($look, $one['path'])]), 'number' => self::count($one['number']), 'share' => Mined::share($one['number'], $all), 'usual' => $one['median'] === null ? null : $look->mined->hours($one['median'], $one['measured']),
        ]), array_keys($variants), $variants);

        if (($others['number'] ?? 0) > 0) {
            $rows[] = self::row('way-others', ['way' => self::say('process.other_ways', ['n' => $others['ways']]), 'number' => self::count($others['number']), 'share' => Mined::share($others['number'], $all), 'usual' => null]);
        }

        return $rows === [] ? null : self::table($ask, 'ways', [self::column('way', isMain: true), self::figures('number', true), self::figures('share', true), self::figures('usual')], $rows, self::say('process.ways_says', ['n' => $all]));
    }

    /** @param  list<string>  $path */
    private static function inOrder(LookedAt $look, array $path): array
    {
        $said = static fn (string $locale, string $then): string => implode($then, array_map(static fn (string $one): string => Processes::step($look->process, $one)->in($locale), $path));

        return ['en' => $said('en', ' > '), 'ar' => $said('ar', ' ثم ')];
    }

    private static function waits(LookedAt $look): ?Table
    {
        $rows = [];

        foreach ($look->mined->mostTimePasses() as $one) {
            $hours = static fn (?int $seconds): ?Metric => $seconds === null ? null : $look->mined->hours($seconds, $one['number'], $one['of_a_day']);
            $rows[] = self::row($one['from'].'>'.$one['to'], [
                'between' => WhatStandsOut::between($look->process, $one['from'], $one['to']), 'number' => self::count($one['number']), 'usual' => $hours($one['median']), 'working' => $hours($one['working']), 'mostly' => $hours($one['most']),
                'is' => ['said' => self::say('is.'.($one['is_back'] ? 'back' : $one['is'] ?? 'not_told')), 'tone' => null],
            ]);
        }

        return self::whole('waits', [self::column('between', isMain: true), self::column('is', Column::STATE), self::figures('number'), self::figures('usual', true), self::figures('working'), self::figures('mostly')], array_slice($rows, 0, 12), self::say('process.waits_says'));
    }

    private static function agreed(LookedAt $look): ?Table
    {
        $rows = array_map(static fn (array $one): array => self::row($one['from'].'>'.$one['to'], [
            'between' => WhatStandsOut::between($look->process, $one['from'], $one['to']), 'agreed' => self::say('agreed_in.'.$one['in'], ['hours' => WhatStandsOut::plain((string) $one['hours'])]),
            'kept' => self::count($one['kept']), 'late' => self::count($one['late']), 'open_late' => self::count($one['open_late']), 'not_known' => self::count($one['not_known']), 'usual' => $one['median'] === null ? null : $look->mined->hours($one['median'], $one['kept'] + $one['late']),
        ], tone: $one['late'] + $one['open_late'] > 0 ? Block::WATCH : null), $look->mined->told['agreed']);

        return self::whole('agreed', [self::column('between', isMain: true), self::column('agreed', isMain: true), self::figures('kept'), self::figures('late', true), self::figures('open_late'), self::figures('not_known'), self::figures('usual')], $rows, self::say('process.agreed_says'));
    }

    private static function against(LookedAt $look): ?Sentences
    {
        $meant = $look->mined->told['meant'];
        $step = static fn (string $one): mixed => Processes::step($look->process, $one);
        $said = [];

        foreach (['skipped', 'strange', 'out_of_place'] as $kind) {
            foreach (array_slice($meant[$kind], 0, 5, true) as $one => $cases) {
                $said[] = ['said' => self::say('against.'.$kind, ['step' => $step((string) $one), 'n' => $cases, 'of' => $meant['judged']]), 'tone' => $look->agreed === null ? null : Block::WATCH, 'link' => null];
            }
        }

        return $said === [] ? null : new Sentences('against', self::say('blocks.against'), $said, self::say('process.against_'.($look->agreed === null ? 'usual' : 'agreed')));
    }

    /** What long cases have more often than others. It goes together with being long and is not told as what makes them long. */
    private static function goesWith(LookedAt $look): ?Table
    {
        $rows = array_map(static function (array $one) use ($look): array {
            [$what, $is] = [...explode(':', $one['trait'], 2), ''];

            return self::row($one['trait'], [
                'trait' => $is === '' ? self::say('traits.'.$what) : self::say('trait', ['what' => self::say('traits.'.$what), 'is' => self::namedTrait($look, $what, $is)]), 'with' => self::count($one['with']), 'median_with' => $look->mined->hours($one['median_with'], $one['with']), 'median_without' => $look->mined->hours($one['median_without'], $one['without']),
            ]);
        }, array_slice($look->mined->told['suspects'], 0, 8));

        return self::whole('goes_with', [self::column('trait', isMain: true), self::figures('with'), self::figures('median_with', true), self::figures('median_without', true)], $rows, self::say('process.goes_with_says'));
    }

    /** A source, a supplier and a step are told by their names, and not by the keys records have for them. */
    private static function namedTrait(LookedAt $look, string $what, string $is): string|Said
    {
        return match ($what) {
            'source' => (string) (DB::table('connect_sources')->where('legal_entity_id', $look->company->id)->where('id', (int) $is)->value('name') ?? $is),
            'supplier' => (string) (DB::table('fabric_supplies')->where('legal_entity_id', $look->company->id)->where('supplier_key', $is)->whereNotNull('supplier_name')->value('supplier_name') ?? $is),
            'skipped', 'strange', 'out_of_place' => Processes::step($look->process, $is),
            default => str_replace('_', ' ', $is),
        };
    }

    private static function teams(LookedAt $look): ?Table
    {
        $rows = array_map(static fn (array $one): array => self::row($one['key'], ['team' => self::plain(str_replace(['_', '-'], ' ', $one['key'])), 'steps' => self::count($one['number']), 'usual' => $one['median'] === null ? null : $look->mined->hours($one['median'], $one['number'])]), $look->mined->teams());
        usort($rows, static fn (array $one, array $other): int => $one['key'] <=> $other['key']);

        return self::whole('teams', [self::column('team', isMain: true), self::figures('steps', true), self::figures('usual', true)], $rows, self::say('process.teams_says'));
    }

    private static function cost(Ask $ask, LookedAt $look): ?Figures
    {
        $its = Costs::of($look, $ask->days);

        if ($its === null || $look->mined->told['costs'] === [] && ($look->agreed?->definition['fixed'] ?? null) === null) {
            return null;
        }

        $tile = static fn (string $key, Metric $value): Tile => new Tile($key, self::say('tiles.'.$key), $value, says: self::say('tiles.'.$key.'_says'));
        $half = intdiv(max(2, $look->mined->told['through']), 2);

        return new Figures('cost', self::say('blocks.cost'), [
            $tile('cost_each', $its->each), $tile('fixed_each', $its->fixedEach ?? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT)), $tile('cost_whole', $its->whole),
            new Tile('cost_at_half', self::say('tiles.cost_at_half', ['n' => $half]), $its->at($half), says: self::say('tiles.cost_at_half_says')),
        ], self::say('process.cost_says'));
    }

    /** What the numbers above leave out or cannot know, each with how many cases. */
    private static function notWhole(LookedAt $look): ?Sentences
    {
        $told = $look->mined->told;
        $said = [];

        foreach (['cut_start', 'end_alone', 'began_before', 'end_unknown', 'untimed', 'before'] as $one) {
            ($told['cases'][$one] ?? 0) === 0 || $said[] = self::say('not_whole.'.$one, ['n' => $told['cases'][$one]]);
        }

        foreach (['doubled', 'reordered', 'same_moment'] as $one) {
            ($told['events'][$one] ?? 0) === 0 || $said[] = self::say('not_whole.'.$one, ['n' => $told['events'][$one]]);
        }

        foreach ($told['besides'] as $one => $many) {
            $said[] = self::say('not_whole.'.$one, ['n' => $many]);
        }

        foreach ($told['unseen'] as $one) {
            $said[] = self::say('not_whole.unseen', ['step' => Processes::step($look->process, $one)]);
        }

        $told['teams_not_shown'] === 0 || $said[] = self::say('not_whole.teams', ['n' => $told['teams_not_shown']]);
        $told['teams'] === [] || $look->mined->teams() !== [] || $said[] = self::say('not_whole.teams_beside', ['n' => count($told['teams'])]);

        return $said === [] ? null : new Sentences('not_whole', self::say('blocks.not_whole'), array_map(static fn ($one): array => ['said' => $one, 'tone' => Block::UNKNOWN, 'link' => null], $said));
    }

    private static function thoughts(int $company, string $process): ?Table
    {
        $rows = EnterpriseHypothesis::query()->where('legal_entity_id', $company)->where('process', $process)->orderByRaw("state = 'open' desc")->orderByDesc('id')->limit(20)->get()->map(static fn (EnterpriseHypothesis $one): array => self::row('thought-'.$one->id, [
            'thought' => self::plain($one->thought), 'state' => ['said' => self::say('hypothesis_states.'.$one->state), 'tone' => $one->state === EnterpriseHypothesis::HELD_UP ? Block::GOOD : null],
            'for' => self::count(count(array_filter($one->evidence, static fn (array $its): bool => $its['side'] === Hypotheses::FOR))), 'against' => self::count(count(array_filter($one->evidence, static fn (array $its): bool => $its['side'] === Hypotheses::AGAINST))),
        ], '/enterprise/excellence/processes?'.http_build_query(['entity' => $company, 'process' => $process])))->all();

        return self::whole('thoughts', [self::column('thought', isMain: true), self::column('state', Column::STATE, true), self::figures('for'), self::figures('against')], $rows, self::say('process.thoughts_says'));
    }
}
