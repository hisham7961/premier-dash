<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

/**
 * What came of asking the cases of the evaluation, told by the kind of question. How many were asked stands beside
 * how many were right, and what was not tried is no part of either.
 */
final class EvaluationReport
{
    public const RIGHT = 'right';

    public const WRONG = 'wrong';

    /** It was asked and there is no answer to judge. */
    public const FAILED = 'failed';

    public const NOT_TRIED = 'not_tried';

    /**
     * @param  list<array<string, mixed>>  $cases
     * @param  array<string, array{state: string, why?: ?string, ms?: ?int, cost_micros?: ?int}>  $came  by the id of the case. One that is missing was not tried
     * @return array<string, mixed>
     */
    public static function of(array $cases, array $came): array
    {
        $kinds = [];
        [$took, $cost, $isCostKnown, $failures, $notTried] = [[], 0, true, [], []];

        foreach ($cases as $case) {
            $one = $came[$case['id']] ?? ['state' => self::NOT_TRIED];
            $kind = (string) ($case['kind'] ?? $case['category'] ?? 'other');
            $kinds[$kind] ??= ['kind' => $kind, 'cases' => 0, 'own' => 0, self::RIGHT => 0, self::WRONG => 0, self::FAILED => 0, self::NOT_TRIED => 0];
            $kinds[$kind]['cases']++;
            $kinds[$kind]['own'] += isset($case['same_as']) ? 0 : 1;
            $kinds[$kind][$one['state']]++;

            if ($one['state'] === self::NOT_TRIED) {
                $notTried[] = $case['id'];

                continue;
            }

            if ($one['state'] !== self::RIGHT) {
                $failures[] = ['id' => $case['id'], 'kind' => $kind, 'state' => $one['state'], 'why' => $one['why'] ?? null];
            }

            isset($one['ms']) && $took[] = $one['ms'];
            $isCostKnown = $isCostKnown && isset($one['cost_micros']);
            $cost += $one['cost_micros'] ?? 0;
        }

        sort($took);
        $of = static fn (string $state): int => array_sum(array_column($kinds, $state));
        $judged = $of(self::RIGHT) + $of(self::WRONG);
        $tried = count($cases) - count($notTried);

        return [
            'cases' => count($cases), 'own' => BenchmarkCorpus::own($cases), 'tried' => $tried,
            self::RIGHT => $of(self::RIGHT), self::WRONG => $of(self::WRONG), self::FAILED => $of(self::FAILED),
            // Of those that gave an answer. Where none did there is no share, and nought would say that all were wrong.
            'share_right' => $judged === 0 ? null : round($of(self::RIGHT) / $judged, 3),
            'kinds' => array_values($kinds),
            'milliseconds' => $took === [] ? null : ['median' => $took[intdiv(count($took), 2)], 'longest' => $took[count($took) - 1]],
            'cost_usd' => $tried === 0 || ! $isCostKnown ? null : number_format($cost / 1_000_000, 6, '.', ''),
            'failures' => $failures, 'not_tried' => $notTried,
        ];
    }
}
