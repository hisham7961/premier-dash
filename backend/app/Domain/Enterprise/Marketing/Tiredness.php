<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Intelligence\ResultRow;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;

/** Which advertisements people have seen too often, by the earlier and the later half of the days asked about. */
final readonly class Tiredness
{
    /** Fewer than this and there are no two halves to compare. */
    public const LEAST = 28;

    private const MOST = 200;

    private const FIGURES = ['ad_impressions', 'ad_frequency', 'ad_click_rate', 'ad_cost_per_claimed_order', 'ad_spend'];

    public function __construct(private AdAccounts $accounts) {}

    /** The same figures in the money the accounts were charged in, where that is one: whether people tire does not hang on a rate of exchange. */
    public function asPaid(AdFigures $figures): AdFigures
    {
        $paid = array_values(array_unique(array_filter(array_column($this->accounts->of($figures->companies()), 'currency'))));

        return count($paid) === 1 ? $figures->in($paid[0]) : $figures;
    }

    /**
     * @param  array<string, list<scalar>>  $filters
     * @return array{from: string, middle: string, to: string, rows: list<array{key: string, name: string, days: int, spent: Metric, earlier: array<string, Metric>, later: array<string, Metric>, state: string, signs: list<string>, unknown: list<string>, moved: array<string, ?BigDecimal>}>, else: array{found: list<array{kind: string, said: Said}>, unseen: list<Said>}}|null
     */
    public function in(AdFigures $figures, array $filters = [], string $by = 'advertisement'): ?array
    {
        $finals = array_filter(array_column($this->accounts->of($figures->companies()), 'final'));

        if ($finals === []) {
            return null;
        }

        $to = min(max($finals), $figures->days()->endDate());
        $last = $figures->days()->end->min($to);
        $many = max(self::LEAST, min($figures->days()->days(), 84));
        // Two halves of whole weeks each, so that neither has a weekend more.
        $half = intdiv($many, 14) * 7;
        [$from, $middle] = [$last->subDays(2 * $half - 1)->toDateString(), $last->subDays($half - 1)->toDateString()];
        $end = $last->toDateString();
        $earlier = $this->half($figures->during($from, $last->subDays($half)->toDateString()), $by, $filters);
        $later = $this->half($figures->during($middle, $end), $by, $filters);
        $else = null;
        // An advertisement that ran in one half only cannot be compared with itself.
        $rows = [];

        foreach ($later as $key => $row) {
            if ($key === '' || ! isset($earlier[$key])) {
                continue;
            }

            // The halves share no day, so what is counted in days may be added up here.
            [$days, $spent] = [array_sum(array_map(static fn (ResultRow $one): int => (int) ($one->metrics['ad_days_shown']->decimal() ?? 0), [$earlier[$key], $row])), Pooled::sum([$earlier[$key]->metrics['ad_spend'], $row->metrics['ad_spend']])];
            $its = Fatigue::of($earlier[$key]->metrics, $row->metrics, $days, false);

            // What else went on is only looked for where there is something to explain.
            if ($its['state'] === Fatigue::TIRES) {
                $else ??= WhatElse::between($figures->companies(), [$from, $last->subDays($half)->toDateString()], [$middle, $end]);
                $its = Fatigue::of($earlier[$key]->metrics, $row->metrics, $days, $else['found'] !== []);
            }

            $rows[] = ['key' => (string) $key, 'name' => (string) $row->labels[$by], 'days' => $days, 'spent' => $spent, 'earlier' => $earlier[$key]->metrics, 'later' => $row->metrics, ...$its];
        }

        // The heaviest first.
        usort($rows, static fn (array $one, array $other): int => BigDecimal::of((string) ($other['spent']->decimal() ?? '0'))->compareTo((string) ($one['spent']->decimal() ?? '0')));

        return ['from' => $from, 'middle' => $middle, 'to' => $end, 'rows' => array_slice($rows, 0, self::MOST), 'else' => $else ?? ['found' => [], 'unseen' => []]];
    }

    /**
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, ResultRow>
     */
    private function half(AdFigures $figures, string $by, array $filters): array
    {
        $found = [];

        foreach ($figures->rows([...self::FIGURES, 'ad_days_shown'], [$by], $filters) as $row) {
            $found[(string) $row->keys[$by]] = $row;
        }

        return $found;
    }
}
