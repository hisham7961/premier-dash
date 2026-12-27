<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury\Views;

use App\Domain\Access\MissingPermission;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Enterprise\Trust\FigureNow;
use App\Domain\Enterprise\Views\Ask;
use App\Domain\Enterprise\Views\Blocks\Column;
use App\Domain\Enterprise\Views\Blocks\Table;
use App\Domain\Enterprise\Views\Covered;
use App\Domain\Intelligence\MetricRegistry;
use App\Domain\Intelligence\QueryResult;
use App\Domain\Intelligence\Told\Reach;
use App\Domain\Intelligence\Told\SaysHowFarItIsRead;
use App\Domain\Money\Money;
use App\Domain\Strategy\Said;
use App\Domain\Support\Figures as InFigures;
use App\Models\LegalEntity;

/** What the views about money have in common: whose it is, the figures of the registry for one company, and how far the sources go. */
trait OfMoney
{
    /** So many days without a newer word, and what a source says is of another time. */
    private const FRESH_DAYS = 3;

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
        $found = LegalEntity::query()->whereKey($ask->companies)->get()->keyBy('id');

        return array_filter(array_combine($ask->companies, array_map(static fn (int $one): ?LegalEntity => $found->get($one), $ask->companies)));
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
        return app(FigureNow::class)->run((int) $company->id, ['metrics' => $ids, 'dimensions' => [$dimension], 'limit' => $most], $ask->days->startDate(), $ask->days->endDate(), self::currency($ask, $company));
    }

    private static function money(mixed $amount, ?string $currency): Metric
    {
        return $amount === null || $currency === null ? Metric::unavailable(Unavailable::NO_SOURCE_TELLS_IT) : Metric::ok(Money::fromDatabase($amount, trim($currency)));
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
        $names = self::companies($ask);
        $today = now()->subDays(self::FRESH_DAYS)->toDateString();

        foreach ($datasets as $at => $dataset) {
            $reach = array_filter(app(SaysHowFarItIsRead::class)->of($ask->companies, $dataset), static fn (Reach $one): bool => in_array($one->company, $ask->companies, true));

            foreach ($reach as $one) {
                $state = match (true) {
                    $one->isNothingYet() => Covered::UNAVAILABLE,
                    $one->to < $today => Covered::STALE,
                    default => Covered::COMPLETE,
                };
                $lines[] = new Covered($one->company, $dataset, $one->source, self::named($one->name), $state, $one->isNothingYet() ? null : $one->from, $one->isNothingYet() ? null : $one->to,
                    why: $state === Covered::COMPLETE ? null : self::say('coverage.'.($state === Covered::STALE ? 'old' : 'never')));
            }

            foreach ($at === 0 ? array_diff_key($names, array_column($reach, null, 'company')) : [] as $id => $company) {
                $lines[] = new Covered($id, $dataset, null, self::whose($company), Covered::UNAVAILABLE, why: self::say('coverage.none.'.$dataset));
            }
        }

        return $lines;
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
