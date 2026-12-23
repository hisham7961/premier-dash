<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Domain\Money\CurrencyPrecision;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;

/**
 * What companies of the group still hold with each other once the verified dealings are out and the
 * group's own entries are in: what is owed on documents nobody verified, a loan, a dividend, interest,
 * what one put into another.
 *
 * It is asked of the ledgers, by the contact on each line, and set against what approved entries took
 * out of the same account of the group between the same two. Whatever is left is named with its amount,
 * at the rate it stands in the report at. What is with a contact that may be one of several companies
 * is named too, and no entry is set against it.
 */
final class StillInside
{
    /** @var list<array{code: string, side: int, companies: list<int>, company: int|null, left: BigDecimal}> */
    private array $entered = [];

    /**
     * @param  array<int, Taken>  $taken  the companies in the lines of the report
     */
    public function __construct(private readonly array $taken, private readonly Rates $rates, private readonly Placing $placing) {}

    /** @param  iterable<ConsolidationAdjustment>  $entries  approved, in force in this report and not turned round */
    public function entered(iterable $entries, string $from): self
    {
        foreach ($entries as $entry) {
            $about = $entry->lines->pluck('company_id')->filter()->map(intval(...))->unique()->values()->all();

            foreach ($entry->lines as $line) {
                $place = $this->placing->ofLine($line);
                $isFlow = in_array($line->account_class, ConsolidationAccount::FLOWS, true);
                $net = BigDecimal::of((string) $line->debit)->minus((string) $line->credit);

                // What an entry says of the result of an earlier period is in the net worth by now. One on
                // no account of this report takes nothing off any.
                if ($place->isPlaced && (! $isFlow || $entry->effective_on->toDateString() >= $from)) {
                    $this->entered[] = [
                        'code' => (string) $place->code, 'side' => $net->getSign(), 'companies' => $about,
                        'company' => $line->company_id === null ? null : (int) $line->company_id, 'left' => $net->abs(),
                    ];
                }
            }
        }

        return $this;
    }

    /**
     * @param  list<Held>  $held
     * @return array<int, list<array{code: string, with: array<string, scalar|null>}>> by the company in whose books it stands
     */
    public function named(array $held, TakenOut $out, string $to): array
    {
        $found = [];

        foreach ($held as $one) {
            $place = $this->placing->of($one->company, $one->account);

            if ($place === null || $place->class === null) {
                continue;
            }

            [$local, $amount] = $this->left($one, $place, $out, $to);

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
        $named = [];

        foreach ($found as ['of' => $one, 'section' => $section, 'lines' => $lines]) {
            [$amount, $currency] = $this->together($one, $lines);

            if ($amount !== null) {
                $named[$one->company][] = Reason::of($one->other !== null ? 'still_inside' : 'may_be_inside', [
                    'company' => $one->company, ...$one->other !== null ? ['other' => $one->other] : ['contact' => $one->contact],
                    'section' => $section, 'amount' => $amount, 'currency' => $currency,
                ]);
            }
        }

        return $named;
    }

    /**
     * What is left of one account, in the currency of the books and in that of the group, by the share
     * that is in the report.
     *
     * @return array{0: BigDecimal, 1: Total}
     */
    private function left(Held $one, Place $place, TakenOut $out, string $to): array
    {
        $taken = $this->taken[$one->company];
        $other = $one->other === null ? $taken : $this->taken[$one->other];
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
     * @param  array<string, array{place: Place, local: BigDecimal, amount: Total}>  $lines
     * @return array{0: string|null, 1: string}
     */
    private function together(Held $one, array $lines): array
    {
        $group = $this->rates->group();
        $sum = $local = $gross = BigDecimal::zero();
        $isKnown = true;

        foreach ($lines as ['place' => $place, 'local' => $net, 'amount' => $total]) {
            $amount = $total->amount();
            $local = $local->plus($net->multipliedBy($place->sign()));

            if ($amount === null) {
                $isKnown = false;

                continue;
            }

            $left = $one->other === null ? $amount : $this->afterEntries($amount, $place, $one->company, $one->other);
            $left = $left->toScale(CurrencyPrecision::for($group), RoundingMode::HalfUp)->multipliedBy($place->sign());
            $sum = $sum->plus($left);
            $gross = $left->isPositive() ? $gross->plus($left) : $gross;
        }

        return match (true) {
            // Without a rate nobody can set it against an entry, so it is named as the books have it.
            ! $isKnown => $local->isZero() ? [null, $group] : [(string) $local, $one->account->currency],
            ! $sum->isZero() => [(string) $sum, $group],
            // Two lines that make up for each other are both still there.
            $gross->isPositive() => [(string) $gross, $group],
            default => [null, $group],
        };
    }

    /** What entries took off the same account between the same two is not left, and counts once. */
    private function afterEntries(BigDecimal $amount, Place $place, int $company, int $other): BigDecimal
    {
        foreach ([$company, $other, null] as $named) {
            foreach ($this->entered as $position => $line) {
                if ($amount->isZero() || $line['code'] !== $place->code || $line['company'] !== $named || $line['side'] !== -$amount->getSign() || $line['left']->isZero()
                    || ($named === null && array_intersect($line['companies'], [$company, $other]) === [])) {
                    continue;
                }

                $less = $line['left']->isGreaterThan($amount->abs()) ? $amount->abs() : $line['left'];
                $this->entered[$position]['left'] = $line['left']->minus($less);
                $amount = $amount->minus($less->multipliedBy($amount->getSign()));
            }
        }

        return $amount;
    }
}
