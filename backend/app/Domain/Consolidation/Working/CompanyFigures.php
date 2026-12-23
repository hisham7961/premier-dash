<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Domain\Reporting\Statements\AccountBalance;
use App\Domain\Reporting\Statements\LedgerBalances;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationMember;
use App\Models\ConsolidationPolicy;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;
use Carbon\CarbonImmutable;

/**
 * The books of one company in the currency of the group.
 *
 * What is owned and owed is taken at the rate of the last day. What was earned and spent is taken month
 * by month or day by day, as the policy says, and equity at what it was worth when it was put in. The
 * three do not come to the same, and what they differ by is stated as a line of net worth. It is worked
 * out account by account, and is not whatever makes the two sides agree: a report whose sides do not
 * agree says so.
 *
 * What the company earned before the period belongs to its net worth, and takes the rates of the months
 * it was earned in. What it had when it joined the group was bought on that day, so all of that takes
 * the rate of that day.
 */
final readonly class CompanyFigures
{
    /** More stretches than this in one part are kept month by month. The amount is the same. */
    private const MOST_STEPS = 400;

    /** Earlier than any ledger. */
    private const BEGINNING = '0001-01-01';

    /** What an account moved by before the company joined, between that day and the period, and from there on by each stretch of the period. */
    private const BOUGHT = 0;

    private const BEFORE = 1;

    private const OF_THE_PERIOD = 2;

    public function __construct(private LedgerBalances $ledger) {}

    public function of(Taken $taken, ConsolidationPolicy $policy, Rates $rates, Placing $placing, string $to): Worked
    {
        $places = $rows = [];
        $accounts = ['count' => 0, 'placed' => 0, 'by' => $placing->hasAccounts() ? 'accounts' : 'types', 'not_placed' => [], 'without_a_type' => [], 'beside' => []];

        foreach ($this->ledger->accounts($taken->company, $taken->from, $to) as $account) {
            $place = $placing->of($taken->company, $account);

            if ($account->isEmpty()) {
                // It came to nought before the period. What went in at one rate and out at another moved net worth all the same.
                if ($taken->currency !== $rates->group() && in_array($place?->class, [ConsolidationAccount::EQUITY, ...ConsolidationAccount::FLOWS], true)) {
                    [$rows[$account->key()], $places[$account->key()]] = [$account, $place];
                }

                continue;
            }

            if ($place === null) {
                $accounts['beside'][] = self::listed($account, $account->closing);

                continue;
            }

            $accounts['count']++;
            $accounts['placed'] += $place->isPlaced ? 1 : 0;

            if (! $place->isPlaced) {
                $isFlow = in_array($place->class, ConsolidationAccount::FLOWS, true);
                $accounts[$place->class === null ? 'without_a_type' : 'not_placed'][] = self::listed(
                    $account, ($isFlow ? $account->movement() : $account->closing)->multipliedBy($place->sign()),
                );
            }

            $rows[$account->key()] = $account;
            $places[$account->key()] = $place;
        }

        $moved = $this->moved($taken, $policy, $rates, $rows, $places, $to);
        $closing = $rates->closing($taken->company, $taken->currency);
        $figures = [];

        foreach ($rows as $key => $account) {
            foreach ($this->figuresOf($account, $places[$key], $policy, $taken, $moved[$key] ?? [], $to) as $figure) {
                $figures[] = $this->translated($figure, $taken, $rates) + $figure;
            }
        }

        $results = $this->resultOf($figures, $taken, $rates, $to);
        $parts = $taken->method === ConsolidationMember::EQUITY
            ? self::asOneLine($taken, $figures, $results, $to)
            : self::lineByLine($taken, $figures, $results);

        return $this->worked($taken, [
            ...$parts,
            ...$taken->currency === $rates->group() ? [] : [self::translation($taken, $figures, $closing, $to)],
            ...self::withTheShare($taken, $results),
        ], $figures, $results, $closing, $accounts);
    }

    /**
     * What one account states: a balance, or a result and what had been earned before.
     *
     * `towards` is how it counts: a cost lessens the result by what the line of it says. `from` and `to`
     * are the days whose entries make it, from the first there is where `from` is null.
     *
     * @param  array<int, array<string, BigDecimal>>  $moved  since which day it was cut at => stretch => debit less credit
     * @return list<array<string, mixed>>
     */
    private function figuresOf(AccountBalance $account, Place $place, ConsolidationPolicy $policy, Taken $taken, array $moved, string $to): array
    {
        $isFlow = in_array($place->class, ConsolidationAccount::FLOWS, true);
        $basis = match (true) {
            $place->class === null => null,
            $isFlow => (string) $policy->flows_rate,
            $place->class === ConsolidationAccount::EQUITY => (string) $policy->equity_rate,
            default => ConsolidationPolicy::CLOSING,
        };
        $sign = $place->class === null ? 1 : $place->sign();
        // `$of` are the stretches it is made of, or null where all of it takes the one rate of the last day.
        $figure = static function (Place $at, string $kind, ?string $measure, int $towards, int $sign, BigDecimal $net, ?array $of, ?string $from, string $until) use ($account, $basis, $moved, $taken, $to): array {
            $stretches = [];

            foreach (array_intersect_key($moved, array_flip($of ?? [])) as $span => $stretch) {
                // Whatever day it was put in or earned on, it was bought on the day the company joined.
                $some = $span === self::BOUGHT
                    ? [(string) $taken->joined => array_reduce($stretch, static fn (BigDecimal $sum, BigDecimal $one): BigDecimal => $sum->plus($one), BigDecimal::zero())]
                    : $stretch;

                foreach ($some as $period => $one) {
                    $stretches[] = ['span' => $span, 'period' => (string) $period, 'basis' => $span === self::BOUGHT ? ConsolidationPolicy::TRANSACTION_DATE : $basis, 'local' => $one->multipliedBy($sign)];
                }
            }

            return [
                'account' => $account, 'place' => $at, 'kind' => $kind, 'measure' => $measure, 'towards' => $towards, 'local' => $net->multipliedBy($sign), 'basis' => $basis,
                'from' => $from, 'to' => $until,
                'stretches' => $of === null ? [['span' => self::OF_THE_PERIOD, 'period' => $to, 'basis' => $basis, 'local' => $net->multipliedBy($sign)]] : $stretches,
            ];
        };
        $spans = static fn (int $first, int $last): ?array => $moved === [] ? null : range($first, $last);
        $end = self::OF_THE_PERIOD + count($taken->stretches);

        $found = match (true) {
            $place->class === null => [$figure($place, Part::ACCOUNT, null, 1, 1, $account->closing, null, null, $to)],
            $place->class === ConsolidationAccount::EQUITY => [$figure($place, Part::ACCOUNT, 'equity', 1, $sign, $account->closing, $spans(self::BOUGHT, $end), null, $to)],
            $isFlow => [
                $figure($place, Part::ACCOUNT, 'result', $place->class === ConsolidationAccount::INCOME ? 1 : -1, $sign, $account->movement(), $spans(self::OF_THE_PERIOD, $end), $taken->from, $to),
                $figure(
                    Placing::own('earlier_results', ConsolidationAccount::EQUITY), Part::EARLIER, 'equity', 1, -1, $account->opening, $spans(self::BOUGHT, self::BEFORE),
                    null, CarbonImmutable::parse($taken->from)->subDay()->toDateString(),
                ),
            ],
            default => [$figure($place, Part::ACCOUNT, $place->section, 1, $sign, $account->closing, null, null, $to)],
        };

        return array_values(array_filter($found, static fn (array $one): bool => $one['measure'] === null || ! $one['local']->isZero()
            || array_filter($one['stretches'], static fn (array $stretch): bool => ! $stretch['local']->isZero()) !== []));
    }

    /**
     * An amount in the group's currency, each stretch of it at the rate of that stretch.
     *
     * @param  array<string, mixed>  $figure
     * @return array{applied: Total, basis: string|null, rate: BigDecimal|null, steps: list<array<string, string|null>>}
     */
    private function translated(array $figure, Taken $taken, Rates $rates): array
    {
        if ($figure['measure'] === null) {
            return ['applied' => new Total(BigDecimal::zero(), [Reason::of('account_without_a_type', ['account' => trim($figure['account']->code.' '.$figure['account']->name)])]), 'basis' => null, 'rate' => null, 'steps' => []];
        }

        if ($taken->currency === $rates->group()) {
            return ['applied' => new Total($figure['local']), 'basis' => null, 'rate' => BigDecimal::one(), 'steps' => []];
        }

        $sum = BigDecimal::zero();
        $steps = $missing = [];
        $only = null;

        foreach ($figure['stretches'] as ['period' => $period, 'basis' => $basis, 'local' => $local]) {
            if ($local->isZero()) {
                continue;
            }

            $only = $rates->of($taken->company, $taken->currency, (string) $basis, $period);
            $amount = $only->value?->multipliedBy($local);
            $missing[] = $only->missing;
            $sum = $amount === null ? $sum : $sum->plus($amount);
            $steps[] = [$period, $local, $only->value, $amount];
        }

        $isOne = count($steps) === 1;

        return [
            'applied' => new Total($sum, Reason::together(...$missing)),
            'basis' => $isOne ? $only?->basis : $figure['basis'],
            'rate' => $isOne ? $only?->value : null,
            'steps' => count($steps) > 1 ? self::kept($steps) : [],
        ];
    }

    /**
     * The result of the period, stretch by stretch where the share changed.
     *
     * @param  list<array<string, mixed>>  $figures
     * @return non-empty-list<array{from: string, to: string, ownership: BigDecimal|null, share: BigDecimal, local: BigDecimal, total: Total, figures: list<array<string, mixed>>}>
     */
    private function resultOf(array $figures, Taken $taken, Rates $rates, string $to): array
    {
        $held = $taken->held($to);
        $all = array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === 'result'));
        $results = [];

        foreach ($held as $at => $one) {
            $some = $all;

            if (count($held) > 1) {
                $some = [];

                foreach ($all as $figure) {
                    $of = array_values(array_filter($figure['stretches'], static fn (array $stretch): bool => $stretch['span'] === self::OF_THE_PERIOD + $at));

                    if ($of !== []) {
                        $piece = [
                            'stretches' => $of, 'from' => $one['from'], 'to' => $one['to'], 'basis' => (string) $of[0]['basis'],
                            'local' => array_reduce($of, static fn (BigDecimal $sum, array $stretch): BigDecimal => $sum->plus($stretch['local']), BigDecimal::zero()),
                        ] + $figure;
                        $some[] = $this->translated($piece, $taken, $rates) + $piece;
                    }
                }
            }

            $results[] = $one + ['local' => self::local($some), 'total' => self::applied($some), 'figures' => $some];
        }

        return $results;
    }

    /**
     * Each account on its line. Where only a share is taken in, a result is taken by the share of its
     * own days, and what stands at the end by the share of the end.
     *
     * @param  list<array<string, mixed>>  $figures
     * @param  list<array<string, mixed>>  $results
     * @return list<array{0: Place, 1: Part}>
     */
    private static function lineByLine(Taken $taken, array $figures, array $results): array
    {
        if ($taken->method === ConsolidationMember::FULL) {
            return array_map(static fn (array $figure): array => [$figure['place'], self::part($taken, $figure, $figure['kind'], $taken->share)], $figures);
        }

        $parts = [];

        foreach ($figures as $figure) {
            if ($figure['measure'] !== 'result') {
                $parts[] = [$figure['place'], self::part($taken, $figure, $figure['kind'], $taken->share)];
            }
        }

        foreach ($results as $one) {
            array_push($parts, ...array_map(static fn (array $figure): array => [$figure['place'], self::part($taken, $figure, $figure['kind'], $one['share'])], $one['figures']));
        }

        return $parts;
    }

    /**
     * A company that is only influenced: the group's share of its net worth as one asset, and of its
     * result as one line. None of its accounts stands among the group's, and each is a part of its line.
     *
     * @param  list<array<string, mixed>>  $figures
     * @param  list<array<string, mixed>>  $results
     * @return list<array{0: Place, 1: Part}>
     */
    private static function asOneLine(Taken $taken, array $figures, array $results, string $to): array
    {
        $lines = [
            'share_of_net_worth' => Placing::own('share_of_net_worth', ConsolidationAccount::ASSET),
            'share_of_equity' => Placing::own('share_of_equity', ConsolidationAccount::EQUITY),
            'share_of_result' => Placing::own('share_of_result', ConsolidationAccount::INCOME),
        ];
        $of = static fn (string $measure): array => array_map(
            static fn (array $figure): Part => self::part($taken, $figure, Part::NET_WORTH, $taken->share, $measure === 'liabilities' ? -1 : 1),
            array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === $measure)),
        );
        $made = ['share_of_net_worth' => [...$of('assets'), ...$of('liabilities')], 'share_of_equity' => $of('equity'), 'share_of_result' => []];

        foreach ($results as $one) {
            foreach ($one['figures'] as $figure) {
                $made['share_of_result'][] = self::part($taken, $figure, Part::NET_WORTH, $one['share'], $figure['towards']);
            }
        }

        // An account that nobody can place may be owned or owed, so none of the three is known.
        $unknown = array_map(
            static fn (array $figure): Part => self::part($taken, $figure, Part::NET_WORTH, $taken->share),
            array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === null)),
        );
        $parts = [];

        foreach ($lines as $what => $place) {
            $nothing = new Part(ConsolidationRunPart::COMPANIES, Part::NET_WORTH, $taken->company, currency: $taken->currency, local: BigDecimal::zero(), share: $taken->share, amount: BigDecimal::zero(), to: $to);

            foreach ([...$made[$what], ...$unknown] ?: [$nothing] as $part) {
                $parts[] = [$place, $part];
            }
        }

        return $parts;
    }

    /**
     * @param  array<string, mixed>  $figure
     * @param  int  $by  -1 where the line states it the other way round, as a debt lessens a net worth
     */
    private static function part(Taken $taken, array $figure, string $kind, BigDecimal $share, int $by = 1): Part
    {
        $turned = static fn (?string $amount): ?string => $amount === null ? null : (string) BigDecimal::of($amount)->multipliedBy($by);

        return new Part(
            ConsolidationRunPart::COMPANIES, $kind, $taken->company, $figure['account'], $taken->currency, $figure['local']->multipliedBy($by),
            $figure['basis'], $figure['rate'], $share, $figure['applied']->times(Taken::ofHundred($share))->times(BigDecimal::of($by))->amount(), $figure['applied']->missing,
            $by === 1 ? $figure['steps'] : array_map(static fn (array $step): array => ['local' => $turned($step['local']), 'amount' => $turned($step['amount'])] + $step, $figure['steps']),
            from: $figure['from'], to: $figure['to'],
        );
    }

    /**
     * What net worth moved by only because currencies did: what each amount of it would be at the
     * closing rate, less what it was taken in at.
     *
     * @param  list<array<string, mixed>>  $figures
     * @return array{0: Place, 1: Part}
     */
    private static function translation(Taken $taken, array $figures, Rate $closing, string $to): array
    {
        $steps = [];
        $total = Total::nought();

        foreach (['equity' => [Part::ACCOUNT, 'equity'], 'earlier' => [Part::EARLIER, 'equity'], 'result' => [Part::ACCOUNT, 'result']] as $what => [$kind, $measure]) {
            $some = array_values(array_filter($figures, static fn (array $one): bool => $one['kind'] === $kind && $one['measure'] === $measure));
            $local = self::local($some);
            $now = self::at($local, $closing);
            $then = self::applied($some);
            $moved = $now->minus($then);
            $total = $total->plus($moved);

            if ($some !== []) {
                $steps[] = ['of' => $what, 'local' => (string) $local, 'at_closing' => $now->kept()['amount'], 'as_taken' => $then->kept()['amount'], 'amount' => $moved->kept()['amount']];
            }
        }

        return [Placing::own('translation', ConsolidationAccount::EQUITY, rank: 9), new Part(
            ConsolidationRunPart::COMPANIES, Part::TRANSLATION, $taken->company, null, $taken->currency, null, ConsolidationPolicy::CLOSING, $closing->value, $taken->share,
            $total->times($taken->factor())->amount(), $total->missing, $steps, to: $to,
        )];
    }

    /**
     * What net worth gained or lost with the share itself: a result of the days before it changed was
     * the group's by the share of those days, and the net worth it left is the group's by the last one.
     * The rest came with what was bought, or went with what was sold, and was not earned.
     *
     * @param  list<array<string, mixed>>  $results
     * @return list<array{0: Place, 1: Part}>
     */
    private static function withTheShare(Taken $taken, array $results): array
    {
        $parts = [];

        foreach ($results as $one) {
            $by = $taken->share->minus($one['share']);

            if (! $by->isZero()) {
                $parts[] = [Placing::own('change_of_share', ConsolidationAccount::EQUITY, rank: 8), new Part(
                    ConsolidationRunPart::COMPANIES, Part::SHARE_CHANGED, $taken->company, currency: $taken->currency, local: $one['local'], share: $by,
                    amount: $one['total']->times(Taken::ofHundred($by))->amount(), missing: $one['total']->missing, from: $one['from'], to: $one['to'],
                )];
            }
        }

        return $parts;
    }

    /**
     * @param  list<array{0: Place, 1: Part}>  $parts
     * @param  list<array<string, mixed>>  $figures
     * @param  list<array<string, mixed>>  $results
     * @param  array<string, mixed>  $accounts
     */
    private function worked(Taken $taken, array $parts, array $figures, array $results, Rate $closing, array $accounts): Worked
    {
        $own = [];

        foreach (Worked::MEASURES as $measure) {
            $own[$measure] = self::local(array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === $measure)));
        }

        $worth = $own['assets']->minus($own['liabilities']);
        // One taken in as a line has its net worth among what is owned, and owes nothing here.
        $stated = $taken->method === ConsolidationMember::EQUITY ? ['assets' => $worth, 'liabilities' => BigDecimal::zero()] + $own : $own;
        $atClosing = array_map(static fn (BigDecimal $local): Total => self::at($local, $closing)->times($taken->factor()), $stated);
        $result = Total::nought();

        // The result by the share of its own days, and what came or went with the share beside it.
        foreach ($results as $one) {
            $result = $result->plus($one['total']->times(Taken::ofHundred($one['share'])));
            $more = self::at($one['local'], $closing)->times(Taken::ofHundred($taken->share->minus($one['share'])));
            [$atClosing['result'], $atClosing['equity']] = [$atClosing['result']->minus($more), $atClosing['equity']->plus($more)];
        }

        return new Worked(
            $taken, $parts, $own, $atClosing, self::at($worth, $closing), $result,
            array_map(static fn (array $one): array => array_diff_key($one, ['figures' => 1]), $results), $closing, $accounts,
        );
    }

    /**
     * What each account moved by, where it takes more than one rate or more than one share.
     *
     * @param  array<string, AccountBalance>  $rows
     * @param  array<string, Place>  $places
     * @return array<string, array<int, array<string, BigDecimal>>>
     */
    private function moved(Taken $taken, ConsolidationPolicy $policy, Rates $rates, array $rows, array $places, string $to): array
    {
        $isForeign = $taken->currency !== $rates->group();

        if (! $isForeign && $taken->stretches === []) {
            return [];
        }

        $cuts = [$taken->joined ?? self::BEGINNING, $taken->from, ...array_slice(array_column($taken->stretches, 'from'), 1)];
        $moved = [];

        foreach ([
            [$isForeign && $policy->equity_rate === ConsolidationPolicy::TRANSACTION_DATE ? [ConsolidationAccount::EQUITY] : [], LedgerBalances::BY_DAY],
            [ConsolidationAccount::FLOWS, $policy->flows_rate === ConsolidationPolicy::MONTHLY_AVERAGE ? LedgerBalances::BY_MONTH : LedgerBalances::BY_DAY],
        ] as [$classes, $by]) {
            $some = array_filter($places, static fn (Place $place): bool => in_array($place->class, $classes, true));
            $numbers = array_values(array_unique(array_map(static fn (string $key): int => (int) $rows[$key]->accountOdooId, array_keys($some))));

            foreach ($this->ledger->movements($taken->company, $numbers, $cuts, $to, $by) as $one) {
                // An account whose type was changed in Odoo may stand under two classes, and each asks for its own lines.
                if (isset($some[$one->account])) {
                    $moved[$one->account][$one->span][$one->stretch] = $one->net;
                }
            }
        }

        foreach ($moved as $account => $spans) {
            ksort($spans);
            $moved[$account] = $spans;
        }

        return $moved;
    }

    /** @param  list<array<string, mixed>>  $figures */
    private static function local(array $figures): BigDecimal
    {
        return array_reduce($figures, static fn (BigDecimal $sum, array $one): BigDecimal => $sum->plus($one['local']->multipliedBy($one['towards'])), BigDecimal::zero());
    }

    /** @param  list<array<string, mixed>>  $figures */
    private static function applied(array $figures): Total
    {
        return array_reduce($figures, static fn (Total $sum, array $one): Total => $sum->plus($one['applied']->times(BigDecimal::of($one['towards']))), Total::nought());
    }

    private static function at(BigDecimal $local, Rate $rate): Total
    {
        return $rate->value === null && ! $local->isZero() ? new Total(BigDecimal::zero(), $rate->missing) : new Total($local->multipliedBy($rate->value ?? BigDecimal::zero()));
    }

    /**
     * @param  list<array{0: string, 1: BigDecimal, 2: BigDecimal|null, 3: BigDecimal|null}>  $steps
     * @return list<array<string, string|null>>
     */
    private static function kept(array $steps): array
    {
        if (count($steps) > self::MOST_STEPS) {
            $months = [];

            foreach ($steps as [$period, $local, , $amount]) {
                $month = substr($period, 0, 7);
                $months[$month] ??= [$month, BigDecimal::zero(), null, BigDecimal::zero()];
                $months[$month][1] = $months[$month][1]->plus($local);
                $months[$month][3] = $amount === null ? null : $months[$month][3]?->plus($amount);
            }

            $steps = array_values($months);
        }

        return array_map(static fn (array $step): array => [
            'period' => $step[0], 'local' => (string) $step[1],
            'rate' => $step[2] === null ? null : (string) $step[2], 'amount' => $step[3] === null ? null : (string) $step[3],
        ], $steps);
    }

    /** @return array<string, mixed> */
    private static function listed(AccountBalance $account, BigDecimal $amount): array
    {
        return [
            'odoo_id' => $account->accountOdooId, 'code' => $account->code, 'name' => $account->name, 'type' => $account->type,
            'currency' => $account->currency, 'amount' => (string) $amount,
        ];
    }
}
