<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Technology\Views;

use App\Domain\Access\MissingPermission;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Technology\Projects;
use App\Domain\Enterprise\Technology\WatchedService;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Filter;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Enterprise\Views\ViewDefinition;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Domain\Support\Figures as InFigures;
use App\Domain\Support\ReadOnce;
use App\Models\ConnectSource;
use App\Models\FabricEntity;
use App\Models\LegalEntity;
use App\Models\User;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/** What the pages of technology have in common: whose it is, which project, the words and how far the sources go. */
trait OfTechnology
{
    /** So many days without a newer word, and what a source says is of another time. */
    private const FRESH_DAYS = 3;

    /** @param  array<string, string|int|array{en: string, ar: string}|Said>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_tech.'.$what, $with);
    }

    /** @param  string|array{en: string, ar: string}  $what */
    private static function named(string|array $what): Said
    {
        return Said::of('enterprise_tech.as_told', ['what' => $what]);
    }

    /**
     * @param  list<string>  $permissions
     * @param  list<string>  $asks
     * @param  list<string>  $datasets
     */
    private static function defined(string $page, array $permissions, array $asks, array $datasets, bool $hasProjects = true, bool $isOfDays = true): ViewDefinition
    {
        return new ViewDefinition('technology.'.$page, 'technology', self::say($page.'.title'), self::say($page.'.about'), $permissions, $asks, $datasets, filters: $hasProjects ? [Filter::PROJECT] : [], isOfDays: $isOfDays);
    }

    /** @return array<string, list<array{value: int|string, title: Said|string}>> */
    public function choices(User $reader, array $companies): array
    {
        return [Filter::PROJECT => FabricEntity::query()->whereIn('legal_entity_id', $companies)->where('kind', 'project')->whereNull('joined_into_id')->whereNotNull('name')->orderBy('name')->orderBy('id')->limit(500)->get(['id', 'name'])
            ->map(static fn (FabricEntity $one): array => ['value' => (int) $one->id, 'title' => $one->name])->all()];
    }

    private static function project(Ask $ask): ?int
    {
        $asked = $ask->only(Filter::PROJECT);

        return $asked === null ? null : (int) $asked;
    }

    /** @return array<int, LegalEntity> by their number, in the order they were asked for */
    private static function companies(Ask $ask): array
    {
        return ReadOnce::of('companies asked about '.implode(',', $ask->companies), static function () use ($ask): array {
            $found = LegalEntity::query()->whereKey($ask->companies)->get()->keyBy('id');

            return array_filter(array_combine($ask->companies, array_map(static fn (int $one): ?LegalEntity => $found->get($one), $ask->companies)));
        });
    }

    private static function whose(LegalEntity $company): Said
    {
        return self::named(['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')]);
    }

    private static function projectNamed(int $company, ?int $project): Said
    {
        $name = $project === null ? null : (Projects::of($company)->names[$project] ?? null);

        return $name === null ? self::say('of_no_project') : self::named($name);
    }

    /**
     * Figures of the registry for one company, each with the rights it rests on asked of the reader.
     *
     * @param  non-empty-list<string>  $ids
     * @return array<string, Metric>
     */
    private static function figures(Ask $ask, LegalEntity $company, array $ids, string $currency, ?DateRange $days = null): array
    {
        $needs = array_combine($ids, array_map(static fn (string $id): ?string => array_find(MetricRegistry::get($id)->needs(), static fn (string $one): bool => ! $ask->has($one)), $ids));
        $open = array_keys(array_filter($needs, static fn (?string $one): bool => $one === null));
        $days ??= $ask->days;
        $told = $open === [] ? [] : app(FigureNow::class)->of((int) $company->id, $open, $days->startDate(), $days->endDate(), $currency);

        return [...array_map(static fn (?string $needed): Metric => $needed === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::missing(Unavailable::NOT_PERMITTED, ...MissingPermission::said($needed, $ask->reader)), $needs), ...$told];
    }

    /**
     * One company has tiles. Several stand beside each other and are never added up here.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, array<string, Metric>>  $figures  by company
     * @param  array<string, Metric>  $before
     * @param  list<string>  $good  those of which more is better
     * @param  list<string>  $bad  those of which more is worse
     */
    private static function glance(string $page, array $companies, array $figures, array $before = [], array $good = [], array $bad = []): Figures|Table
    {
        $keys = array_keys($figures[array_key_first($companies)] ?? []);

        if (count($companies) === 1) {
            $its = $figures[array_key_first($companies)];

            return new Figures('at_a_glance', self::say('blocks.at_a_glance'), array_map(static fn (string $one): Tile => new Tile($one, self::say('columns.'.$one), $its[$one], $before[$one] ?? null, isMoreBetter: in_array($one, $good, true) ? true : (in_array($one, $bad, true) ? false : null), says: self::hint($one)), $keys));
        }

        return new Table('at_a_glance', self::say('blocks.at_a_glance'), [self::column('company', isMain: true), ...array_map(static fn (string $one, int $at): Column => self::column($one, Column::FIGURE, $at === 0), $keys, array_keys($keys))],
            array_values(array_map(static fn (int $id, LegalEntity $one): array => self::row('company-'.$id, ['company' => self::whose($one), ...$figures[$id]], self::page($page, $id)), array_keys($companies), $companies)), all: count($companies), says: self::say('side_by_side'));
    }

    private static function hint(string $tile): ?Said
    {
        return __('enterprise_tech.hints.'.$tile, locale: 'en') === 'enterprise_tech.hints.'.$tile ? null : self::say('hints.'.$tile);
    }

    /** Projects that were joined, each with a plan that holds: which of them is meant is for people to say. */
    private static function ofSeveralPlans(): Metric
    {
        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE, (string) __('enterprise_tech.untold.several_plans', locale: 'en'), (string) __('enterprise_tech.untold.several_plans', locale: 'ar'));
    }

    private static function money(BigDecimal|string|null $amount, ?string $currency): Metric
    {
        return $amount === null || $currency === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(Money::fromDatabase((string) $amount, trim($currency)));
    }

    /** Of a hundred of the whole, how many the part is. Of nothing, or of less than nothing, there is no share. */
    private static function share(Metric $part, Metric $whole): Metric
    {
        $missing = array_find([$whole, $part], static fn (Metric $one): bool => ! $one->isAvailable());
        $of = static fn (Metric $one): BigDecimal => BigDecimal::of($one->money()?->toDecimalString() ?? (string) $one->decimal());

        return Unit::on(match (true) {
            $missing !== null => Metric::missingAs($missing),
            ! $of($whole)->isPositive() => Metric::unavailable(Unavailable::NO_ACTIVITY),
            default => Metric::ok($of($part)->multipliedBy(100)->dividedBy($of($whole), 6, RoundingMode::HalfUp))->asSureAs($part, $whole),
        }, Unit::PERCENT);
    }

    /**
     * Of a hundred calls, how many failed. Only calls of which somebody tells whether they failed are in it, and how many
     * others there were is said.
     */
    private static function failedShare(?int $failed, ?int $judged, int $calls): Metric
    {
        $share = self::share(self::number($failed), self::number($judged));
        $others = $calls - ($judged ?? 0);

        return $others <= 0 || ! $share->isAvailable() ? $share : $share->doubted((string) __('enterprise_tech.untold.errors', ['n' => $others], 'en'), (string) __('enterprise_tech.untold.errors', ['n' => $others], 'ar'));
    }

    private static function number(int|string|null $number): Metric
    {
        return $number === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok((int) $number);
    }

    /**
     * Whether every day of these that is over was read: of one source, or of all that tell of it. Days that nobody read are
     * no days on which nothing happened.
     */
    private static function isReadFor(LegalEntity $company, string $dataset, DateRange $days, ?int $source = null): bool
    {
        $its = array_filter(app(SaysHowFarItIsRead::class)->of([(int) $company->id], $dataset), static fn (Reach $one): bool => $one->company === (int) $company->id && ($source === null || $one->source === $source));
        $last = min($days->endDate(), now()->subDay()->toDateString());

        return $its !== [] && array_all($its, static fn (Reach $one): bool => ! $one->isNothingYet() && $one->from <= $days->startDate() && $one->to >= $last);
    }

    /**
     * How far each source tells of these datasets, and who has none.
     *
     * @param  non-empty-list<string>  $datasets  the first is the one the page cannot do without
     * @return list<Covered>
     */
    private static function coverage(Ask $ask, array $datasets): array
    {
        $lines = [];
        $fresh = now()->subDays(self::FRESH_DAYS)->toDateString();

        app(SaysHowFarItIsRead::class)->ahead($ask->companies, $datasets);

        foreach ($datasets as $at => $dataset) {
            $reach = array_filter(app(SaysHowFarItIsRead::class)->of($ask->companies, $dataset), static fn (Reach $one): bool => in_array($one->company, $ask->companies, true));

            foreach ($reach as $one) {
                // Until when anybody can have been told is today, however far ahead the days go that were asked about.
                $needed = min($fresh, $ask->days->endDate());
                $state = match (true) {
                    $one->isNothingYet() => Covered::UNAVAILABLE,
                    $one->to < $needed => Covered::STALE,
                    default => Covered::COMPLETE,
                };
                $lines[] = new Covered($one->company, $dataset, $one->source, self::say('told_by', ['what' => self::say('datasets.'.$dataset), 'source' => $one->name]), $state, $one->isNothingYet() ? null : $one->from, $one->isNothingYet() ? null : $one->to,
                    why: $state === Covered::COMPLETE ? null : self::say('coverage.'.($state === Covered::STALE ? 'old' : 'never')));
            }

            foreach ($at === 0 ? array_diff($ask->companies, array_column($reach, 'company')) : [] as $id) {
                $lines[] = new Covered($id, $dataset, null, self::whose(self::companies($ask)[$id]), Covered::UNAVAILABLE, why: self::say('coverage.none.'.$dataset));
            }
        }

        return $lines;
    }

    /** What to do where nobody tells anything yet: only there, a page that has something to say does not need it. */
    private static function begin(Ask $ask, string $dataset): ?Leads
    {
        $isTold = array_any(app(SaysHowFarItIsRead::class)->of($ask->companies, $dataset), static fn (Reach $one): bool => in_array($one->company, $ask->companies, true));

        return $isTold ? null : new Leads('begin', self::say('blocks.begin'), [
            ['key' => 'connect', 'title' => self::say('begin.connect'), 'says' => self::say('coverage.none.'.$dataset), 'link' => '/enterprise/integrations'],
            ['key' => 'file', 'title' => self::say('begin.file'), 'says' => self::say('begin.file_how'), 'link' => '/enterprise/integrations/files'],
        ]);
    }

    /**
     * A table of which one page is shown.
     *
     * @param  list<Column|null>  $columns
     * @param  list<array<string, mixed>>  $rows  all of them
     * @param  array<string, Metric>  $sums
     */
    private static function table(Ask $ask, string $key, array $columns, array $rows, ?Said $says = null, array $sums = []): ?Table
    {
        $all = count($rows);
        $columns = array_values(array_filter($columns));
        $shown = array_flip(array_map(static fn (Column $one): string => $one->key, $columns));
        // Whose a row is stands in it only where several companies are asked about, and so does any other column that is left out.
        $rows = array_map(static fn (array $row): array => ['cells' => array_intersect_key($row['cells'], $shown)] + $row, array_slice($rows, ($ask->page - 1) * $ask->size, $ask->size));

        return $all === 0 ? null : new Table($key, self::say('blocks.'.$key), $columns, $rows, $ask->page, max(1, (int) ceil($all / $ask->size)), $all, $sums, $says);
    }

    /** @param  list<array{said: Said, tone: ?string, link: ?string}>  $said */
    private static function sentences(string $key, array $said, int $most = 8): ?Sentences
    {
        return $said === [] ? null : new Sentences($key, self::say('blocks.'.$key), array_slice($said, 0, $most));
    }

    /**
     * @param  array<string, mixed>  $cells  one that is null stands there as not told
     * @return array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}
     */
    private static function row(string $key, array $cells, ?string $link = null, ?string $tone = null): array
    {
        return ['key' => $key, 'cells' => $cells, 'link' => $link, 'tone' => $tone];
    }

    private static function column(string $key, string $type = Column::WORDS, bool $isMain = false, ?string $sort = null): Column
    {
        return new Column($key, self::say('columns.'.$key), $type, $isMain, $sort);
    }

    private static function whoseColumn(Ask $ask): ?Column
    {
        return $ask->isAboutOne() ? null : self::column('company', isMain: true);
    }

    /** @param  array<string, string|int>  $with */
    private static function page(string $page, int $company, array $with = []): string
    {
        return '/enterprise/technology?'.http_build_query(['view' => 'technology.'.$page, 'entity' => $company, ...$with]);
    }

    /** @return array<int, string> the sources of these companies by their number */
    private static function sources(Ask $ask): array
    {
        return ReadOnce::of('names of sources of '.implode(',', $ask->companies), static fn (): array => ConnectSource::query()->whereIn('legal_entity_id', $ask->companies)->pluck('name', 'id')->all());
    }

    /** @return array{en: string, ar: string} an amount as it stands in a sentence */
    private static function inWords(Metric $amount): array
    {
        $money = $amount->money();
        $said = $money === null ? '' : (string) InFigures::money($money->amount, $money->currency);

        return ['en' => $said, 'ar' => $said];
    }

    /** @param  array<WatchedService>|null  $services */
    private static function uptime(?array $services): Metric
    {
        $watched = array_sum(array_map(static fn (WatchedService $one): int => $one->watched, $services ?? []));

        return Unit::on($watched === 0 ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(BigDecimal::of($watched - array_sum(array_map(static fn (WatchedService $one): int => $one->down, $services)))->multipliedBy(100)->dividedBy($watched, 6, RoundingMode::Down)), Unit::PERCENT);
    }

    /** @param  array<WatchedService>|null  $services */
    private static function watchedShare(?array $services): Metric
    {
        $whole = array_sum(array_map(static fn (WatchedService $one): int => $one->whole, $services ?? []));

        return Unit::on($whole === 0 ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(BigDecimal::of(array_sum(array_map(static fn (WatchedService $one): int => min($one->watched, $one->whole), $services)))->multipliedBy(100)->dividedBy($whole, 6, RoundingMode::Down)), Unit::PERCENT);
    }

    /**
     * @param  array<WatchedService>  $services
     * @return array{0: Said, 1: string}
     */
    private static function state(array $services): array
    {
        return match (true) {
            array_all($services, static fn (WatchedService $one): bool => $one->watched === 0) => [self::say('states.not_watched'), Block::UNKNOWN],
            array_any($services, static fn (WatchedService $one): bool => $one->down > 0) => [self::say('states.was_down'), Block::ACT],
            array_any($services, static fn (WatchedService $one): bool => $one->watched < $one->whole) => [self::say('states.partly_watched'), Block::WATCH],
            default => [self::say('states.up'), Block::GOOD],
        };
    }
}
