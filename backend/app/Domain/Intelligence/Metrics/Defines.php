<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Metrics;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Intelligence\Aggregation;
use App\Domain\Intelligence\MetricDefinition;
use App\Domain\Intelligence\ValueType;
use Closure;

/** The short way to write the figures over what a source tells: what they have in common is said here once. */
trait Defines
{
    /**
     * An amount, a number of pieces or a count read out of the rows.
     *
     * @param  array{en: string, ar: string}  $name
     * @param  array{en: string, ar: string}  $about  what it is, and what it is not
     * @param  array<string, mixed>  $more  any other part of a `MetricDefinition`
     */
    private static function read(string $id, array $name, array $about, string $source, string $type, string $sql, array $more = []): MetricDefinition
    {
        return new MetricDefinition(...$more + [
            'id' => $id, 'label' => $name['en'], 'labelAr' => $name['ar'], 'description' => $about['en'], 'descriptionAr' => $about['ar'],
            'source' => $source, 'valueType' => $type, 'aggregation' => Aggregation::ADDITIVE, 'permission' => self::PERMISSION, 'expression' => $sql,
            'group' => self::GROUP, 'drilldown' => self::RECORDS,
        ]);
    }

    /**
     * One figure over another, never without both.
     *
     * @param  array{en: string, ar: string}  $name
     * @param  array{en: string, ar: string}  $about
     * @param  array{0: string, 1: string, 2?: int}  $of  numerator, denominator and what the first is multiplied by
     * @param  array<string, mixed>  $more
     */
    private static function ratio(string $id, array $name, array $about, string $source, string $type, array $of, array $more = []): MetricDefinition
    {
        return self::read($id, $name, $about, $source, $type, '', $more + [
            'aggregation' => Aggregation::RATIO, 'ratio' => ['numerator' => $of[0], 'denominator' => $of[1], 'scale' => $of[2] ?? ($type === ValueType::PERCENT ? 100 : 1)],
        ]);
    }

    /**
     * Rows that do not say what the figure is made of: some of them make it an estimate, all of them leave none.
     *
     * @param  string  $what  a key of `enterprise_metrics.untold`: what was not told
     * @param  string  $untold  SQL: how many of the rows it counts do not say
     * @param  string  $of  SQL: how many rows it counts
     * @param  array<string, string>  $besides  more that may be missing, by its key of `untold`: SQL as in `$untold`
     * @param  array<string, string>  $doubts  the same, where the figure stays an estimate though every row is without it
     * @return array{companions: array<string, string>, stateResolver: Closure}
     */
    private static function unlessUntold(string $what, string $untold, string $of, array $besides = [], array $doubts = []): array
    {
        $companions = ['untold' => $untold, 'rows' => $of];

        foreach ([...$besides, ...$doubts] as $other => $sql) {
            $companions["untold_{$other}"] = $sql;
        }

        return ['companions' => $companions, 'stateResolver' => static function (Metric $figure, array $beside) use ($what, $besides, $doubts): Metric {
            $rows = (int) ($beside['rows'] ?? 0);
            $missing = [$what => (int) ($beside['untold'] ?? 0)];

            foreach (array_keys([...$besides, ...$doubts]) as $other) {
                $missing[$other] = (int) ($beside["untold_{$other}"] ?? 0);
            }

            $missing = array_filter($missing);
            $isNone = max([0, ...array_diff_key($missing, $doubts)]) >= $rows;

            // Of nothing at all there is nothing to say, unless what is missing is the whole of it.
            if ($missing === [] || (! $figure->isAvailable() && ! $isNone)) {
                return $figure;
            }

            $said = static fn (string $locale): string => implode(' ', array_map(static fn (string $of): string => (string) __('enterprise_metrics.untold.'.$of, ['n' => $missing[$of], 'of' => $rows], $locale), array_keys($missing)));

            return $isNone ? Metric::missing(Unavailable::NOBODY_RECORDED_IT, $said('en'), $said('ar')) : $figure->doubted($said('en'), $said('ar'), ['untold' => max($missing)] + (isset($missing[$what]) ? ['of_some' => ['n' => $missing[$what], 'of' => $rows]] : []));
        }];
    }

    /**
     * Amounts in which the tax may still be. Added to others without it they are neither with tax nor without, so the sum
     * is an estimate that can only be too high.
     *
     * @param  array{companions: array<string, string>, stateResolver: Closure}  $first  what is asked of them before
     * @param  string  $inside  SQL: in how many it may be
     * @param  string  $of  SQL: how many rows it counts
     * @return array{companions: array<string, string>, stateResolver: Closure}
     */
    private static function unlessTaxIsInside(array $first, string $inside, string $of): array
    {
        return ['companions' => $first['companions'] + ['inside' => $inside, 'sided' => $of], 'stateResolver' => static function (Metric $figure, array $beside) use ($first): Metric {
            $figure = ($first['stateResolver'])($figure, $beside);
            $words = ['n' => (int) ($beside['inside'] ?? 0), 'of' => (int) ($beside['sided'] ?? 0)];

            return $words['n'] === 0 || ! $figure->isAvailable() ? $figure
                : $figure->doubted((string) __('enterprise_metrics.untold.side_of_tax', $words, 'en'), (string) __('enterprise_metrics.untold.side_of_tax', $words, 'ar'), ['tax_not_told' => $words['n']]);
        }];
    }
}
