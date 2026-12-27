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

    /** Whether people tire is seen in how often they saw it and how many still clicked. */
    private const SEEN = ['ad_impressions', 'ad_frequency', 'ad_click_rate', 'ad_days_shown'];

    /** What it cost meanwhile is shown beside it, to whoever reads all of them. */
    private const MONEY = ['ad_cost_per_claimed_order', 'ad_spend'];

    public function __construct(private AdAccounts $accounts) {}

    /**
     * @param  array<string, list<scalar>>  $filters
     * @param  bool  $isPriced  whether the money is told too; without it the most shown come first, with it the dearest
     * @return array{from: string, middle: string, to: string, rows: list<array{key: string, name: string, days: int, spent: ?Metric, weight: BigDecimal, earlier: array<string, Metric>, later: array<string, Metric>, state: string, signs: list<string>, unknown: list<string>, moved: array<string, ?BigDecimal>}>, else: array{found: list<array{kind: string, said: Said}>, unseen: list<Said>}}|null
     */
    public function in(AdFigures $figures, array $filters = [], string $by = 'advertisement', bool $isPriced = true): ?array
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
        $earlier = $this->half($figures->during($from, $last->subDays($half)->toDateString()), $by, $filters, $isPriced);
        $later = $this->half($figures->during($middle, $end), $by, $filters, $isPriced);
        $else = null;
        // An advertisement that ran in one half only cannot be compared with itself.
        $rows = [];

        foreach ($later as $key => $row) {
            if ($key === '' || ! isset($earlier[$key])) {
                continue;
            }

            // The halves share no day, so what is counted in days may be added up here.
            $days = array_sum(array_map(static fn (ResultRow $one): int => (int) ($one->metrics['ad_days_shown']->decimal() ?? 0), [$earlier[$key], $row]));
            $both = static fn (string $of): Metric => Pooled::sum([$earlier[$key]->metrics[$of], $row->metrics[$of]]);
            $its = Fatigue::of($earlier[$key]->metrics, $row->metrics, $days, false);

            // What else went on is only looked for where there is something to explain.
            if ($its['state'] === Fatigue::TIRES) {
                $else ??= WhatElse::between($figures->companies(), [$from, $last->subDays($half)->toDateString()], [$middle, $end]);
                $its = Fatigue::of($earlier[$key]->metrics, $row->metrics, $days, $else['found'] !== []);
            }

            $rows[] = ['key' => (string) $key, 'name' => (string) $row->labels[$by], 'days' => $days, 'spent' => $isPriced ? $both('ad_spend') : null, 'weight' => BigDecimal::of((string) ($both($isPriced ? 'ad_spend' : 'ad_impressions')->decimal() ?? '0')), 'earlier' => $earlier[$key]->metrics, 'later' => $row->metrics, ...$its];
        }

        usort($rows, static fn (array $one, array $other): int => $other['weight']->compareTo($one['weight']));

        return ['from' => $from, 'middle' => $middle, 'to' => $end, 'rows' => array_slice($rows, 0, self::MOST), 'else' => $else ?? ['found' => [], 'unseen' => []]];
    }

    /**
     * @param  array<string, list<scalar>>  $filters
     * @return array<string, ResultRow>
     */
    private function half(AdFigures $figures, string $by, array $filters, bool $isPriced): array
    {
        $found = [];

        foreach ($figures->rows([...self::SEEN, ...($isPriced ? self::MONEY : [])], [$by], $filters) as $row) {
            $found[(string) $row->keys[$by]] = $row;
        }

        return $found;
    }
}
