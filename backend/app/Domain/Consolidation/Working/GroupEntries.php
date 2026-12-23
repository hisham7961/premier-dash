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
    /** @param  iterable<ConsolidationAdjustment>  $entries  approved, and in force by the last day */
    public function into(Sheet $sheet, iterable $entries, Placing $placing, string $from): void
    {
        foreach ($entries as $entry) {
            foreach ($entry->lines as $line) {
                [$place, $amount] = self::stated($line, $placing, $entry->effective_on->toDateString() >= $from);

                $sheet->add($place, new Part(
                    ConsolidationRunPart::ADJUSTMENTS, Part::ENTRY, $line->company_id === null ? null : (int) $line->company_id,
                    currency: (string) $entry->currency_code, local: $amount, rate: BigDecimal::one(), amount: $amount, entry: (int) $entry->id,
                ));
            }
        }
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

    /** @return array{0: Place, 1: BigDecimal} */
    private static function stated(ConsolidationAdjustmentLine $line, Placing $placing, bool $isOfThePeriod): array
    {
        $net = BigDecimal::of((string) $line->debit)->minus((string) $line->credit);

        if (! $isOfThePeriod && in_array($line->account_class, ConsolidationAccount::FLOWS, true)) {
            return [Placing::own('earlier_results', ConsolidationAccount::EQUITY), $net->negated()];
        }

        $place = $placing->ofCode((string) $line->account_code, (string) $line->account_class);

        return [$place, $net->multipliedBy($place->sign())];
    }
}
