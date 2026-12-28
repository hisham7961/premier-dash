<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Supply\Views;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Supply\Lying;
use App\Domain\Enterprise\Views\Answer;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Leads;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Building;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Enterprise\Views\Unit;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Closure;

/** What the pages of supply have in common: words, ways, rows and amounts of one currency. */
trait OfSupply
{
    /** @param  array<string, mixed>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_supply.'.$what, $with);
    }

    /** What a source calls something, or what a person typed: the same in both languages. */
    private static function told(string|int|null $words): Said
    {
        return self::say('as_told', ['words' => (string) $words]);
    }

    /** A word the datasets have for a state, a kind or a way. */
    private static function word(string $word): Said
    {
        return Said::of('enterprise_facts.words.'.$word);
    }

    /** @param  array<string, string|int>  $with */
    private static function way(string $view, array $with = []): string
    {
        return '/enterprise/supply?'.http_build_query(['view' => 'supply.'.$view, ...$with]);
    }

    /**
     * @param  array<string, mixed>  $cells
     * @return array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}
     */
    private static function row(string $key, array $cells, ?string $link = null, ?string $tone = null): array
    {
        return ['key' => $key, 'cells' => $cells, 'link' => $link, 'tone' => $tone];
    }

    /**
     * @param  array<string, string>  $types  a column by its key: its type, with `!` behind what a small screen shows first
     * @return list<Column>
     */
    private static function columns(array $types): array
    {
        return array_map(static fn (string $key, string $type): Column => new Column($key, self::say('columns.'.$key), rtrim($type, '!'), str_ends_with($type, '!')), array_keys($types), $types);
    }

    /**
     * @param  list<Column>  $columns
     * @param  list<array{key: string, cells: array<string, mixed>, link: ?string, tone: ?string}>  $rows
     */
    private static function paged(Ask $ask, string $key, Said $title, array $columns, array $rows, ?Said $says = null): Table
    {
        $pages = max(1, (int) ceil(count($rows) / $ask->size));
        $page = min($ask->page, $pages);

        return new Table($key, $title, $columns, array_slice($rows, ($page - 1) * $ask->size, $ask->size), $page, $pages, count($rows), says: $says);
    }

    /** @param  list<array{said: Said, tone: ?string, link: ?string}>  $these */
    private static function sentences(string $key, Said $title, array $these, ?Said $says = null): ?Sentences
    {
        return $these === [] ? null : new Sentences($key, $title, $these, $says);
    }

    /** @return array{said: Said, tone: ?string, link: ?string} */
    private static function sentence(Said $said, ?string $tone = null, ?string $link = null): array
    {
        return ['said' => $said, 'tone' => $tone, 'link' => $link];
    }

    private static function pieces(BigDecimal|string|int|null $some): Metric
    {
        return $some === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::ok(BigDecimal::of((string) $some)->strippedOfTrailingZeros());
    }

    /**
     * What some counts say of one thing together. Nobody who tells it is no nought, and where only some do it is a part.
     *
     * @param  list<Lying>  $counts
     * @param  Closure(Lying): ?string  $what
     */
    private static function together(array $counts, Closure $what): Metric
    {
        $told = array_filter(array_map($what, $counts), static fn (?string $one): bool => $one !== null);
        $sum = self::pieces(array_reduce($told, static fn (BigDecimal $all, string $one): BigDecimal => $all->plus($one), BigDecimal::zero()));
        $silent = self::say('counts.silent', ['n' => count($counts) - count($told)]);

        return match (true) {
            count($told) === count($counts) => $sum, $told === [] => self::pieces(null), default => $sum->doubted($silent->in('en'), $silent->in('ar')),
        };
    }

    /**
     * What has to be known of the counts before their sums are believed: how old they are, that not all are of one day, and
     * what is counted in a unit nobody knows the size of.
     *
     * @param  list<Lying>  $counts  those that are shown
     * @param  list<Lying>  $all  every one there is
     * @return list<Said>
     */
    private static function ofTheCounts(array $counts, array $all): array
    {
        [$old, $behind, $apart, $newest] = [[], [], [], []];

        foreach ($all as $one) {
            $newest[$one->origin] = max($newest[$one->origin] ?? '', $one->on);
        }

        foreach ($counts as $one) {
            $with = Said::of('enterprise_supply.counts.store', ['store' => $one->storeName, 'source' => $one->originName, 'day' => $one->on]);

            if ($one->isOld()) {
                $old[$one->store] = $with;
            } elseif ($one->on < $newest[$one->origin]) {
                $behind[$one->store] = $with;
            }

            if ($one->isApart()) {
                $apart[$one->article] = self::told($one->name);
            }
        }

        $named = static fn (array $these): array => array_combine(['en', 'ar'], array_map(static fn (string $locale, string $and): string => implode($and, array_map(static fn (Said $one): string => $one->in($locale), array_slice(array_values($these), 0, 5))).(count($these) > 5 ? ' (+'.(count($these) - 5).')' : ''), ['en', 'ar'], [', ', '، ']));

        return array_values(array_filter([
            $old === [] ? null : self::say('lots.old', ['names' => $named($old)]), $behind === [] ? null : self::say('counts.behind', ['names' => $named($behind)]), $apart === [] ? null : self::say('counts.apart', ['n' => count($apart), 'names' => $named($apart)]),
        ]));
    }

    private static function days(int|string|BigDecimal|null $days): Metric
    {
        return $days === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Unit::on(Metric::ok(BigDecimal::of((string) $days)), Unit::DAYS);
    }

    /** @param  list<Metric>  $figures  amounts; without one of them, or in two currencies, there is no sum */
    private static function sum(array $figures, string $currency): Metric
    {
        $sum = Metric::ok(array_reduce($figures, static fn (Money $all, Metric $one): Money => $one->money()?->currency === $all->currency ? $all->plus($one->money()) : $all, Money::zero($currency)));
        $missing = count(array_filter($figures, static fn (Metric $one): bool => $one->money()?->currency !== $currency));

        return match (true) {
            $figures === [] => Metric::unavailable(Unavailable::NO_ACTIVITY),
            $missing === count($figures) => array_find($figures, static fn (Metric $one): bool => ! $one->isAvailable()) ?? Metric::unavailable(Unavailable::MISSING_EXCHANGE_RATE),
            $missing > 0 => $sum->doubted(self::say('sum_without', ['n' => $missing])->in('en'), self::say('sum_without', ['n' => $missing])->in('ar'))->asSureAs(...array_values(array_filter($figures, static fn (Metric $one): bool => $one->isAvailable()))),
            default => $sum->asSureAs(...$figures),
        };
    }

    /** An amount as it is read in a sentence. */
    private static function amount(Metric $figure): string
    {
        $money = $figure->money();

        return $money === null ? (string) $figure->decimal() : $money->rounded()->toDecimalString().' '.$money->currency;
    }

    private static function plain(string|int|BigDecimal $number): string
    {
        return (string) BigDecimal::of((string) $number)->strippedOfTrailingZeros();
    }

    /**
     * With nobody who tells anything of it there is one thing to say, and no empty table.
     *
     * @param  list<Covered>  $coverage
     */
    private static function nothingYet(Ask $ask, string $what, array $coverage): Answer
    {
        return Building::for($ask)->block('ways', self::say('connect.title'), static fn (): Leads => new Leads('ways', self::say('connect.title'), [
            ['key' => 'connect', 'title' => self::say('connect.source'), 'says' => self::say('connect.source_how'), 'link' => '/enterprise/integrations'],
            ['key' => 'file', 'title' => self::say('connect.file'), 'says' => self::say('connect.file_'.$what), 'link' => '/enterprise/integrations/files'],
        ]))->answer($coverage, [self::say('connect.nothing_'.$what)], state: Answer::UNAVAILABLE);
    }
}
