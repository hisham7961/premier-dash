<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Domain\Money\CurrencyPrecision;
use App\Models\ConsolidationAccount;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What companies of the group still hold with each other once the verified dealings are out and the
 * group's own entries are in: what is owed on documents nobody verified, a loan, a dividend, interest,
 * what one put into another. And what an entry goes on taking out though it is not there any more.
 *
 * It is asked of the ledgers, by the contact on each line, and set against what approved entries took
 * out of the same account of the group between the same two. Whatever is left is named with its amount,
 * at the rate it stands in the report at. What is with a contact that may be one of several companies
 * is named too, and no entry is set against it.
 *
 * Of a company that is only influenced the report holds a share of the result and none of the accounts,
 * so a sale to it, a loan and interest stand. What it paid out of its results does not, because they are
 * in the report already.
 */
final class StillInside
{
    /** @var array<string, true> company:other:account the books of the one name the other on */
    private array $dealtOn = [];

    /** @var array<string, true> accounts of the group on which something has no figure, for want of a rate */
    private array $notKnown = [];

    /**
     * @param  array<int, Taken>  $taken  the companies in the lines of the report
     */
    public function __construct(private readonly array $taken, private readonly Rates $rates, private readonly Placing $placing, private readonly EntriesBetween $entries) {}

    /**
     * @param  list<Held>  $held
     * @return array<int, list<array{code: string, with: array<string, scalar|null>}>> by the company in whose books it stands
     */
    public function named(array $held, TakenOut $out, string $to): array
    {
        $named = [];
        $this->dealtOn += $out->dealtOn;

        foreach ($this->left($held, $out, $to) as ['of' => $one, 'section' => $section, 'amount' => $amount, 'currency' => $currency]) {
            $named[$one->company][] = Reason::of($one->other !== null ? 'still_inside' : 'may_be_inside', [
                'company' => $one->company, ...$one->other !== null ? ['other' => $one->other] : ['contact' => $one->contact],
                'section' => $section, 'amount' => $amount, 'currency' => $currency,
            ]);
        }

        return $named;
    }

    /**
     * What companies in the lines earned on no invoice from one that is only influenced, and which may
     * have been paid out of what that one earned.
     *
     * The other one's books say so where its equity went down by an entry that names the receiver. Until
     * an entry of the group takes some of it out the report is not complete. Otherwise nobody can tell it
     * from interest, and it is said beside the figures.
     *
     * @param  list<Held>  $held
     * @param  array<string, true>  $paidOut  receiver:payer
     * @return array{0: array<int, list<array{code: string, with: array<string, scalar|null>}>>, 1: list<array{code: string, with: array<string, scalar|null>}>} by the company in whose books it stands, and beside the figures
     */
    public function earnedTwice(array $held, array $paidOut, string $to): array
    {
        $wrong = $notes = [];

        foreach ($this->left($held, new TakenOut, $to) as ['of' => $one, 'section' => $section, 'amount' => $amount, 'currency' => $currency, 'is_all' => $isAll]) {
            $with = ['company' => $one->company, 'other' => $one->other, 'section' => $section, 'amount' => $amount, 'currency' => $currency];

            if ($isAll && isset($paidOut[$one->company.':'.$one->other])) {
                $wrong[$one->company][] = Reason::of('paid_out_of_its_equity', $with);
            } else {
                $notes[] = Reason::of('may_be_paid_out', $with);
            }
        }

        return [$wrong, $notes];
    }

    /**
     * What entries take out beyond what the two still hold: a loan that was paid back, or a dealing that
     * somebody verified since. Where the books of the one name the other on that account, the report is
     * wrong by the amount. Where they never do nobody can tell, because a line without a contact is not
     * found, and then somebody has to look at the entry.
     *
     * @return array{0: array<int, list<array{code: string, with: array<string, scalar|null>}>>, 1: list<array{code: string, with: array<string, scalar|null>}>} by the company in whose books it was, and beside the figures
     */
    public function takenTooMuch(): array
    {
        $group = $this->rates->group();
        $over = $unsure = [];

        foreach ($this->entries->setAgainstNothing(CurrencyPrecision::for($group)) as $line) {
            if (isset($this->notKnown[$line['code']]) || array_diff($line['companies'], array_keys($this->taken)) !== []) {
                continue;
            }

            $company = $this->inWhoseBooks($line);
            $key = implode('|', [$line['number'], $line['section'], $company]);
            $over[$key] ??= ['amount' => BigDecimal::zero(), 'in' => $company] + $line;
            $over[$key]['amount'] = $over[$key]['amount']->plus($line['left']);
        }

        $order = array_flip(Sections::ALL);
        uasort($over, static fn (array $a, array $b): int => [$a['number'], $order[$a['section']]] <=> [$b['number'], $order[$b['section']]]);
        $wrong = $named = [];

        foreach ($over as ['number' => $number, 'section' => $section, 'companies' => $companies, 'in' => $company, 'amount' => $amount]) {
            // An entry is written to the last place of the currency and what stands in the books is not, so
            // half a place more is still the same amount.
            $amount = $amount->toScale(CurrencyPrecision::for($group), RoundingMode::HalfDown);

            if ($amount->isZero()) {
                continue;
            }

            if ($company === null) {
                $unsure[] = $number;
            } else {
                $named[] = $number;
                $wrong[$company][] = Reason::of('entry_takes_too_much', [
                    'number' => $number, 'amount' => (string) $amount, 'currency' => $group, 'section' => $section, 'companies' => implode(',', $companies),
                ]);
            }
        }

        $unsure = array_unique(array_diff($unsure, $named));

        return [$wrong, $unsure === [] ? [] : [Reason::of('entries_set_against_nothing', ['numbers' => implode(',', $unsure)])]];
    }

    /**
     * The company whose books say that it dealt with another one of the entry on this account, the one the
     * line names before any other. Null where none does.
     *
     * @param  array{companies: list<int>, code: string, company: int|null}  $line
     */
    private function inWhoseBooks(array $line): ?int
    {
        foreach (array_unique([...$line['company'] === null ? [] : [$line['company']], ...$line['companies']]) as $company) {
            foreach (array_diff($line['companies'], [$company]) as $other) {
                if (isset($this->dealtOn[$company.':'.$other.':'.$line['code']])) {
                    return $company;
                }
            }
        }

        return null;
    }

    /**
     * What is left for each two companies under each section, once the pairs and the entries are out.
     *
     * @param  list<Held>  $held
     * @return list<array{of: Held, section: string, amount: string, currency: string, is_all: bool}> `is_all` where no entry took anything off it
     */
    private function left(array $held, TakenOut $out, string $to): array
    {
        $found = [];

        foreach ($held as $one) {
            $place = $this->placing->of($one->company, $one->account);

            if ($place === null || $place->class === null) {
                continue;
            }

            if ($one->other !== null) {
                $this->dealtOn[$one->company.':'.$one->other.':'.$place->code] = true;
            }

            [$local, $amount] = $this->standing($one, $place, $out, $to);

            if ($local->isZero()) {
                continue;
            }

            $key = implode('|', [$one->company, $one->with, $place->section]);
            $found[$key] ??= ['of' => $one, 'section' => $place->section, 'lines' => []];
            $found[$key]['lines'][$place->line] ??= ['place' => $place, 'local' => BigDecimal::zero(), 'amount' => Total::nought()];
            $line = &$found[$key]['lines'][$place->line];
            $line['local'] = $line['local']->plus($local);
            $line['amount'] = $line['amount']->plus($amount);
            unset($line);
        }

        // By whom it is with, and then in the order a report is read.
        $order = array_flip(Sections::ALL);
        uasort($found, static fn (array $a, array $b): int => [$a['of']->with, $order[$a['section']]] <=> [$b['of']->with, $order[$b['section']]]);
        $left = [];

        foreach ($this->afterEntries($found) as ['of' => $one, 'section' => $section, 'lines' => $lines]) {
            [$amount, $currency, $isAll] = $this->together($one, $lines);

            if ($amount !== null) {
                $left[] = ['of' => $one, 'section' => $section, 'amount' => $amount, 'currency' => $currency, 'is_all' => $isAll];
            }
        }

        return $left;
    }

    /**
     * What one account holds once the pairs are out, in the currency of the books and in that of the
     * group, by the share that is in the report.
     *
     * @return array{0: BigDecimal, 1: Total}
     */
    private function standing(Held $one, Place $place, TakenOut $out, string $to): array
    {
        $taken = $this->taken[$one->company];
        // One that is not in the lines takes nothing off the share: all of it stands in the books of this one.
        $other = $this->taken[$one->other ?? $one->company] ?? $taken;
        $sum = BigDecimal::zero();
        $total = Total::nought();
        $add = static function (BigDecimal $net, Rate $rate, BigDecimal $share) use (&$sum, &$total): void {
            $sum = $sum->plus($net);
            $total = $total->plus($rate->value === null
                ? new Total(BigDecimal::zero(), $rate->missing)
                : new Total($net->multipliedBy($rate->value)->multipliedBy(Taken::ofHundred($share))));
        };

        if (in_array($place->class, ConsolidationAccount::BALANCES, true)) {
            $net = $one->account->closing->minus($one->isOwed ? $out->of($one->company, $one->with, $one->account) : 0);
            $add($net, $this->rates->closing($taken->company, $taken->currency), Eliminations::share($taken, $other));

            return [$sum, $total];
        }

        $isFlow = $place->class !== ConsolidationAccount::EQUITY;
        $since = max($taken->from, $other->from);

        foreach ($one->days as $day => $net) {
            if (! $isFlow) {
                $add($net, $this->rates->equity($taken, $day), Eliminations::share($taken, $other));
            } elseif ($day >= $since && $day <= $to) {
                $add($net, $this->rates->flow($taken, $day), Eliminations::share($taken, $other, $day));
            }
        }

        return [$sum, $total];
    }

    /**
     * What the lines of one section come to after the entries of the group, as it reads in the report.
     *
     * @param  array<string, array{place: Place, local: BigDecimal, amount: Total, left: BigDecimal|null}>  $lines
     * @return array{0: string|null, 1: string, 2: bool} the amount, its currency, and whether no entry took anything off it
     */
    private function together(Held $one, array $lines): array
    {
        $group = $this->rates->group();
        $sum = $local = $gross = BigDecimal::zero();
        $isKnown = $isAll = true;

        foreach ($lines as ['place' => $place, 'local' => $net, 'amount' => $total, 'left' => $left]) {
            $local = $local->plus($net->multipliedBy($place->sign()));

            if ($left === null) {
                $isKnown = false;

                continue;
            }

            $isAll = $isAll && $left->isEqualTo($total->amount());
            $left = $left->toScale(CurrencyPrecision::for($group), RoundingMode::HalfUp)->multipliedBy($place->sign());
            $sum = $sum->plus($left);
            $gross = $left->isPositive() ? $gross->plus($left) : $gross;
        }

        return match (true) {
            // Without a rate nobody can set it against an entry, so it is named as the books have it.
            ! $isKnown => $local->isZero() ? [null, $group, $isAll] : [(string) $local, $one->account->currency, $isAll],
            ! $sum->isZero() => [(string) $sum, $group, $isAll],
            // Two lines that make up for each other are both still there.
            $gross->isPositive() => [(string) $gross, $group, $isAll],
            default => [null, $group, $isAll],
        };
    }

    /**
     * Every amount with what the entries leave of it. A line of an entry goes first against what stands in
     * the books of the company it names, then against what the other one has there, and one that names no
     * company comes last. So what two companies lent each other on one account is told apart.
     *
     * @param  array<string, array{of: Held, section: string, lines: array<string, array{place: Place, local: BigDecimal, amount: Total}>}>  $found
     * @return array<string, array{of: Held, section: string, lines: array<string, array{place: Place, local: BigDecimal, amount: Total, left: BigDecimal|null}>}> `left` is null where a rate is missing
     */
    private function afterEntries(array $found): array
    {
        foreach ($found as $key => ['lines' => $lines]) {
            foreach ($lines as $at => ['place' => $place, 'amount' => $amount]) {
                $found[$key]['lines'][$at]['left'] = $left = $amount->amount();
                $this->notKnown += $left === null ? [(string) $place->code => true] : [];
            }
        }

        foreach ([static fn (Held $one): ?int => $one->company, static fn (Held $one): ?int => $one->other, static fn (): ?int => null] as $named) {
            foreach ($found as $key => ['of' => $one, 'lines' => $lines]) {
                foreach ($one->other === null ? [] : $lines as $at => ['place' => $place, 'left' => $left]) {
                    $found[$key]['lines'][$at]['left'] = $left === null ? null : $this->entries->off($left, (string) $place->code, $one->company, $one->other, $named($one));
                }
            }
        }

        foreach ($found as ['of' => $one, 'lines' => $lines]) {
            foreach ($one->other === null ? [] : $lines as ['place' => $place, 'left' => $left]) {
                if ($left !== null && ! $left->toScale(CurrencyPrecision::for($this->rates->group()), RoundingMode::HalfUp)->isZero()) {
                    $this->entries->passOver($left, (string) $place->code, $one->company, $one->other);
                }
            }
        }

        return $found;
    }
}
