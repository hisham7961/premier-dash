<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Group;

use App\Domain\Access\CompanyAuthority;
use App\Domain\Access\Permissions;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Strategy\Center\CompaniesInReach;
use App\Domain\Strategy\Center\StrategySwitch;
use App\Domain\Strategy\Contracts\PortfolioFact;
use App\Domain\Strategy\Said;
use App\Domain\Support\PeriodName;
use App\Models\LegalEntity;
use App\Models\User;
use Generator;
use Illuminate\Support\Collection;

/**
 * The companies beside one another as a file: one line for each figure of each company.
 *
 * What the reader of the file did not see on the page is in it as the same sentence, and never as an empty cell.
 */
final class PortfolioFile
{
    /** What the row of the file is known by. */
    public const VIEW = 'strategy_portfolio';

    private const COLUMNS = ['company' => 'text', 'what' => 'text', 'from' => 'text', 'to' => 'text', 'value' => 'text', 'currency' => 'text', 'said' => 'text'];

    /** More companies than these have no room beside one another on a sheet, and stand under one another as in the other formats. */
    private const BESIDE = 6;

    /**
     * On paper one row is a figure and each company has a column, each in its own currency: that is how they are compared. A workbook and
     * a file for a program keep one line for each figure of each company.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @param  list<array<string, mixed>>  $performance  of {@see Performance::over()}
     * @param  list<array<string, mixed>>  $lines  of {@see Portfolio::of()}
     * @param  list<array{company: LegalEntity, why: string}>  $leftOut
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    public static function build(Collection $companies, array $performance, array $lines, array $leftOut, string $locale, bool $onPaper = false): array
    {
        $say = static fn (string $key, array $with = []): string => Said::of('strategy_group.'.$key, $with)->in($locale);
        $names = $companies->mapWithKeys(static fn (LegalEntity $one): array => [(int) $one->id => $one->displayName($locale)])->all();
        $silent = [];

        if ($onPaper = $onPaper && count($names) <= self::BESIDE) {
            // A company that did not answer has a dash in its column, and says why once.
            foreach ($performance as $of) {
                $of['state'] === 'told' || $silent[] = $names[$of['company_id']].': '.$of['said']->in($locale);
            }
        }

        return [
            'title' => $say('file.title'),
            ...($onPaper ? [
                'columns' => ['section', 'figure', ...array_map(static fn (int $id): string => 'company_'.$id, array_keys($names)), 'note'],
                'types' => ['text', 'text', ...array_fill(0, count($names), 'money'), 'text'],
                'headers' => [$say('file.columns.from'), $say('file.columns.what'), ...array_values($names), $say('file.columns.said')],
                'rows' => self::beside($names, $performance, $lines, $locale),
            ] : [
                'columns' => array_keys(self::COLUMNS), 'types' => array_values(self::COLUMNS),
                'headers' => array_map(static fn (string $one): string => $say('file.columns.'.$one), array_keys(self::COLUMNS)),
                'rows' => self::rows($names, $performance, $lines, $locale),
            ]),
            'notes' => [
                ...$silent, $say('nothing_is_added'), $say('not_statutory'),
                ...array_map(static fn (array $one): string => $say('left_out.'.$one['why'], ['company' => $one['company']->displayName($locale)]), $leftOut),
            ],
        ];
    }

    /**
     * What its reader holds of what a line may have rested on, for each of the companies.
     *
     * A count rests on rights nobody wrote beside it, so every right to see something in the center is kept.
     *
     * @param  Collection<int, LegalEntity>  $companies
     * @param  list<string>  $figuresNeed
     * @return array<int, list<string>>
     */
    public static function openedBy(User $reader, Collection $companies, array $figuresNeed): array
    {
        $may = array_values(array_unique([
            Permissions::STRATEGY_VIEW, Permissions::STRATEGY_VIEW_SOURCES, Permissions::STRATEGY_VIEW_FINANCE, Permissions::STRATEGY_VIEW_PORTFOLIO, Permissions::STRATEGY_EXPORT, Permissions::LEGAL_VIEW, ...$figuresNeed,
        ]));

        return $companies->mapWithKeys(static fn (LegalEntity $one): array => [
            (int) $one->id => array_values(array_filter($may, static fn (string $permission): bool => CompanyAuthority::holdsForEntity($reader, $permission, (int) $one->id))),
        ])->all();
    }

    /**
     * Whether the center still opens each of its companies to this reader, with all it was written with.
     *
     * @param  array<array-key, mixed>  $openedBy  of {@see self::openedBy()} as the row kept it
     */
    public static function stillOpensFor(User $reader, array $openedBy): bool
    {
        $ids = array_map(intval(...), array_keys($openedBy));

        if ($ids === [] || count(app(StrategySwitch::class)->among($ids)) !== count($ids)) {
            return false;
        }

        foreach ($openedBy as $id => $needs) {
            if (CompaniesInReach::whyNot($reader, (int) $id) !== null || array_filter((array) $needs, static fn (string $one): bool => ! CompanyAuthority::holdsForEntity($reader, $one, (int) $id)) !== []) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<int, string>  $names */
    private static function rows(array $names, array $performance, array $lines, string $locale): Generator
    {
        foreach ($performance as $of) {
            $row = static fn (string $what, array $days, Metric $metric): array => [
                $names[$of['company_id']], Said::of('strategy_group.figures.'.$what)->in($locale), $days['from'], $days['to'],
                $metric->money()?->toResponseString() ?? $metric->decimal(), $metric->money()?->currency, $metric->isAvailable() ? $metric->basisIn($locale) : $metric->explained()[$locale === 'ar' ? 'ar' : 'en'],
            ];

            if ($of['state'] !== 'told') {
                yield [$names[$of['company_id']], null, null, null, null, null, $of['said']->in($locale)];

                continue;
            }

            foreach ($of['figures'] as $id => $figure) {
                foreach ($figure['figure']->parts === [] ? [['name' => null, 'metric' => $figure['figure']->metric]] : $figure['figure']->parts as $part) {
                    $cells = $row($id, $of['days'], $part['metric']);
                    $cells[0] = $part['name'] === null ? $cells[0] : $cells[0].' ('.$part['name'].')';

                    yield $cells;
                }

                $figure['figure']->parts === [] && yield $row($id, $of['before'], $figure['before']);
            }

            yield $row('net_margin', $of['days'], $of['net_margin']);
        }

        foreach ($lines as $line) {
            foreach ($line['of'] as $of) {
                /** @var PortfolioFact|null $fact */
                $fact = $of['fact'];
                $metric = $fact?->figure?->metric;

                yield [
                    $names[$of['company_id']], $line['title']->in($locale), null, $fact?->asOf === null ? null : substr($fact->asOf, 0, 10),
                    $metric?->money()?->toResponseString() ?? $metric?->decimal() ?? $fact?->value, $metric?->money()?->currency,
                    match (true) {
                        $fact === null => $of['why_none']->in($locale),
                        $metric !== null && ! $metric->isAvailable() => $metric->explained()[$locale === 'ar' ? 'ar' : 'en'],
                        default => $fact->whyNone?->in($locale),
                    },
                ];
            }
        }
    }

    /**
     * The same figures with the companies beside one another: the days, the days before them, then what else is known of each.
     *
     * @param  array<int, string>  $names
     */
    private static function beside(array $names, array $performance, array $lines, string $locale): Generator
    {
        $say = static fn (string $key): string => Said::of('strategy_group.'.$key)->in($locale);
        $told = array_column(array_filter($performance, static fn (array $of): bool => $of['state'] === 'told'), null, 'company_id');
        // The figures of the days first, then those of the days before them, each by the days it is of.
        $tables = [];

        foreach (['days', 'before'] as $when) {
            foreach ($told as $id => $of) {
                $span = PeriodName::between($of[$when]['from'], $of[$when]['to'], $locale);

                foreach ($of['figures'] as $what => $figure) {
                    $parts = $figure['figure']->parts;

                    if ($parts === []) {
                        $tables[$span][$say('figures.'.$what)][$id] = $when === 'days' ? $figure['figure']->metric : $figure['before'];
                    } elseif ($when === 'days') {
                        foreach ($parts as $part) {
                            $tables[$span][$say('figures.'.$what).' ('.$part['name'].')'][$id] = $part['metric'];
                        }
                    }
                }

                $when === 'days' && $tables[$span][$say('figures.net_margin')][$id] = $of['net_margin'];
            }
        }

        foreach ($tables as $span => $rows) {
            foreach ($rows as $name => $of) {
                yield [$span, $name, ...array_map(static fn (int $id): string => isset($of[$id]) ? self::written($of[$id], $locale).($name === $say('figures.net_margin') && $of[$id]->isAvailable() ? '%' : '') : '—', array_keys($names)),
                    implode(' ', array_unique(array_filter(array_map(static fn (Metric $one): ?string => $one->isAvailable() ? $one->basisIn($locale) : null, $of))))];
            }
        }

        foreach ($lines as $line) {
            $of = array_column($line['of'], null, 'company_id');
            $days = array_map(static fn (array $one): ?string => $one['fact']?->asOf === null ? null : substr($one['fact']->asOf, 0, 10), $of);
            $isOfOneDay = count(array_unique(array_filter($days))) < 2;

            yield [
                $say('file.known'),
                $line['title']->in($locale).($isOfOneDay && array_filter($days) !== [] ? ' ('.PeriodName::day(array_values(array_filter($days))[0], $locale).')' : ''),
                ...array_map(static function (int $id) use ($of, $locale): string {
                    /** @var PortfolioFact|null $fact */
                    $fact = $of[$id]['fact'] ?? null;

                    return match (true) {
                        $fact === null => isset($of[$id]) ? (string) $of[$id]['why_none']?->in($locale) : '—',
                        $fact->figure?->metric !== null => self::written($fact->figure->metric, $locale),
                        default => (string) ($fact->value ?? $fact->whyNone?->in($locale)),
                    };
                }, array_keys($names)),
                $isOfOneDay ? '' : implode($locale === 'ar' ? '، ' : ', ', array_map(static fn (int $id, string $day): string => $names[$id].': '.PeriodName::day($day, $locale), array_keys(array_filter($days)), array_filter($days))),
            ];
        }
    }

    /** A figure in the currency it is in, or why there is none. */
    private static function written(Metric $metric, string $locale): string
    {
        return $metric->isAvailable()
            ? trim(($metric->money()?->toResponseString() ?? $metric->decimal()).' '.$metric->money()?->currency)
            : $metric->explained()[$locale === 'ar' ? 'ar' : 'en'];
    }
}
