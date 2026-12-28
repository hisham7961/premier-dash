<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Procedures\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Procedures\Conformance;
use App\Domain\Enterprise\Procedures\Followed;
use App\Domain\Enterprise\Procedures\PartsOfAText;
use App\Domain\Enterprise\Procedures\ProcedureTold;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Enterprise\Written\ViewOfKeeping;
use App\Models\EnterpriseProcedure;
use App\Models\EnterpriseProcedureVersion;
use App\Models\LegalEntity;
use App\Models\User;

/** How things are done here: what holds, what has to be looked at again, what waits for a yes, and how often it was followed. */
final class ProceduresView implements OffersItsOwn, View
{
    use ViewOfKeeping;

    public const KEY = 'excellence.procedures';

    private const DUE = 'due';

    private const NONE = 'none';

    private const STATES = [EnterpriseProcedureVersion::IN_FORCE, self::DUE, EnterpriseProcedureVersion::DRAFT, EnterpriseProcedureVersion::WAITING, EnterpriseProcedureVersion::TO_COME, self::NONE];

    public function __construct(private readonly EntityClock $clock, private readonly Conformance $conformance) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(self::KEY, 'excellence', self::say('views.procedures'), self::say('views.procedures_about'), [Permissions::ENTERPRISE_VIEW_OPERATIONS], ['D11.07', 'D08.10'], ['case_events'], filters: [Filter::SEARCH, Filter::STATE], isOfDays: false);
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::say('procedure_states.'.$one)], self::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        $companies = self::companies($ask);
        $today = array_map(fn (LegalEntity $one): string => $this->clock->today($one)->toDateString(), $companies);
        $words = array_values(array_filter(explode(' ', trim(PartsOfAText::folded((string) $ask->only(Filter::SEARCH))))));
        // What its reader may not read is left out twice: by the scope of the question, and by the right of whoever the page is for.
        $all = EnterpriseProcedure::query()->whereIn('legal_entity_id', $ask->companies)->with(['owner:id,name', 'versions'])->orderBy('legal_entity_id')->orderBy('number')->get()->filter(static fn (EnterpriseProcedure $one): bool => $one->mayBeReadBy($ask->reader))
            ->each(static fn (EnterpriseProcedure $one) => $one->setRelation('versions', $one->versions->filter(static fn (EnterpriseProcedureVersion $its): bool => $its->mayBeReadBy($ask->reader))->values()));
        $its = $all->map(static function (EnterpriseProcedure $one) use ($today): array {
            $day = $today[(int) $one->legal_entity_id];
            $now = $one->versions->first(static fn (EnterpriseProcedureVersion $its): bool => $its->standingOn($day) === EnterpriseProcedureVersion::IN_FORCE);

            return ['one' => $one, 'now' => $now, 'named' => $now ?? $one->versions->first(), 'states' => array_values(array_unique(array_filter([
                $now === null ? self::NONE : EnterpriseProcedureVersion::IN_FORCE, $now !== null && $now->review_on->toDateString() <= $day ? self::DUE : null,
                ...$one->versions->map(static fn (EnterpriseProcedureVersion $its): string => $its->standingOn($day))->intersect([EnterpriseProcedureVersion::DRAFT, EnterpriseProcedureVersion::WAITING, EnterpriseProcedureVersion::TO_COME]),
            ])))];
        });
        $state = $ask->only(Filter::STATE);
        $shown = $its->filter(static fn (array $one): bool => ($state === null || in_array($state, $one['states'], true))
            && ($words === [] || PartsOfAText::met($words, PartsOfAText::folded('p'.$one['one']->number.' '.$one['one']->number.' '.$one['named']?->title.' '.$one['named']?->summary).$one['named']?->folded) === count($words)))->values()->all();

        return Building::for($ask)
            ->block('at_a_glance', self::say('blocks.at_a_glance'), static fn (): ?Figures => $its->isEmpty() ? null : self::glance($its->all()))
            ->block('procedures', self::say('blocks.procedures'), static fn (): ?Table => self::procedures($ask, $companies, $shown, $today))
            ->block('followed', self::say('blocks.followed'), fn (): ?Table => $this->followed($ask, $companies, $shown, $today))
            ->block('leads', self::say('blocks.leads'), static fn (): ?Leads => $ask->isAboutOne() && $ask->has(Permissions::ENTERPRISE_KEEP_PROCEDURES) ? self::leads(['write' => self::page('excellence/procedures/new', $ask->companies[0])]) : null)
            ->answer(gaps: $its->isEmpty() ? [self::say('gaps.no_procedures')] : [], method: self::say('views.procedures_method', ['days' => ProcedureTold::DAYS]));
    }

    /** @param  array<int, array{states: list<string>}>  $its */
    private static function glance(array $its): Figures
    {
        $of = static fn (string $state): Metric => Metric::ok(count(array_filter($its, static fn (array $one): bool => in_array($state, $one['states'], true))));

        return new Figures('at_a_glance', self::say('blocks.at_a_glance'), [
            new Tile(self::DUE, self::say('tiles.due'), $of(self::DUE), isMoreBetter: false, says: self::say('tiles.due_says')),
            new Tile(EnterpriseProcedureVersion::IN_FORCE, self::say('tiles.in_force'), $of(EnterpriseProcedureVersion::IN_FORCE)),
            new Tile(EnterpriseProcedureVersion::WAITING, self::say('tiles.waiting'), $of(EnterpriseProcedureVersion::WAITING)),
            new Tile(EnterpriseProcedureVersion::DRAFT, self::say('tiles.drafts'), $of(EnterpriseProcedureVersion::DRAFT), says: self::say('tiles.drafts_says')),
        ]);
    }

    /**
     * @param  array<int, LegalEntity>  $companies
     * @param  list<array{one: EnterpriseProcedure, now: ?EnterpriseProcedureVersion, named: ?EnterpriseProcedureVersion, states: list<string>}>  $its
     * @param  array<int, string>  $today
     */
    private static function procedures(Ask $ask, array $companies, array $its, array $today): ?Table
    {
        return self::table($ask, 'procedures', [
            self::column('title', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('number'), self::column('kind'), self::column('state', Column::STATE, true), self::column('version'), self::column('from', Column::DAY), self::column('review_on', Column::DAY), self::column('owner'),
        ], array_map(static function (array $its) use ($ask, $companies): array {
            $one = $its['one'];
            $state = array_find([self::DUE, EnterpriseProcedureVersion::WAITING, EnterpriseProcedureVersion::DRAFT, EnterpriseProcedureVersion::TO_COME, EnterpriseProcedureVersion::IN_FORCE, self::NONE], static fn (string $state): bool => in_array($state, $its['states'], true));

            return self::row('procedure-'.$one->id, ['title' => $its['named']?->title] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[(int) $one->legal_entity_id])]) + [
                'number' => (string) $one->number, 'kind' => self::say('kinds_of_procedure.'.$one->kind), 'state' => Column::state(self::say('procedure_states.'.$state), [self::DUE => Block::ACT, self::NONE => Block::WATCH, EnterpriseProcedureVersion::IN_FORCE => Block::GOOD][$state] ?? null),
                'version' => $its['now'] === null ? self::say('none_in_force') : (string) $its['now']->version, 'from' => $its['now']?->from_day->toDateString(), 'review_on' => $its['now']?->review_on->toDateString(), 'owner' => $one->owner?->name,
            ], self::page('excellence/procedures/'.$one->id, (int) $one->legal_entity_id));
        }, $its), self::say('blocks.procedures_says'));
    }

    /**
     * How often each was followed, for those whose steps are told of by some source. The others are not in the table and not said to be followed.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  list<array{one: EnterpriseProcedure}>  $its
     * @param  array<int, string>  $today
     */
    private function followed(Ask $ask, array $companies, array $its, array $today): ?Table
    {
        $rows = [];
        $told = [];

        foreach ($its as ['one' => $one]) {
            $company = (int) $one->legal_entity_id;

            if ($one->process === null) {
                continue;
            }

            $told[$company] ??= $this->conformance->processes($company);
            $judged = $this->conformance->of($company, $one->process, $one->versions->where('state', EnterpriseProcedureVersion::APPROVED), $told[$company], date('Y-m-d', (int) strtotime($today[$company].' -'.(ProcedureTold::DAYS - 1).' days')), $today[$company]);

            if ($judged === null) {
                continue;
            }

            $counts = array_count_values(array_map(static fn (array $its): string => $its['followed']->how, $judged['judged']));
            $rows[] = self::row('followed-'.$one->id, ['title' => $one->versions->first()?->title] + ($ask->isAboutOne() ? [] : ['company' => self::whose($companies[$company])]) + ['cases' => Metric::ok(count($judged['judged']))] + array_combine(Followed::ALL, array_map(static fn (string $how): Metric => Metric::ok($counts[$how] ?? 0), Followed::ALL)),
                self::page('excellence/procedures/'.$one->id, $company), ($counts[Followed::SKIPPED] ?? 0) + ($counts[Followed::OTHER_ORDER] ?? 0) > 0 ? Block::WATCH : null);
        }

        return self::table($ask, 'followed', [self::column('title', isMain: true), $ask->isAboutOne() ? null : self::column('company'), self::column('cases', Column::FIGURE, true), ...array_map(static fn (string $how): Column => new Column($how, self::say('how_followed.'.$how), Column::FIGURE), Followed::ALL)], $rows, self::say('blocks.followed_says', ['days' => ProcedureTold::DAYS]));
    }
}
