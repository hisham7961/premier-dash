<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Connecting\Views;

use App\Domain\Access\EntityClock;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Enterprise\Connecting\ConnectedSystem;
use App\Domain\Enterprise\Connecting\ConnectedSystems;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Asked\OffersItsOwn;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\View;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;
use App\Models\User;

/**
 * What these companies are told by, whether it does well, and what somebody has to do. How each system does is said by
 * whoever reads it, and only one that was read whole is ever called well.
 */
final class ConnectedView implements OffersItsOwn, View
{
    public const KEY = 'integrations.connected';

    private const TONES = ['failing' => Block::ACT, 'halted' => Block::WATCH, 'degraded' => Block::WATCH, 'unknown' => Block::UNKNOWN, 'healthy' => Block::GOOD];

    public function __construct(private readonly ConnectedSystems $systems) {}

    public function definition(): ViewDefinition
    {
        return new ViewDefinition(
            self::KEY, 'integrations', self::say('title'), self::say('about'), permissions: [], asks: ['D01.07', 'K.odoo', 'K.odoo-inventory', 'S15.4.2'], datasets: ['connect', 'odoo:sales'],
            filters: [Filter::SEARCH, Filter::STATE], sorts: [['key' => 'name', 'title' => self::say('name')]], isOfDays: false,
        );
    }

    public function choices(User $reader, array $companies): array
    {
        return [Filter::STATE => array_map(static fn (string $one): array => ['value' => $one, 'title' => self::state($one)], ConnectedSystem::STATES)];
    }

    public function answer(Ask $ask): Answer
    {
        $all = $this->systems->of($ask->companies);
        $found = self::narrowed($all, $ask);
        $toDo = array_values(array_filter($found, static fn (ConnectedSystem $one): bool => $one->needsSomebody()));
        $live = collect($all)->where('state', '<>', ConnectedSystem::ENDED)->groupBy(static fn (ConnectedSystem $one): int => (int) $one->company->id);
        $coverage = [];

        foreach ($ask->only === [] ? LegalEntity::query()->whereKey($ask->companies)->orderBy('id')->get() : [] as $company) {
            $its = $live[$company->id] ?? collect();
            // Its books alone say nothing of its shops, its adverts and its banks.
            $lacks = $its->isEmpty() ? 'nothing_connected' : ($its->every('area', 'books') ? 'only_the_books' : null);
            $coverage[] = new Covered((int) $company->id, 'connect', null, self::say('of_company', ['company' => self::nameOf($company)]), $lacks === null ? Covered::COMPLETE : Covered::UNAVAILABLE, why: $lacks === null ? null : self::say($lacks, ['company' => self::nameOf($company)]));
        }

        return Building::for($ask)
            ->add(self::say('at_a_glance'), static fn (): ?Figures => $found === [] ? null : self::figures($found, count($toDo)))
            ->block('to_do', self::say('to_do'), static fn (): Sentences|Table|null => match (true) {
                $found === [] => null,
                $toDo === [] => new Sentences('to_do', self::say('to_do'), [['said' => self::say('nothing_to_do'), 'tone' => Block::GOOD, 'link' => null]]),
                default => self::toDo($toDo, $ask),
            })
            ->block('connected', self::say('everything'), static fn (): ?Table => $found === [] ? null : self::everything($found, $ask))
            ->block('ways', self::say('ways'), static fn (): Leads => self::ways($ask, $found === []))
            ->answer($coverage, method: self::say('method'), state: match (true) {
                $found === [] => $ask->only === [] ? Answer::UNAVAILABLE : Answer::EMPTY,
                default => null,
            });
    }

    /**
     * One that ended is told where somebody asks for it.
     *
     * @param  list<ConnectedSystem>  $all
     * @return list<ConnectedSystem>
     */
    private static function narrowed(array $all, Ask $ask): array
    {
        [$search, $state] = [$ask->only(Filter::SEARCH), $ask->only(Filter::STATE)];

        return array_values(array_filter($all, static fn (ConnectedSystem $one): bool => ($state === null ? $one->state !== ConnectedSystem::ENDED : $one->state === $state)
            && ($search === null || mb_stripos(implode(' ', [$one->name, ...$one->provider, $one->company->displayName('en'), $one->company->displayName('ar')]), (string) $search) !== false)));
    }

    /** @param  non-empty-list<ConnectedSystem>  $found */
    private static function figures(array $found, int $toDo): Figures
    {
        $of = static fn (string ...$states): int => count(array_filter($found, static fn (ConnectedSystem $one): bool => in_array($one->state, $states, true)));
        $asked = count($found) - $of(ConnectedSystem::BY_FILE, ConnectedSystem::NOT_HERE);

        return new Figures('at_a_glance', self::say('at_a_glance'), [
            new Tile('to_do', self::say('tiles.to_do'), Metric::ok($toDo), isMoreBetter: false),
            new Tile('well', self::say('tiles.well'), Metric::ok(count(array_filter($found, static fn (ConnectedSystem $one): bool => $one->isWell()))), says: self::say('tiles.of_all', ['all' => $asked])),
            new Tile('gaps', self::say('tiles.gaps'), Metric::ok($of('degraded'))),
            new Tile('silent', self::say('tiles.silent'), Metric::ok($of('failing', 'halted'))),
            new Tile('unknown', self::say('tiles.unknown'), Metric::ok($of('unknown'))),
        ]);
    }

    /** @param  non-empty-list<ConnectedSystem>  $toDo  all of them stand on the first page of it: nobody turns pages to find what is urgent */
    private static function toDo(array $toDo, Ask $ask): Table
    {
        return new Table('to_do', self::say('to_do'), array_values(array_filter([
            new Column('name', self::say('name'), isMain: true),
            $ask->isAboutOne() ? null : new Column('company', self::say('company')),
            new Column('why', self::say('why_column')),
            new Column('next', self::say('next')),
        ])), array_map(static fn (ConnectedSystem $one): array => ['key' => $one->key, 'link' => $one->link, 'tone' => ($tone = self::TONES[$one->state] ?? Block::WATCH) === Block::GOOD ? Block::WATCH : $tone, 'cells' => array_filter([
            'name' => $one->name,
            'company' => $ask->isAboutOne() ? null : self::told(self::nameOf($one->company)),
            'why' => self::why($one),
            'next' => self::told($one->next),
        ], static fn (mixed $cell): bool => $cell !== null)], $toDo), all: count($toDo));
    }

    /** @param  non-empty-list<ConnectedSystem>  $found */
    private static function everything(array $found, Ask $ask): Table
    {
        // The usual order is by what they are about: whoever needs somebody stands above.
        $turned = str_starts_with((string) $ask->sort, '-') ? -1 : 1;
        usort($found, static fn (ConnectedSystem $one, ConnectedSystem $other): int => $ask->sort === null ? [$one->area, $one->name] <=> [$other->area, $other->name] : $turned * strnatcasecmp($one->name, $other->name));

        return new Table('connected', self::say('everything'), array_values(array_filter([
            new Column('name', self::say('name'), isMain: true, sort: 'name'),
            new Column('area', self::say('area')),
            $ask->isAboutOne() ? null : new Column('company', self::say('company')),
            new Column('state', self::say('state'), Column::STATE, isMain: true),
            new Column('until', self::say('until'), Column::MOMENT),
            new Column('since', self::say('since')),
            new Column('missing', self::say('missing_column')),
        ])), array_map(static fn (ConnectedSystem $one): array => ['key' => $one->key, 'link' => $one->link, 'tone' => null, 'cells' => array_filter([
            'name' => $one->name === $one->provider['en'] ? $one->name : self::say('named', ['name' => $one->name, 'provider' => $one->provider]),
            'area' => self::say('areas.'.$one->area),
            'company' => $ask->isAboutOne() ? null : self::told(self::nameOf($one->company)),
            'state' => Column::state(self::state($one->state), self::TONES[$one->state] ?? null),
            'since' => match (true) {
                $one->since !== null => self::say('from_day', ['day' => $one->since->toDateString()]),
                // Odoo is mirrored as a whole, and a list that is told whole each time has no beginning.
                $one->until !== null => self::say('from_the_beginning'),
                default => null,
            },
            'missing' => match (true) {
                $one->missing !== [] => self::told(self::joined($one->missing)),
                $one->isWell() => self::say('nothing_missing'),
                default => null,
            },
        ], static fn (mixed $cell): bool => $cell !== null) + ['until' => $one->until?->toIso8601String()]], array_slice($found, ($ask->page - 1) * $ask->size, $ask->size)), $ask->page, max(1, (int) ceil(count($found) / $ask->size)), count($found));
    }

    /** While nothing is connected the ways to begin. Afterwards they stand on the pages of the area, and what is left is the stop. */
    private static function ways(Ask $ask, bool $isBeginning): Leads
    {
        $of = $ask->isAboutOne() ? '?entity='.$ask->companies[0] : '';

        return new Leads('ways', self::say('ways'), array_map(static fn (string $key, string $to): array => ['key' => $key, 'title' => self::say("leads.{$key}"), 'says' => self::say("leads.{$key}_says"), 'link' => $to.$of], ...($isBeginning
            ? [['connect', 'file'], ['/enterprise/integrations/catalogue', '/enterprise/integrations/files']]
            : [['stops'], ['/enterprise/settings/stops']])));
    }

    /**
     * @param  non-empty-list<array{en: string, ar: string}>  $words
     * @return array{en: string, ar: string}
     */
    private static function joined(array $words): array
    {
        return ['en' => implode(', ', array_column($words, 'en')), 'ar' => implode('، ', array_column($words, 'ar'))];
    }

    private static function why(ConnectedSystem $one): Said
    {
        if ($one->why === null) {
            return self::state($one->state);
        }

        // Whatever else is wrong, a right that ends within a week is said beside it: after that nothing of it can be put right without a new one.
        if ($one->rightEndsAt === null || $one->rightEndsAt->isPast() || $one->rightEndsAt->greaterThanOrEqualTo(now()->addDays(7))) {
            return self::told($one->why);
        }

        $day = ['day' => $one->rightEndsAt->setTimezone(app(EntityClock::class)->zoneOf($one->company)['zone'])->toDateString()];

        return $one->why['code'] === 'right_ends_soon' ? self::say('ends_on', $day) : self::say('ends_too', [...$day, 'told' => array_intersect_key($one->why, ['en' => 1, 'ar' => 1])]);
    }

    /** @param  array{en: string, ar: string, code?: string}  $words */
    private static function told(array $words): Said
    {
        return self::say('as_told', ['told' => array_intersect_key($words, ['en' => 1, 'ar' => 1])]);
    }

    private static function state(string $state): Said
    {
        return in_array($state, [ConnectedSystem::NOT_HERE, ConnectedSystem::BY_FILE, ConnectedSystem::ENDED], true) ? self::say("states.{$state}") : Said::of("enterprise_runs.health.{$state}");
    }

    /** @return array{en: string, ar: string} */
    private static function nameOf(LegalEntity $company): array
    {
        return ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')];
    }

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_center.connected.'.$what, $with);
    }
}
