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
        $whole = array_column(array_map(static fn (ResultRow $one): array => [(string) $one->keys[$by], $one], $figures->during($from, $end)->rows(['ad_spend', 'ad_days_shown'], [$by], $filters, self::MOST)), 1, 0);
        $earlier = $this->half($figures->during($from, $last->subDays($half)->toDateString()), $by, $filters);
        $later = $this->half($figures->during($middle, $end), $by, $filters);
        $else = WhatElse::between($figures->companies(), [$from, $last->subDays($half)->toDateString()], [$middle, $end]);
        $isExplained = $else['found'] !== [];
        $rows = [];

        foreach ($whole as $key => $row) {
            if ($key === '' || ! isset($earlier[$key], $later[$key])) {
                continue;
            }

            $days = (int) ($row->metrics['ad_days_shown']->decimal() ?? 0);
            $rows[] = ['key' => (string) $key, 'name' => (string) $row->labels[$by], 'days' => $days, 'spent' => $row->metrics['ad_spend'], 'earlier' => $earlier[$key], 'later' => $later[$key],
                ...Fatigue::of($earlier[$key], $later[$key], $days, $isExplained)];
        }

        return ['from' => $from, 'middle' => $middle, 'to' => $end, 'rows' => $rows, 'else' => $else];
    }

    /**
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, array<string, Metric>>
     */
    private function half(AdFigures $figures, string $by, array $filters): array
    {
        $found = [];

        foreach ($figures->rows(self::FIGURES, [$by], $filters) as $row) {
            $found[(string) $row->keys[$by]] = $row->metrics;
        }

        return $found;
    }
}
