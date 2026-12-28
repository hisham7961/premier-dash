<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Operations\Views;

use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Center\NamedCompanies;
use App\Domain\Enterprise\Operations\LookedAt;
use App\Domain\Enterprise\Operations\Looks;
use App\Domain\Enterprise\Operations\Measures;
use App\Domain\Enterprise\Operations\Processes;
use App\Domain\Enterprise\Operations\Rented;
use App\Domain\Enterprise\Operations\Standing;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/**
 * What the pages of how work runs share: the words, the companies, a look at each process and who told of it.
 *
 * A page outlives a request where the program stays up, and what was found out about processes must not: so a page asks for
 * whoever knows them each time and holds none of them.
 */
trait OfWork
{
    /** What the cases of processes are made of. The log is first, see {@see ProcessesMoved}. */
    private const RESTS = ['case_events', 'orders', 'charges', 'parcels', 'supplies', 'freights', 'work_items'];

    /** So many days without a newer word, and what a source says is of another time. */
    private const FRESH_DAYS = 3;

    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_ops.'.$what, $with);
    }

    private static function plain(string $what): Said
    {
        return Said::of('enterprise_ops.as_told', ['what' => $what]);
    }

    private static function whose(LegalEntity $company): Said
    {
        return Said::of('enterprise_ops.as_told', ['what' => ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')]]);
    }

    /** @return array<int, LegalEntity> by their number, in the order they were asked for */
    private static function companies(Ask $ask): array
    {
        $found = NamedCompanies::of($ask->companies);

        return array_filter(array_combine($ask->companies, array_map(static fn (int $one): ?LegalEntity => $found->get($one), $ask->companies)));
    }

    /**
     * Every process of every company that the reader may see, looked at over the days asked for.
     *
     * @return array<int, array<string, LookedAt>>
     */
    private static function looks(Ask $ask, ?string $only = null): array
    {
        [$processes, $looks, $found] = [app(Processes::class), app(Looks::class), []];

        foreach (self::companies($ask) as $id => $company) {
            $open = array_keys($processes->openTo($ask->reader, $company));
            $found[$id] = $looks->of($company, $ask->days, $only === null ? $open : array_intersect($open, [$only]));
        }

        return $found;
    }

    private static function name(LookedAt $look): Said
    {
        return app(Processes::class)->name($look->company, $look->process);
    }

    /** The figures of a process, and why there are none while it is read. */
    private static function figure(LookedAt $look, callable $which): Metric
    {
        return $look->mined === null ? Measures::notRead($look) : $which($look);
    }

    private static function count(int $many): Metric
    {
        return Metric::ok($many);
    }

    private static function money(mixed $amount, ?string $currency): Metric
    {
        return $amount === null || $currency === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(Money::fromDatabase((string) $amount, trim($currency)));
    }

    /**
     * What is not in this answer, said once for a reason: a process being read, one shown as it was, one that is closed to
     * this reader, days nobody can place, two zones in one log.
     *
     * @param  array<int, array<string, LookedAt>>  $looks
     * @return list<Said>
     */
    private static function gaps(Ask $ask, array $looks): array
    {
        [$gaps, $companies] = [[], self::companies($ask)];

        foreach ($looks as $id => $some) {
            foreach ($some as $look) {
                $named = ['process' => self::name($look), 'company' => self::whose($companies[$id])];
                $gap = match (true) {
                    $look->state === LookedAt::OLD => self::say('gaps.old', [...$named, 'at' => (string) $look->toldAt?->toDateString()]),
                    $look->state !== LookedAt::READY => self::say('gaps.'.$look->state, $named),
                    count($look->mined->told['zones'] ?? []) > 1 => self::say('gaps.zones', [...$named, 'zones' => implode(', ', $look->mined->told['zones'])]),
                    default => null,
                };
                $gap === null || $gaps[] = $gap;
            }

            $first = reset($some);
            $first === false || $first->mined === null || $first->mined->told['days_off_known'] || $gaps[] = self::say('gaps.days_off', ['company' => self::whose($companies[$id])]);
        }

        foreach ($companies as $id => $one) {
            $all = count(app(Processes::class)->of($one));
            $closed = $all - count(app(Processes::class)->openTo($ask->reader, $one));
            $all === 0 && $gaps[] = self::say('gaps.no_process', ['company' => self::whose($one)]);
            $closed > 0 && ($looks === [] || isset($looks[$id])) && $gaps[] = self::say('gaps.closed', ['n' => $closed, 'company' => self::whose($one)]);
        }

        return $gaps;
    }

    /**
     * How far each source tells of what the processes are made of. A company in Odoo is told of by its books as well.
     *
     * @param  list<string>  $datasets
     * @return list<Covered>
     */
    private static function coverage(Ask $ask, array $datasets = self::RESTS): array
    {
        [$lines, $heard] = [[], []];
        $old = now()->subDays(self::FRESH_DAYS)->toDateString();

        app(SaysHowFarItIsRead::class)->ahead($ask->companies, $datasets);

        foreach ($datasets as $dataset) {
            foreach (app(SaysHowFarItIsRead::class)->of($ask->companies, $dataset) as $one) {
                if (! in_array($one->company, $ask->companies, true)) {
                    continue;
                }

                /** @var Reach $one */
                $state = match (true) {
                    $one->isNothingYet() => Covered::UNAVAILABLE,
                    $one->to < $old => Covered::STALE,
                    default => Covered::COMPLETE,
                };
                $heard[$one->company] = true;
                $lines[] = new Covered($one->company, $dataset, $one->source, self::plain($one->name), $state, $one->isNothingYet() ? null : $one->from, $one->isNothingYet() ? null : $one->to,
                    why: $state === Covered::COMPLETE ? null : self::say('coverage.'.($state === Covered::STALE ? 'old' : 'never')));
            }
        }

        foreach (array_diff_key(self::companies($ask), $heard) as $id => $company) {
            $lines[] = new Covered($id, $datasets[0], null, self::whose($company), Covered::PARTIAL, why: self::say('coverage.none'));
        }

        return $lines;
    }

    /**
     * Whose tools no source tells of, or that this reader may not see them.
     *
     * @return list<Said>
     */
    private static function toolsUntold(Ask $ask): array
    {
        if (! $ask->has(P::ENTERPRISE_VIEW_TECHNOLOGY)) {
            return [self::say('gaps.tools_closed')];
        }

        $told = array_flip(array_column(Rented::of($ask->companies), 'company'));

        return array_values(array_map(static fn (LegalEntity $one): Said => self::say('gaps.no_tools', ['company' => self::whose($one)]), array_diff_key(self::companies($ask), $told)));
    }

    /** That something was looked for and nothing found stands where the part would: it is not left out in silence. */
    private static function nothing(string $key): Sentences
    {
        return new Sentences($key, self::say('blocks.'.$key), [['said' => self::say('nothing_seen'), 'tone' => Block::UNKNOWN, 'link' => null]]);
    }

    /** @param  list<Standing>  $found */
    private static function lookAt(array $found, int $most = 6): ?Sentences
    {
        $said = array_map(static fn (Standing $one): array => ['said' => $one->said, 'tone' => in_array($one->kind, [Standing::TARGET_MISSED, Standing::LATE], true) ? Block::ACT : Block::WATCH, 'link' => $one->link], array_slice($found, 0, $most));
        count($found) > $most && $said[] = ['said' => self::say('look_at.more', ['n' => count($found) - $most]), 'tone' => Block::WATCH, 'link' => null];

        return $said === [] ? null : new Sentences('look_at', self::say('blocks.look_at'), $said, self::say('look_at.says'));
    }

    /**
     * @param  list<Column|null>  $columns
     * @param  list<array<string, mixed>>  $rows  all of them
     */
    private static function table(Ask $ask, string $key, array $columns, array $rows, ?Said $says = null): Table
    {
        $rows = self::fitted($columns, $rows);
        $all = count($rows);

        return new Table($key, self::say('blocks.'.$key), array_values(array_filter($columns)), array_slice($rows, ($ask->page - 1) * $ask->size, $ask->size), $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: $says);
    }

    /** @param  list<Column|null>  $columns  of a table that is shown whole */
    private static function whole(string $key, array $columns, array $rows, ?Said $says = null): ?Table
    {
        return $rows === [] ? null : new Table($key, self::say('blocks.'.$key), array_values(array_filter($columns)), self::fitted($columns, $rows), all: count($rows), says: $says);
    }

    /**
     * A cell without its column is left out, as the company is on a page about one.
     *
     * @param  list<Column|null>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return list<array<string, mixed>>
     */
    private static function fitted(array $columns, array $rows): array
    {
        $has = array_flip(array_map(static fn (Column $one): string => $one->key, array_filter($columns)));

        return array_map(static fn (array $row): array => [...$row, 'cells' => array_intersect_key($row['cells'], $has)], array_values($rows));
    }

    /**
     * @param  array<string, mixed>  $cells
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

    private static function figures(string $key, bool $isMain = false, ?string $sort = null): Column
    {
        return self::column($key, Column::FIGURE, $isMain, $sort);
    }

    /** One company needs no name beside each row. */
    private static function ofWhom(Ask $ask): ?Column
    {
        return $ask->isAboutOne() ? null : self::column('company', isMain: true);
    }

    private static function view(string $key, int $company, array $with = []): string
    {
        return '/enterprise/excellence?'.http_build_query(['view' => 'excellence.'.$key, 'entity' => $company, ...$with], '', '&', PHP_QUERY_RFC3986);
    }
}
