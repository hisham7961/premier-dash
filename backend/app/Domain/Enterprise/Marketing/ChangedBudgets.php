<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Marketing;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Money\CurrencyConverter;
use App\Domain\Money\MissingExchangeRateException;
use App\Domain\Strategy\Said;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/** The budgets that were changed sharply or again and again in the days asked about, each beside what its days brought and what else happened. */
final readonly class ChangedBudgets
{
    /** Each is a question of its own to the engine. The ones left out are told by their number. */
    public const MOST = 8;

    public function __construct(private AdAccounts $accounts, private CurrencyConverter $rates) {}

    /**
     * @param  list<string>|null  $only  campaigns as the figures name them, `source:key`
     * @param  list<int>|null  $within  accounts; what else happened is looked for beside all of them
     * @return array{found: list<array{source: int, key: string, name: string, level: string, campaign: string, currency: ?string, its: Disrupted, else: array{found: list<array{kind: string, said: Said}>, unseen: list<Said>}}>, left: int} with how many were changed as sharply and were not looked at
     */
    public function in(AdFigures $figures, ?array $only = null, ?array $within = null): array
    {
        $accounts = $this->accounts->of($figures->companies());
        $days = $figures->days();
        $things = [];

        // Four weeks further back, so that a change that came before the first one here is known.
        foreach (WhatElse::steps($figures->companies(), $days->start->subDays(Disruption::LONGEST)->toDateString(), $days->endDate()) as $one) {
            $campaign = $one['level'] === 'campaign' ? $one['key'] : (string) $one['campaign'];

            if ($one['field'] !== 'budget_day' || $one['level'] === 'ad' || ! isset($accounts[$one['source']]) || ($within !== null && ! in_array($one['source'], $within, true)) || ($only !== null && ! in_array($one['source'].':'.$campaign, $only, true))) {
                continue;
            }

            $of = $one['source'].':'.$one['key'];
            $things[$of] ??= ['source' => $one['source'], 'key' => $one['key'], 'name' => $one['name'], 'level' => $one['level'], 'campaign' => $campaign, 'company' => $accounts[$one['source']]->company, 'currency' => $accounts[$one['source']]->currency, 'changes' => []];
            $things[$of]['changes'] = self::withTheLastOfADay($things[$of]['changes'], ['day' => $one['day'], 'was' => (string) $one['was'], 'is' => (string) $one['is']]);
        }

        $things = array_values(array_filter($things, static fn (array $one): bool => array_any($one['changes'], static fn (array $its): bool => $its['day'] >= $days->startDate()) && Disruption::of($one['changes'], [], $days->endDate()) !== []));
        $looked = array_slice($this->widestFirst(array_values(array_filter($things, static fn (array $one): bool => $accounts[$one['source']]->final !== null)), $figures), 0, self::MOST);
        $found = [];
        $told = $this->told($figures, $looked, $accounts);

        foreach ($looked as $one) {
            $account = $accounts[$one['source']];
            $until = min($account->final, $days->end->addDays(Disruption::LONGEST)->toDateString());

            foreach (Disruption::of($one['changes'], $this->days($figures, $one, $told[$one['source'].':'.$one['key']] ?? [], $account->from, $until), $until) as $its) {
                if ($its->last() < $days->startDate()) {
                    continue;
                }

                $since = [CarbonImmutable::parse($its->first())->addDay()->toDateString(), $its->spans['after']['to'] ?? $its->spans['during']['to'] ?? $until];
                $found[] = array_diff_key($one, ['changes' => true, 'company' => true]) + ['its' => $its, 'else' => $its->ground === null || $since[0] > $since[1] ? ['found' => [], 'unseen' => []]
                    : WhatElse::between($figures->ofCompanies([$account->company]), $its->ground, $since, [$one['source'], $one['campaign']])];
            }
        }

        return ['found' => $found, 'left' => count($things) - count($looked)];
    }

    /**
     * Where most money a day was moved comes first, and only then what was moved more often. Amounts are held against
     * each other in one currency. One without a rate can be held against its own alone, so each such currency takes its turn.
     *
     * @param  list<array<string, mixed>>  $things
     * @return list<array<string, mixed>>
     */
    private function widestFirst(array $things, AdFigures $figures): array
    {
        $by = [];

        foreach ($things as $one) {
            $steps = array_map(static fn (array $its): BigDecimal => BigDecimal::of($its['is'])->minus($its['was'])->abs(), array_values(array_filter($one['changes'], static fn (array $its): bool => $its['day'] >= $figures->days()->startDate())));
            $amount = BigDecimal::max(...$steps);
            $in = (string) $one['currency'];

            try {
                [$amount, $in] = $in === '' || $in === $figures->currency() ? [$amount, $in] : [$this->rates->convertRaw((string) $amount, $in, $figures->currency(), $figures->days()->end, ...CustomersBegan::bookOf($one['company']))->amount, $figures->currency()];
            } catch (MissingExchangeRateException) {
                // It stands in the row of its own currency.
            }

            $by[$in][] = ['amount' => $amount, 'one' => $one];
        }

        $turns = [];

        foreach ($by as $in => $these) {
            usort($these, static fn (array $one, array $other): int => $other['amount']->compareTo($one['amount']) ?: count($other['one']['changes']) <=> count($one['one']['changes'])
                ?: strcmp($one['one']['source'].$one['one']['key'], $other['one']['source'].$other['one']['key']));

            foreach ($these as $turn => $its) {
                $turns[] = [$turn, $in === $figures->currency() ? '' : $in, $its['one']];
            }
        }

        usort($turns, static fn (array $one, array $other): int => [$one[0], $one[1]] <=> [$other[0], $other[1]]);

        return array_column($turns, 2);
    }

    /**
     * The days of all of them, asked for at once.
     *
     * @param  list<array<string, mixed>>  $things
     * @param  array<int, stdClass>  $accounts
     * @return array<string, array<string, array<string, Metric>>>
     */
    private function told(AdFigures $figures, array $things, array $accounts): array
    {
        if ($things === []) {
            return [];
        }

        $finals = array_map(static fn (array $one): string => $accounts[$one['source']]->final, $things);
        $until = min(max($finals), $figures->days()->end->addDays(Disruption::LONGEST)->toDateString());
        $from = min($until, ...array_map(self::looksBackTo(...), $things));
        $of = static fn (bool $isCampaign): array => array_values(array_map(static fn (array $one): string => $one['source'].':'.$one['key'], array_filter($things, static fn (array $one): bool => ($one['level'] === 'campaign') === $isCampaign)));

        return $figures->during($from, $until)->courses(Disruption::ADDED, 'campaign', $of(true)) + $figures->during($from, $until)->courses(Disruption::ADDED, 'ad_set', $of(false));
    }

    /** @param  array<string, mixed>  $one */
    private static function looksBackTo(array $one): string
    {
        return CarbonImmutable::parse($one['changes'][0]['day'])->subDays(Disruption::LONGEST * 2)->toDateString();
    }

    /**
     * What each day told. A day that was read and tells of nothing is a day the campaign stood still; one nobody read is not there.
     *
     * @param  array<string, mixed>  $of
     * @param  array<string, array<string, Metric>>  $told
     * @return array<string, array<string, Metric>>
     */
    private function days(AdFigures $figures, array $of, array $told, string $from, string $until): array
    {
        $first = max($from, self::looksBackTo($of));

        if ($first > $until) {
            return [];
        }

        $told = array_filter($told, static fn (string $day): bool => $day >= $first && $day <= $until, ARRAY_FILTER_USE_KEY);
        $still = Disruption::stoodStill($figures->currency());
        $began = array_key_first($told);
        $days = [];

        // Before its first day it was not there, which is something else than standing still.
        for ($day = CarbonImmutable::parse($began ?? $until); $began !== null && $day->toDateString() <= $until; $day = $day->addDay()) {
            $days[$day->toDateString()] = $told[$day->toDateString()] ?? $still;
        }

        return $days;
    }

    /**
     * Two changes on one day are one, from what stood before the first to what stood after the last.
     *
     * @param  list<array{day: string, was: string, is: string}>  $changes
     * @param  array{day: string, was: string, is: string}  $next
     * @return list<array{day: string, was: string, is: string}>
     */
    private static function withTheLastOfADay(array $changes, array $next): array
    {
        $last = array_key_last($changes);

        if ($last !== null && $changes[$last]['day'] === $next['day']) {
            $changes[$last]['is'] = $next['is'];

            return $changes;
        }

        return [...$changes, $next];
    }
}
