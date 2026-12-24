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

    /**
     * @param  Collection<int, LegalEntity>  $companies
     * @param  list<array<string, mixed>>  $performance  of {@see Performance::over()}
     * @param  list<array<string, mixed>>  $lines  of {@see Portfolio::of()}
     * @param  list<array{company: LegalEntity, why: string}>  $leftOut
     * @return array{title: string, columns: list<string>, types: list<string>, headers: list<string>, rows: Generator, notes: list<string>}
     */
    public static function build(Collection $companies, array $performance, array $lines, array $leftOut, string $locale): array
    {
        $say = static fn (string $key, array $with = []): string => Said::of('strategy_group.'.$key, $with)->in($locale);

        return [
            'title' => $say('file.title'),
            'columns' => array_keys(self::COLUMNS), 'types' => array_values(self::COLUMNS),
            'headers' => array_map(static fn (string $one): string => $say('file.columns.'.$one), array_keys(self::COLUMNS)),
            'rows' => self::rows($companies->mapWithKeys(static fn (LegalEntity $one): array => [(int) $one->id => $one->displayName($locale)])->all(), $performance, $lines, $locale),
            'notes' => [
                $say('nothing_is_added'), $say('not_statutory'),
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
}
