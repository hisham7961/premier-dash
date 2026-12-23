<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use App\Models\ConsolidationRunPart;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * The approved entries of the group, in a report whose last day they come before.
 *
 * What an entry says of a balance goes on standing. What it says of a result is of the period its day
 * is in, and of the net worth of every later one.
 */
final class GroupEntries
{
    /**
     * What takes an entry back stands where that one does, line by line, whatever the accounts have
     * become in between.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries  approved, and in force by the last day, each before what takes it back
     */
    public function into(Sheet $sheet, iterable $entries, Placing $placing, string $from): void
    {
        $lines = [];

        foreach ($entries as $entry) {
            $lines[(int) $entry->id] = $entry->lines->values();
            $as = $lines[(int) $entry->reverses_id] ?? null;

            foreach ($lines[(int) $entry->id] as $at => $line) {
                [$place, $amount] = self::stated($line, $as?->get($at) ?? $line, $placing, $entry->effective_on->toDateString() >= $from);

                $sheet->add($place, new Part(
                    ConsolidationRunPart::ADJUSTMENTS, Part::ENTRY, $line->company_id === null ? null : (int) $line->company_id,
                    currency: (string) $entry->currency_code, local: $amount, rate: BigDecimal::one(), amount: $amount, entry: (int) $entry->id,
                ));
            }
        }
    }

    /**
     * The entries that count in a report in one currency.
     *
     * One in another currency and what takes it back come to nothing together, in whatever currency they
     * are, and are left out. Only where they touch a result and the first day of the report lies between
     * them is one of this period and the other of an earlier one, and then both have to be stated. What
     * takes an entry back does nothing before that entry does.
     *
     * @param  Collection<int, ConsolidationAdjustment>  $entries  approved, and dated by the last day
     * @return Collection<int, ConsolidationAdjustment>
     */
    public static function counting(Collection $entries, string $from, string $currency): Collection
    {
        $byId = $entries->keyBy('id');
        $back = $entries->whereNotNull('reverses_id')->keyBy('reverses_id');

        return $entries->filter(static function (ConsolidationAdjustment $one) use ($byId, $back, $from, $currency): bool {
            [$entry, $turns] = $one->reverses_id === null ? [$one, $back->get($one->id)] : [$byId->get($one->reverses_id), $one];

            if ($entry === null || $turns === null) {
                return $entry !== null;
            }

            $isStated = $entry->currency_code === $currency && $turns->currency_code === $currency;
            $isApart = ($entry->effective_on->toDateString() < $from) !== ($turns->effective_on->toDateString() < $from);

            return $isStated || ($isApart && $entry->lines->contains(static fn (ConsolidationAdjustmentLine $line): bool => in_array($line->account_class, ConsolidationAccount::FLOWS, true)));
        })->values();
    }

    /**
     * Entries a report cannot state because they are in another currency than it is, and what to do about each.
     *
     * @param  Collection<int, ConsolidationAdjustment>  $entries  those that count
     * @return list<array{code: string, with: array<string, scalar|null>}>
     */
    public static function inAnotherCurrency(Collection $entries, string $currency): array
    {
        $back = $entries->whereNotNull('reverses_id')->keyBy('reverses_id');

        return $entries->whereNull('reverses_id')
            ->filter(static fn (ConsolidationAdjustment $one): bool => $one->currency_code !== $currency || ($back->get($one->id)?->currency_code ?? $currency) !== $currency)
            ->map(static fn (ConsolidationAdjustment $one): array => $back->has($one->id)
                ? Reason::of('entry_and_its_reversal_apart', ['number' => (int) $one->number, 'reversal' => (int) $back[$one->id]->number, 'currency' => (string) $one->currency_code])
                : Reason::of('entry_in_another_currency', ['number' => (int) $one->number, 'currency' => (string) $one->currency_code, 'into' => $currency]))
            ->values()->all();
    }

    /**
     * Entries on an account that is missing from the accounts this report goes by, or is another one there.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries  in force, and not taken back
     * @return array<int, list<array{code: string, with: array<string, scalar|null>}>> by the company the line is about, or by the head of the group
     */
    public static function onNoAccount(iterable $entries, Placing $placing, int $head): array
    {
        $found = [];

        foreach ($entries as $entry) {
            foreach ($entry->lines as $line) {
                if (! $placing->ofLine($line)->isPlaced) {
                    $found[$line->company_id === null ? $head : (int) $line->company_id][] = Reason::of('entry_on_no_account', [
                        'number' => (int) $entry->number, 'account' => (string) $line->account_code,
                        'amount' => (string) BigDecimal::of((string) $line->debit)->plus((string) $line->credit)->strippedOfTrailingZeros(), 'currency' => (string) $entry->currency_code,
                    ]);
                }
            }
        }

        return array_map(static fn (array $reasons): array => Reason::together($reasons), $found);
    }

    /**
     * The entries that count in a report of these companies.
     *
     * One is about the companies whose equity it names, and where it names no equity about every company
     * on it. While none of them is in the report it waits, and what reverses it waits with it. What was
     * paid for a company goes out with that company and nothing is wrong. Any other entry about a company
     * that is not there, or one that is about it in part, may have to stay or go, and that is for a
     * person to say: the report is not complete until it is reversed.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @param  list<int>  $companyIds  the companies whose books are in the report
     * @return array{0: list<ConsolidationAdjustment>, 1: list<array{code: string, with: array<string, scalar|null>}>, 2: array<int, list<array{code: string, with: array<string, scalar|null>}>>} the entries, what to know about those that wait, and what is wrong by the company that is not there
     */
    public static function inForce(iterable $entries, array $companyIds): array
    {
        $turned = self::turned($entries);
        $in = $waits = $wrong = [];

        foreach ($entries as $entry) {
            $named = self::companiesOn($entry->lines);
            $about = self::companiesOn($entry->lines->where('account_class', ConsolidationAccount::EQUITY)) ?: $named;
            $counts = $about === [] || array_intersect($about, $companyIds) !== [];
            $in = $counts ? [...$in, $entry] : $in;

            if (in_array((int) $entry->id, $turned, true)) {
                continue;
            }

            foreach (array_diff($counts ? $named : $about, $companyIds) as $company) {
                $one = Reason::of($counts ? 'entry_names_one_that_is_not_there' : 'entry_left_out', [
                    'number' => (int) $entry->number, 'amount' => (string) $entry->lines->reduce(
                        static fn (BigDecimal $sum, ConsolidationAdjustmentLine $line): BigDecimal => $sum->plus((string) $line->debit), BigDecimal::zero(),
                    )->strippedOfTrailingZeros(), 'currency' => (string) $entry->currency_code, 'company' => $company,
                ]);

                if ($counts || $entry->kind !== ConsolidationAdjustment::INVESTMENT) {
                    $wrong[$company][] = $one;
                } else {
                    $waits[] = $one;
                }
            }
        }

        return [$in, $waits, $wrong];
    }

    /**
     * The entries that were reversed and the ones that reverse them. Together they do nothing.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @return list<int>
     */
    public static function turned(iterable $entries): array
    {
        $turned = [];

        foreach ($entries as $entry) {
            if ($entry->reverses_id !== null) {
                array_push($turned, (int) $entry->id, (int) $entry->reverses_id);
            }
        }

        return $turned;
    }

    /**
     * @param  Collection<int, ConsolidationAdjustmentLine>  $lines
     * @return list<int>
     */
    private static function companiesOn(Collection $lines): array
    {
        return $lines->pluck('company_id')->filter()->map(intval(...))->unique()->values()->all();
    }

    /**
     * The companies whose purchase an entry takes out: the ones whose equity it names. One that names no
     * company there was entered for whichever it does name.
     *
     * @return list<int>
     */
    public static function bought(ConsolidationAdjustment $entry): array
    {
        return $entry->kind === ConsolidationAdjustment::INVESTMENT
            ? self::companiesOn($entry->lines->where('account_class', ConsolidationAccount::EQUITY)) ?: self::companiesOn($entry->lines)
            : [];
    }

    /**
     * What the entries do to the net worth and the result of one company, for whoever shares in it.
     *
     * Whose they are is said by the lines of equity and of the result, whatever day they are of: a cost
     * entered last year has lessened the net worth since. What was paid for the company itself is the
     * group's own affair. What the company paid for another is not: its net worth is without those
     * shares, because the other one stands in the report by itself.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @return array{net_worth: list<array{0: int, 1: BigDecimal, 2: string}>, result: list<array{0: int, 1: BigDecimal, 2: string}>} each with the entry it is of, and its day
     */
    public static function about(iterable $entries, int $company, string $from): array
    {
        $found = ['net_worth' => [], 'result' => []];

        foreach ($entries as $entry) {
            $bought = self::bought($entry);

            if (in_array($company, $bought, true)) {
                continue;
            }

            $byBalances = $bought !== [] || self::onlyIts($entry, $company);
            $isOfThePeriod = $entry->effective_on->toDateString() >= $from;
            $worth = $result = BigDecimal::zero();

            foreach ($entry->lines->where('company_id', $company) as $line) {
                $net = BigDecimal::of((string) $line->debit)->minus((string) $line->credit);

                if (in_array($line->account_class, ConsolidationAccount::BALANCES, true)) {
                    $worth = $byBalances ? $worth->plus($net) : $worth;
                } else {
                    $worth = $worth->minus($net);
                    $result = $isOfThePeriod && $line->account_class !== ConsolidationAccount::EQUITY ? $result->minus($net) : $result;
                }
            }

            foreach (['net_worth' => $worth, 'result' => $result] as $what => $sum) {
                $found[$what] = $sum->isZero() ? $found[$what] : [...$found[$what], [(int) $entry->id, $sum, $entry->effective_on->toDateString()]];
            }
        }

        return $found;
    }

    /**
     * What entries do to the net worth without saying whose it is. It counts for the group's own owners.
     *
     * @param  iterable<ConsolidationAdjustment>  $entries
     * @return list<int> their numbers
     */
    public static function ofNobody(iterable $entries): array
    {
        $found = [];

        foreach ($entries as $entry) {
            $lines = $entry->lines->whereNotIn('account_class', ConsolidationAccount::BALANCES)->whereNull('company_id');
            $net = $lines->reduce(static fn (BigDecimal $sum, ConsolidationAdjustmentLine $line): BigDecimal => $sum->plus((string) $line->debit)->minus((string) $line->credit), BigDecimal::zero());
            $named = self::companiesOn($entry->lines);

            if (self::bought($entry) === [] && ! $net->isZero() && ! (count($named) === 1 && self::onlyIts($entry, $named[0]))) {
                $found[] = (int) $entry->number;
            }
        }

        return $found;
    }

    /** Whether an entry says by its balances alone that it is about one company, and names it on every one of them. */
    private static function onlyIts(ConsolidationAdjustment $entry, int $company): bool
    {
        $isBalance = static fn (ConsolidationAdjustmentLine $line): bool => in_array($line->account_class, ConsolidationAccount::BALANCES, true);

        return $entry->lines->every(static fn (ConsolidationAdjustmentLine $line): bool => $isBalance($line) ? (int) $line->company_id === $company : $line->company_id === null);
    }

    /**
     * @param  ConsolidationAdjustmentLine  $as  the line that says which account it is on
     * @return array{0: Place, 1: BigDecimal}
     */
    private static function stated(ConsolidationAdjustmentLine $line, ConsolidationAdjustmentLine $as, Placing $placing, bool $isOfThePeriod): array
    {
        $net = BigDecimal::of((string) $line->debit)->minus((string) $line->credit);

        if (! $isOfThePeriod && in_array($as->account_class, ConsolidationAccount::FLOWS, true)) {
            return [Placing::own('earlier_results', ConsolidationAccount::EQUITY), $net->negated()];
        }

        $place = $placing->ofLine($as);

        return [$place, $net->multipliedBy($place->sign())];
    }
}
