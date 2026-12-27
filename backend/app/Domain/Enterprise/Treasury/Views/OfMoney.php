<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Treasury\Holding;
use App\Domain\Enterprise\Treasury\Holdings;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Block;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Figures;
use App\Domain\Enterprise\Views\Blocks\Sentences;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Blocks\Tile;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Intelligence\DimensionRegistry;
use App\Domain\Intelligence\Liquidity\Ageing;
use App\Domain\Intelligence\Liquidity\Liquidity;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Domain\Support\Figures as InFigures;
use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;

/** What the views about money have in common: whose it is, the figures of the registry for one company, and how far the sources go. */
trait OfMoney
{
    /** So many days without a newer word, and what a source says is of another time. */
    private const FRESH_DAYS = Liquidity::FRESH_DAYS;

    /** @param  array<string, string|int|array{en: string, ar: string}|Said>  $with */
    private static function say(string $what, array $with = []): Said
    {
        return Said::of('enterprise_treasury.'.$what, $with);
    }

    private static function named(string $what): Said
    {
        return Said::of('enterprise_treasury.as_told', ['what' => $what]);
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
        return Said::of('enterprise_treasury.as_told', ['what' => ['en' => $company->displayName('en'), 'ar' => $company->displayName('ar')]]);
    }

    private static function currency(Ask $ask, LegalEntity $company): string
    {
        return $ask->currency ?? FigureNow::currencyOf($company);
    }

    /**
     * Figures of one company, each with the rights it rests on asked of the reader.
     *
     * @param  non-empty-list<string>  $ids
     * @return array<string, Metric>
     */
    private static function figures(Ask $ask, LegalEntity $company, array $ids, ?DateRange $days = null): array
    {
        $needs = array_combine($ids, array_map(static fn (string $id): ?string => array_find(MetricRegistry::get($id)->needs(), static fn (string $one): bool => ! $ask->has($one)), $ids));
        $open = array_keys(array_filter($needs, static fn (?string $one): bool => $one === null));
        $days ??= $ask->days;
        $told = $open === [] ? [] : app(FigureNow::class)->of((int) $company->id, $open, $days->startDate(), $days->endDate(), self::currency($ask, $company));

        return [...array_map(static fn (?string $needed): Metric => $needed === null ? Metric::unavailable(Unavailable::DATA_NOT_AVAILABLE) : Metric::missing(Unavailable::NOT_PERMITTED, ...MissingPermission::said($needed, $ask->reader)), $needs), ...$told];
    }

    /**
     * The same figures by a dimension: the payer, the carrier, the way of paying. Only where the reader holds all of them.
     *
     * @param  non-empty-list<string>  $ids
     */
    private static function by(Ask $ask, LegalEntity $company, array $ids, string $dimension, int $most = 50): QueryResult
    {
        return app(FigureNow::class)->run((int) $company->id, ['metrics' => $ids, 'dimensions' => [$dimension], 'limit' => $most, 'totals' => false], $ask->days->startDate(), $ask->days->endDate(), self::currency($ask, $company));
    }

    /**
     * One company has tiles. Several stand beside each other and are never added up here: their currencies and payers are their own.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  non-empty-list<string>  $ids
     * @param  list<string>  $good  those of which more is better
     */
    private static function glance(Ask $ask, array $companies, array $ids, string $view, array $good = []): Figures|Table
    {
        if ($ask->isAboutOne()) {
            $company = $companies[array_key_first($companies)];
            $figures = self::figures($ask, $company, $ids);
            $before = $ask->against === null ? [] : self::figures($ask, $company, $ids, $ask->against);

            return new Figures('at_a_glance', self::say('blocks.at_a_glance'), array_map(static fn (string $one): Tile => new Tile($one, self::say('tiles.'.$one), $figures[$one], $before[$one] ?? null, isMoreBetter: in_array($one, $good, true) ? true : null, says: self::say('tiles.'.$one.'_says')), $ids));
        }

        return new Table('at_a_glance', self::say('blocks.at_a_glance'), [self::column('company', isMain: true), ...array_map(static fn (string $one): Column => new Column($one, self::say('tiles.'.$one), Column::FIGURE), $ids)],
            array_values(array_map(static fn (int $id, LegalEntity $one): array => self::row('company-'.$id, ['company' => self::whose($one), ...self::figures($ask, $one, $ids)], self::view($view, $id)), array_keys($companies), $companies)), all: count($companies));
    }

    /**
     * Figures of one company by payer, carrier or way, those the reader may see. Several companies are asked one by one: each has its own payers.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  non-empty-list<string>  $ids
     */
    private static function divided(Ask $ask, array $companies, string $key, array $ids, string $dimension): ?Table
    {
        $ids = array_values(array_filter($ids, static fn (string $id): bool => array_all(MetricRegistry::get($id)->needs(), $ask->has(...))));
        $rows = $ask->isAboutOne() && $ids !== [] ? self::by($ask, $companies[array_key_first($companies)], $ids, $dimension)->rows : [];
        // Of a reason nobody gave there is a line only where something is without one.
        $rows = array_values(array_filter($rows, static fn (ResultRow $one): bool => ($one->keys[$dimension] ?? null) !== null || array_any($one->metrics, static fn (Metric $told): bool => $told->isAvailable() && bccomp((string) $told->decimal(), '0', 6) !== 0)));

        $words = $rows === [] ? [] : (DimensionRegistry::get($dimension)->valueLabels);

        return $rows === [] ? null : new Table($key, self::say('blocks.'.$key), [self::column($key, isMain: true), ...array_map(static fn (string $one): Column => new Column($one, self::say('tiles.'.$one), Column::FIGURE), $ids)],
            array_map(static fn (ResultRow $one): array => self::row($key.'-'.($one->keys[$dimension] ?? 'none'), [$key => ($one->keys[$dimension] ?? null) === null ? self::say('not_told') : Said::of('enterprise_treasury.as_told', ['what' => $words[(string) $one->keys[$dimension]] ?? str_replace('_', ' ', (string) $one->labels[$dimension])]), ...array_intersect_key($one->metrics, array_flip($ids))]), $rows),
            all: count($rows), says: self::say('divided.'.$key));
    }

    /**
     * What is open by how late it is, one line for each company and currency, because they do not add up.
     *
     * @param  array<int, list<array{amount: Money, due: ?string}>>  $open  by company
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, string>  $today
     */
    private static function byAge(array $open, array $companies, array $today, Said $says, ?Said $title = null): ?Table
    {
        $rows = [];

        foreach ($open as $company => $some) {
            foreach (Ageing::of($some, $today[$company]) as $currency => $parts) {
                $rows[] = self::row("ageing-{$company}-{$currency}", ['currency' => $currency] + (count($companies) === 1 ? [] : ['company' => self::whose($companies[$company])])
                    + array_combine(Ageing::PARTS, array_map(static fn (string $part): Metric => $parts[$part]['amount'] ?? Metric::ok(Money::zero($currency)), Ageing::PARTS)),
                    tone: isset($parts[Ageing::MONTH]) || isset($parts[Ageing::LONGER]) ? Block::WATCH : null);
            }
        }

        return $rows === [] ? null : new Table('ageing', $title ?? self::say('blocks.ageing'), [
            ...count($companies) === 1 ? [] : [self::column('company', isMain: true)], self::column('currency', isMain: count($companies) === 1), ...array_map(static fn (string $one): Column => new Column($one, self::say('ageing.'.$one), Column::FIGURE), Ageing::PARTS),
        ], $rows, all: count($rows), says: $says);
    }

    private static function money(mixed $amount, ?string $currency): Metric
    {
        return $amount === null || $currency === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(Money::fromDatabase($amount, trim($currency)));
    }

    /**
     * How far each source tells of these datasets, and who has none.
     *
     * @param  non-empty-list<string>  $datasets  the first is the one the page cannot do without
     * @param  array<int, object>  $leftOut  as `leftOut` gives them: accounts at banks something of which is not counted
     * @return list<Covered>
     */
    private static function coverage(Ask $ask, array $datasets, array $leftOut = []): array
    {
        $lines = [];
        $today = now()->subDays(self::FRESH_DAYS)->toDateString();

        foreach ($datasets as $at => $dataset) {
            $reach = array_filter(app(SaysHowFarItIsRead::class)->of($ask->companies, $dataset), static fn (Reach $one): bool => in_array($one->company, $ask->companies, true));

            foreach ($reach as $one) {
                $why = in_array($dataset, ['balances', 'movements'], true) ? ($leftOut[$one->source]->left_out ?? null) : null;
                $state = match (true) {
                    $one->isNothingYet() => Covered::UNAVAILABLE,
                    $why !== null => Covered::PARTIAL,
                    $one->to < $today => Covered::STALE,
                    default => Covered::COMPLETE,
                };
                $lines[] = new Covered($one->company, $dataset, $one->source, self::named($one->name), $state, $one->isNothingYet() ? null : $one->from, $one->isNothingYet() ? null : $one->to,
                    why: match ($state) {
                        Covered::COMPLETE => null,
                        Covered::PARTIAL => self::say('coverage.'.$why),
                        default => self::say('coverage.'.($state === Covered::STALE ? 'old' : 'never')),
                    });
            }

            $silent = $at === 0 && array_diff($ask->companies, array_column($reach, 'company')) !== [] ? array_diff_key(self::companies($ask), array_column($reach, null, 'company')) : [];

            foreach ($silent as $id => $company) {
                $lines[] = new Covered($id, $dataset, null, self::whose($company), Covered::UNAVAILABLE, why: self::say('coverage.none.'.$dataset));
            }
        }

        return $lines;
    }

    /**
     * The accounts at banks of which something is not counted, with why, for a reader who may know of them.
     *
     * @return array<int, object>
     */
    private static function leftOut(Ask $ask, Holdings $holdings): array
    {
        return $ask->has(P::FINANCE_VIEW_BANK_BALANCES) ? array_filter($holdings->everyBank($ask->companies), static fn (object $one): bool => $one->left_out !== null) : [];
    }

    /**
     * Who is not counted and why, with the way to where it is decided who speaks.
     *
     * @param  array<int, LegalEntity>  $companies
     * @param  array<int, object>  $leftOut
     */
    private static function whoIsLeftOut(Ask $ask, array $companies, array $leftOut): ?Sentences
    {
        return $leftOut === [] ? null : new Sentences('left_out', self::say('blocks.left_out'), array_values(array_map(static fn (object $one): array => [
            'said' => self::say('left_out.'.$one->left_out, ['account' => (string) $one->name, 'company' => self::whose($companies[(int) $one->legal_entity_id])]), 'tone' => $one->left_out === Holding::DECIDED ? null : Block::WATCH,
            'link' => $ask->has(P::ENTERPRISE_VIEW_TRUST) ? '/enterprise/authority?entity='.(int) $one->legal_entity_id : null,
        ], $leftOut)));
    }

    /**
     * A table of which one page is shown.
     *
     * @param  list<Column|null>  $columns
     * @param  list<array<string, mixed>>  $rows  all of them
     */
    private static function table(Ask $ask, string $key, array $columns, array $rows, ?Said $says = null): Table
    {
        $all = count($rows);

        return new Table($key, self::say('blocks.'.$key), array_values(array_filter($columns)), array_slice($rows, ($ask->page - 1) * $ask->size, $ask->size), $ask->page, max(1, (int) ceil($all / $ask->size)), $all, says: $says);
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

    private static function caseOf(int $case, int $company): string
    {
        return '/enterprise/cases/'.$case.'?entity='.$company;
    }

    /** The page of a payment, a payout, a movement or a parcel with what follows from it. */
    private static function wayOf(string $kind, int $source, string $key, int $company): string
    {
        return '/enterprise/money/'.$kind.'/'.rawurlencode('source:'.$source).'/'.rawurlencode($key).'?entity='.$company;
    }

    private static function view(string $key, int $company): string
    {
        return '/enterprise/treasury?view=treasury.'.$key.'&entity='.$company;
    }

    /** @return array{en: string, ar: string} an amount as it stands in a sentence */
    private static function inWords(Metric|Money $amount): array
    {
        $money = $amount instanceof Money ? $amount : $amount->money();
        $said = $money === null ? '' : (string) InFigures::money($money->amount, $money->currency);

        return ['en' => $said, 'ar' => $said];
    }
}
