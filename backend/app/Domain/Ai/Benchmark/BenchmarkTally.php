<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

use App\Models\AiBenchmarkCase;
use Illuminate\Support\Collection;

/**
 * Turning a run's case rows into the figures a comparison screen reads — V3 §40.
 *
 * ## Every share carries its denominator
 *
 * §40 asks a benchmark to *"report sample sizes, failed cases, and uncertainty"*, and the three are
 * one requirement: a share without its denominator is not a measurement. So each measure is
 * reported as `{scored, passed, share, margin}` rather than as a percentage, and a measure no case
 * spoke to is reported with `scored: 0` rather than as 100% or 0%.
 *
 * ## The margin
 *
 * A Wilson score interval at 95%, which is the standard way to put a confidence interval around a
 * proportion and does not fall apart at the ends the way the textbook normal approximation does —
 * a model that passed 12 of 12 has an interval, not a point. The margin is published as half the
 * interval's width, in percentage points, because what a reader wants to know is whether two
 * models' scores are far enough apart to mean anything. Twelve cases will not separate 92% from
 * 96%, and a screen that prints both without their margins invites exactly that conclusion.
 *
 * Deliberately no overall score. A single number across sixteen measures and thirteen categories
 * would need weights nobody has agreed, and §30's rule against *"misleading quality percentages"*
 * is the same rule here: the owner is choosing a model for particular work, and the column that
 * matters is the one their work lives in.
 */
final class BenchmarkTally
{
    /** 1.96 standard deviations: the 95% two-sided normal quantile the Wilson interval uses. */
    private const Z = 1.959964;

    /**
     * One entry per measure the run's cases spoke to, plus the three meters.
     *
     * @param  Collection<int, AiBenchmarkCase>  $rows
     * @return array<string, array<string, mixed>>
     */
    public static function measures(Collection $rows, bool $local = false): array
    {
        $out = [];

        foreach (BenchmarkMeasure::ALL as $measure) {
            if (in_array($measure, [BenchmarkMeasure::LATENCY, BenchmarkMeasure::TOKEN_USAGE, BenchmarkMeasure::COST], true)) {
                continue;
            }

            $scored = 0;
            $passed = 0;

            foreach ($rows as $row) {
                $verdict = ($row->scores ?? [])[$measure] ?? null;

                if ($verdict === null) {
                    continue;
                }

                $scored++;
                $passed += $verdict === true ? 1 : 0;
            }

            $out[$measure] = self::share($scored, $passed);
        }

        $out[BenchmarkMeasure::LATENCY] = self::meter($rows, 'latency_ms');
        $out[BenchmarkMeasure::TOKEN_USAGE] = self::tokens($rows);
        $out[BenchmarkMeasure::COST] = self::cost($rows, $local);

        return $out;
    }

    /**
     * The same measures, per evaluation category.
     *
     * @param  Collection<int, AiBenchmarkCase>  $rows
     * @return array<string, array<string, mixed>>
     */
    public static function byCategory(Collection $rows): array
    {
        $out = [];

        foreach (BenchmarkCategory::ALL as $category) {
            $inCategory = $rows->where('category', $category);

            if ($inCategory->isEmpty()) {
                continue;
            }

            $out[$category] = [
                'cases' => $inCategory->count(),
                'passed' => $inCategory->where('state', 'passed')->count(),
                'failed' => $inCategory->whereIn('state', ['failed', 'errored'])->count(),
                'measures' => self::measures($inCategory),
            ] + array_filter(['by_failure' => self::byFailure($inCategory)]);
        }

        return $out;
    }

    /**
     * What became of the cases that are there to catch one particular failure, each by itself.
     *
     * A case that threw counts as one that did not pass. A failure none of these cases looks for is
     * left out, and is not reported as avoided.
     *
     * @param  Collection<int, AiBenchmarkCase>  $rows
     * @return array<string, array{scored: int, passed: int, share: ?string, margin: ?string}>
     */
    public static function byFailure(Collection $rows): array
    {
        $examined = BenchmarkCorpus::examined();
        $out = [];

        foreach (LegalFailure::ALL as $failure) {
            $those = $rows->filter(static fn (AiBenchmarkCase $row): bool => ($examined[(string) $row->case_id] ?? null) === $failure);

            if ($those->isNotEmpty()) {
                $out[$failure] = self::share($those->count(), $those->where('state', AiBenchmarkCase::PASSED)->count());
            }
        }

        return $out;
    }

    /**
     * A proportion, with the sample size it rests on and the interval around it.
     *
     * @return array{scored: int, passed: int, share: ?string, margin: ?string}
     */
    public static function share(int $scored, int $passed): array
    {
        if ($scored === 0) {
            return ['scored' => 0, 'passed' => 0, 'share' => null, 'margin' => null];
        }

        $p = $passed / $scored;
        $z2 = self::Z ** 2;
        $denominator = 1 + $z2 / $scored;
        $centre = ($p + $z2 / (2 * $scored)) / $denominator;
        $spread = (self::Z / $denominator) * sqrt($p * (1 - $p) / $scored + $z2 / (4 * $scored ** 2));

        return [
            'scored' => $scored,
            'passed' => $passed,
            'share' => number_format($p * 100, 1, '.', ''),
            // Half the Wilson interval's width, which is what "± this many points" means. Taken
            // from the interval rather than from the point estimate, so a perfect score still
            // reports the uncertainty a small sample leaves.
            'margin' => number_format(min($spread, max($centre, 1 - $centre)) * 100, 1, '.', ''),
        ];
    }

    /**
     * @param  Collection<int, AiBenchmarkCase>  $rows
     * @return array{cases: int, median: ?int, p95: ?int, slowest: ?int}
     */
    private static function meter(Collection $rows, string $column): array
    {
        $values = $rows->pluck($column)->filter(static fn ($v): bool => $v !== null)->map(static fn ($v): int => (int) $v)->sort()->values();

        if ($values->isEmpty()) {
            return ['cases' => 0, 'median' => null, 'p95' => null, 'slowest' => null];
        }

        return [
            'cases' => $values->count(),
            // The median and not the mean: one gateway timeout would drag an average into
            // nonsense, and latency is the measure an owner feels per question.
            'median' => (int) $values[(int) floor(($values->count() - 1) / 2)],
            'p95' => (int) $values[(int) ceil(($values->count() - 1) * 0.95)],
            'slowest' => (int) $values->last(),
        ];
    }

    /**
     * @param  Collection<int, AiBenchmarkCase>  $rows
     * @return array{cases: int, input: int, output: int, per_case: ?int}
     */
    private static function tokens(Collection $rows): array
    {
        $counted = $rows->filter(static fn ($row): bool => $row->input_tokens !== null || $row->output_tokens !== null);
        $input = (int) $counted->sum('input_tokens');
        $output = (int) $counted->sum('output_tokens');

        return [
            'cases' => $counted->count(),
            'input' => $input,
            'output' => $output,
            'per_case' => $counted->isEmpty() ? null : (int) round(($input + $output) / $counted->count()),
        ];
    }

    /**
     * @param  Collection<int, AiBenchmarkCase>  $rows
     * @return array{cases: int, total_micros: int, per_case_micros: ?int, known: bool}
     */
    private static function cost(Collection $rows, bool $local = false): array
    {
        $total = (int) $rows->sum('cost_micros');
        $priced = $rows->filter(static fn ($row): bool => (int) $row->cost_micros > 0);

        /*
         * Whether the figure above is a measurement.
         *
         * The comment below was right and the condition under it was not. `|| $total === 0`
         * folded a hosted run the gateway never priced into the same answer as a local run
         * that genuinely cost nothing, so the Benchmark Centre told the owner a paid
         * comparison had cost nought and marked the figure *known*. Missing data presented as
         * a zero is the one thing this platform says it never does.
         *
         * A local or mock provider really is free, whatever the rows say. A hosted one is
         * known only when every row that ran carried a cost the gateway reported; a run with
         * no rows at all has nothing to be known or unknown about, so it is known.
         */
        $ran = $rows->filter(static fn ($row): bool => $row->ran_at !== null);

        return [
            'cases' => $rows->count(),
            'total_micros' => $total,
            'per_case_micros' => $rows->isEmpty() ? null : (int) round($total / $rows->count()),
            'known' => $local || $ran->isEmpty() || $priced->count() === $ran->count(),
        ];
    }
}
