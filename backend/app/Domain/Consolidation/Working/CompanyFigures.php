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
 * it was earned in.
 */
final readonly class CompanyFigures
{
    /** More stretches than this in one part are kept month by month. The amount is the same. */
    private const MOST_STEPS = 400;

    public function __construct(private LedgerBalances $ledger) {}

    public function of(Taken $taken, ConsolidationPolicy $policy, Rates $rates, Placing $placing, string $to): Worked
    {
        $places = $rows = [];
        $accounts = ['count' => 0, 'placed' => 0, 'by' => $placing->hasAccounts() ? 'accounts' : 'types', 'not_placed' => [], 'without_a_type' => [], 'beside' => []];

        foreach ($this->ledger->accounts($taken->company, $taken->from, $to) as $account) {
            if ($account->isEmpty()) {
                continue;
            }

            $place = $placing->of($taken->company, $account);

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
            array_push($figures, ...$this->figuresOf($account, $places[$key], $policy, $moved[$key] ?? [], $to));
        }

        $figures = array_map(fn (array $figure): array => $figure + $this->translated($figure, $taken, $rates), $figures);

        return $taken->method === ConsolidationMember::EQUITY
            ? $this->asOneLine($taken, $figures, $closing, $rates, $accounts)
            : $this->lineByLine($taken, $figures, $closing, $rates, $accounts);
    }

    /**
     * What one account states: a balance, or a result and what had been earned before.
     *
     * `towards` is how it counts: a cost lessens the result by what the line of it says.
     *
     * @param  array<int, array<string, BigDecimal>>  $moved  in the period or before it => stretch => debit less credit
     * @return list<array<string, mixed>>
     */
    private function figuresOf(AccountBalance $account, Place $place, ConsolidationPolicy $policy, array $moved, string $to): array
    {
        $sign = $place->sign();
        $figure = static fn (Place $at, string $kind, ?string $measure, int $towards, int $sign, BigDecimal $net, ?string $basis, ?array $stretches): array => [
            'account' => $account, 'place' => $at, 'kind' => $kind, 'measure' => $measure, 'towards' => $towards, 'local' => $net->multipliedBy($sign), 'basis' => $basis,
            'stretches' => array_map(static fn (BigDecimal $one): BigDecimal => $one->multipliedBy($sign), $stretches ?? [$to => $net]),
        ];

        if ($place->class === null) {
            return [$figure($place, Part::ACCOUNT, null, 1, 1, $account->closing, null, null)];
        }

        if (in_array($place->class, ConsolidationAccount::BALANCES, true)) {
            return $account->closing->isZero() ? [] : [
                $figure($place, Part::ACCOUNT, $place->section, 1, $sign, $account->closing, ConsolidationPolicy::CLOSING, null),
            ];
        }

        if ($place->class === ConsolidationAccount::EQUITY) {
            $isClosing = $policy->equity_rate === ConsolidationPolicy::CLOSING;

            return $account->closing->isZero() && $moved === [] ? [] : [
                $figure($place, Part::ACCOUNT, 'equity', 1, $sign, $account->closing, (string) $policy->equity_rate, $isClosing || $moved === [] ? null : self::together($moved)),
            ];
        }

        $found = [];

        if (! $account->movement()->isZero() || isset($moved[1])) {
            $found[] = $figure($place, Part::ACCOUNT, 'result', $place->class === ConsolidationAccount::INCOME ? 1 : -1, $sign, $account->movement(), (string) $policy->flows_rate, $moved[1] ?? null);
        }

        if (! $account->opening->isZero() || isset($moved[0])) {
            $found[] = $figure(
                Placing::own('earlier_results', ConsolidationAccount::EQUITY), Part::EARLIER, 'equity', 1, -1, $account->opening, (string) $policy->flows_rate, $moved[0] ?? null,
            );
        }

        return $found;
    }

    /**
     * An amount in the group's currency, each stretch of it at the rate of that stretch.
     *
     * @param  array<string, mixed>  $figure
     * @return array{applied: Total, rate: BigDecimal|null, steps: list<array<string, string|null>>}
     */
    private function translated(array $figure, Taken $taken, Rates $rates): array
    {
        if ($figure['measure'] === null) {
            return ['applied' => new Total(BigDecimal::zero(), [Reason::of('account_without_a_type', ['account' => trim($figure['account']->code.' '.$figure['account']->name)])]), 'rate' => null, 'steps' => []];
        }

        if ($taken->currency === $rates->group()) {
            return ['applied' => new Total($figure['local']), 'rate' => BigDecimal::one(), 'steps' => []];
        }

        $sum = BigDecimal::zero();
        $steps = $missing = [];
        $only = null;

        foreach ($figure['stretches'] as $period => $local) {
            if ($local->isZero()) {
                continue;
            }

            $only = $rates->of($taken->company, $taken->currency, (string) $figure['basis'], (string) $period);
            $amount = $only->value?->multipliedBy($local);
            $missing[] = $only->missing;
            $sum = $amount === null ? $sum : $sum->plus($amount);
            $steps[] = [(string) $period, $local, $only->value, $amount];
        }

        return [
            'applied' => new Total($sum, Reason::together(...$missing)),
            'rate' => count($steps) === 1 ? $only?->value : null,
            'steps' => count($steps) > 1 ? self::kept($steps) : [],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $figures
     * @param  array<string, mixed>  $accounts
     */
    private function lineByLine(Taken $taken, array $figures, Rate $closing, Rates $rates, array $accounts): Worked
    {
        $parts = array_map(static fn (array $figure): array => [$figure['place'], new Part(
            ConsolidationRunPart::COMPANIES, $figure['kind'], $taken->company, $figure['account'], $taken->currency, $figure['local'],
            $taken->currency === $rates->group() ? null : $figure['basis'], $figure['rate'], $taken->share,
            $figure['applied']->times($taken->factor())->amount(), $figure['applied']->missing, $figure['steps'],
        )], $figures);

        if ($taken->currency !== $rates->group()) {
            $parts[] = $this->translation($taken, $figures, $closing);
        }

        return $this->worked($taken, $parts, $figures, $closing, $accounts);
    }

    /**
     * A company that is only influenced: the group's share of its net worth as one asset, and of its
     * result as one line. None of its accounts stands among the group's.
     *
     * @param  list<array<string, mixed>>  $figures
     * @param  array<string, mixed>  $accounts
     */
    private function asOneLine(Taken $taken, array $figures, Rate $closing, Rates $rates, array $accounts): Worked
    {
        $of = static fn (string $measure): array => array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === $measure));
        // An account that nobody can place may be owned or owed, so the net worth is not known either.
        $unknown = array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === null));
        $same = $taken->currency === $rates->group();
        $line = function (Place $place, BigDecimal $local, Total $amount, ?string $basis, ?BigDecimal $rate, array $steps) use ($taken, $unknown): array {
            foreach ($unknown as $one) {
                $amount = $amount->plus($one['applied']);
            }

            return [$place, new Part(
                ConsolidationRunPart::COMPANIES, Part::NET_WORTH, $taken->company, null, $taken->currency, $local, $basis, $rate, $taken->share,
                $amount->times($taken->factor())->amount(), $amount->missing, $steps,
            )];
        };

        $worth = self::local($of('assets'))->minus(self::local($of('liabilities')));
        $parts = [
            $line(Placing::own('share_of_net_worth', ConsolidationAccount::ASSET), $worth, self::at($worth, $closing), $same ? null : ConsolidationPolicy::CLOSING, $closing->value, []),
            $line(Placing::own('share_of_equity', ConsolidationAccount::EQUITY), self::local($of('equity')), self::applied($of('equity')), null, null, []),
            $line(Placing::own('share_of_result', ConsolidationAccount::INCOME), self::local($of('result')), self::applied($of('result')), null, null, []),
        ];

        if (! $same) {
            $parts[] = $this->translation($taken, $figures, $closing);
        }

        return $this->worked($taken, $parts, $figures, $closing, $accounts);
    }

    /**
     * What net worth moved by only because currencies did: what each amount of it would be at the
     * closing rate, less what it was taken in at.
     *
     * @param  list<array<string, mixed>>  $figures
     * @return array{0: Place, 1: Part}
     */
    private function translation(Taken $taken, array $figures, Rate $closing): array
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
            $total->times($taken->factor())->amount(), $total->missing, $steps,
        )];
    }

    /**
     * @param  list<array{0: Place, 1: Part}>  $parts
     * @param  list<array<string, mixed>>  $figures
     * @param  array<string, mixed>  $accounts
     */
    private function worked(Taken $taken, array $parts, array $figures, Rate $closing, array $accounts): Worked
    {
        $own = [];

        foreach (Worked::MEASURES as $measure) {
            $own[$measure] = self::local(array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === $measure)));
        }

        $worth = $own['assets']->minus($own['liabilities']);
        // One taken in as a line has its net worth among what is owned, and owes nothing here.
        $stated = $taken->method === ConsolidationMember::EQUITY ? ['assets' => $worth, 'liabilities' => BigDecimal::zero()] + $own : $own;
        $atClosing = array_map(static fn (BigDecimal $local): Total => self::at($local, $closing)->times($taken->factor()), $stated);

        return new Worked($taken, $parts, $own, $atClosing, [
            'net_worth' => self::at($worth, $closing),
            'result' => self::applied(array_values(array_filter($figures, static fn (array $one): bool => $one['measure'] === 'result'))),
        ], $closing, $accounts);
    }

    /**
     * What each account moved by, where it takes more than one rate.
     *
     * @param  array<string, AccountBalance>  $rows
     * @param  array<string, Place>  $places
     * @return array<string, array<int, array<string, BigDecimal>>>
     */
    private function moved(Taken $taken, ConsolidationPolicy $policy, Rates $rates, array $rows, array $places, string $to): array
    {
        if ($taken->currency === $rates->group()) {
            return [];
        }

        $of = static fn (array $classes): array => array_values(array_unique(array_map(
            static fn (string $key): int => (int) $rows[$key]->accountOdooId,
            array_keys(array_filter($places, static fn (Place $place): bool => in_array($place->class, $classes, true))),
        )));
        $found = [
            ...$policy->equity_rate === ConsolidationPolicy::TRANSACTION_DATE
                ? $this->ledger->movements($taken->company, $of([ConsolidationAccount::EQUITY]), $taken->from, $to, LedgerBalances::BY_DAY) : [],
            ...$this->ledger->movements(
                $taken->company, $of(ConsolidationAccount::FLOWS), $taken->from, $to,
                $policy->flows_rate === ConsolidationPolicy::MONTHLY_AVERAGE ? LedgerBalances::BY_MONTH : LedgerBalances::BY_DAY,
            ),
        ];
        $moved = [];

        foreach ($found as $one) {
            $moved[$one->account][$one->within ? 1 : 0][$one->stretch] = $one->net;
        }

        return $moved;
    }

    /**
     * Before the period and in it, as one run of stretches. A month cut in two takes one rate.
     *
     * @param  array<int, array<string, BigDecimal>>  $moved
     * @return array<string, BigDecimal>
     */
    private static function together(array $moved): array
    {
        $all = [];

        foreach ([0, 1] as $when) {
            foreach ($moved[$when] ?? [] as $stretch => $net) {
                $all[$stretch] = ($all[$stretch] ?? BigDecimal::zero())->plus($net);
            }
        }

        return $all;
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
