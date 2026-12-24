<?php

declare(strict_types=1);

namespace App\Domain\Ai\Benchmark;

/**
 * What came of asking the cases of the evaluation, told by the kind of question. How many were asked stands beside
 * how many passed, and what was not tried is no part of either.
 */
final class EvaluationReport
{
    public const RIGHT = 'right';

    public const WRONG = 'wrong';

    /** Of an answer nobody worked out beforehand: it stood up to what the program can see for itself, or it did not. */
    public const HELD_UP = 'held_up';

    public const FELL_SHORT = 'fell_short';

    /** It was asked and there is no answer to judge. */
    public const FAILED = 'failed';

    public const NOT_TRIED = 'not_tried';

    /**
     * @param  list<array<string, mixed>>  $cases
     * @param  array<string, array{state: string, why?: ?string, ms?: ?int, cost_micros?: ?int}>  $came  by the id of the case. One that is missing was not tried
     * @param  array{0: string, 1: string}  $words  what an answer is called that passed, and one that did not. Right and wrong are said only of one held against an answer worked out by hand
     * @return array<string, mixed>
     */
    public static function of(array $cases, array $came, array $words = [self::RIGHT, self::WRONG]): array
    {
        [$passed, $not] = $words;
        $kinds = [];
        [$took, $cost, $isCostKnown, $failures, $notTried] = [[], 0, true, [], []];

        foreach ($cases as $case) {
            $one = $came[$case['id']] ?? ['state' => self::NOT_TRIED];
            $kind = (string) ($case['kind'] ?? $case['category'] ?? 'other');
            $kinds[$kind] ??= ['kind' => $kind, 'cases' => 0, 'own' => 0, $passed => 0, $not => 0, self::FAILED => 0, self::NOT_TRIED => 0];
            $kinds[$kind]['cases']++;
            $kinds[$kind]['own'] += isset($case['same_as']) ? 0 : 1;
            $kinds[$kind][$one['state']]++;

            if ($one['state'] === self::NOT_TRIED) {
                $notTried[] = $case['id'];

                continue;
            }

            if ($one['state'] !== $passed) {
                $failures[] = ['id' => $case['id'], 'kind' => $kind, 'state' => $one['state'], 'why' => $one['why'] ?? null];
            }

            isset($one['ms']) && $took[] = $one['ms'];
            $isCostKnown = $isCostKnown && isset($one['cost_micros']);
            $cost += $one['cost_micros'] ?? 0;
        }

        sort($took);
        $of = static fn (string $state): int => array_sum(array_column($kinds, $state));
        $judged = $of($passed) + $of($not);
        $tried = count($cases) - count($notTried);

        return [
            'cases' => count($cases), 'own' => BenchmarkCorpus::own($cases), 'tried' => $tried,
            $passed => $of($passed), $not => $of($not), self::FAILED => $of(self::FAILED),
            // Of those that gave an answer. Where none did there is no share, and nought would say that none passed.
            'share_'.$passed => $judged === 0 ? null : round($of($passed) / $judged, 3),
            'kinds' => array_values($kinds),
            'milliseconds' => $took === [] ? null : ['median' => $took[intdiv(count($took), 2)], 'longest' => $took[count($took) - 1]],
            'cost_usd' => $tried === 0 || ! $isCostKnown ? null : number_format($cost / 1_000_000, 6, '.', ''),
            'failures' => $failures, 'not_tried' => $notTried,
        ];
    }
}
