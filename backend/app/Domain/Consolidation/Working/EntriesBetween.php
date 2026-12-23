<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use Brick\Math\BigDecimal;
use Illuminate\Support\Collection;

/**
 * What approved entries of the group take out of what two of its companies hold with each other. Each
 * line counts once, as far as there is something to set it against.
 *
 * An entry is about two companies where it names both. One that names a single company may be about a
 * customer who does not pay, or only move an amount to another line, so it counts where it can hardly
 * be anything else: what was paid for a company, and a result that goes to the equity, as a dividend
 * that was received does.
 */
final class EntriesBetween
{
    /** Kinds that are about something else, whichever companies they name. */
    private const ABOUT_SOMETHING_ELSE = [ConsolidationAdjustment::UNREALISED, ConsolidationAdjustment::FAIR_VALUE];

    /** The side that takes something off an account of each class. Equity takes up what is left over, so no entry is held to it. */
    private const TAKES_OFF = [
        ConsolidationAccount::ASSET => -1, ConsolidationAccount::LIABILITY => 1, ConsolidationAccount::INCOME => 1,
        ConsolidationAccount::COST_OF_SALES => -1, ConsolidationAccount::EXPENSE => -1,
    ];

    /** @var array<int, array{number: int, companies: list<int>, is_investment: bool, goes_to_the_equity: bool, is_about_something_else: bool, stays_in_its_section: bool, takes_out_a_sale: bool}> */
    private array $entries = [];

    /** @var list<array{entry: int, code: string, class: string, side: int, company: int|null, left: BigDecimal}> */
    private array $lines = [];

    /** @var array<string, array<int, int>> the two companies => the numbers of entries that do not name both */
    private array $passedOver = [];

    /** @param  iterable<ConsolidationAdjustment>  $entries  approved, in force in this report and not turned round */
    public function __construct(iterable $entries, Placing $placing, string $from)
    {
        foreach ($entries as $entry) {
            $classes = $entry->lines->pluck('account_class')->unique()->values()->all();
            $this->entries[(int) $entry->id] = [
                'number' => (int) $entry->number,
                'companies' => $entry->lines->pluck('company_id')->filter()->map(intval(...))->unique()->sort()->values()->all(),
                'is_investment' => $entry->kind === ConsolidationAdjustment::INVESTMENT,
                'goes_to_the_equity' => self::goesToTheEquity($classes),
                'is_about_something_else' => in_array($entry->kind, self::ABOUT_SOMETHING_ELSE, true),
                'stays_in_its_section' => count($classes) === 1,
                'takes_out_a_sale' => self::takesOutASale($entry->lines),
            ];

            foreach ($entry->lines as $line) {
                $place = $placing->ofLine($line);
                $isFlow = in_array($line->account_class, ConsolidationAccount::FLOWS, true);
                $net = BigDecimal::of((string) $line->debit)->minus((string) $line->credit);

                // What an entry says of the result of an earlier period is in the net worth by now. One on
                // no account of this report takes nothing off any.
                if ($place->isPlaced && (! $isFlow || $entry->effective_on->toDateString() >= $from)) {
                    $this->lines[] = [
                        'entry' => (int) $entry->id, 'code' => (string) $place->code, 'class' => (string) $line->account_class, 'side' => $net->getSign(),
                        'company' => $line->company_id === null ? null : (int) $line->company_id, 'left' => $net->abs(),
                    ];
                }
            }
        }
    }

    /**
     * An amount that one company holds with another, less what the lines that name this company, or
     * none, take off it.
     */
    public function off(BigDecimal $amount, string $code, int $company, int $other, ?int $named): BigDecimal
    {
        foreach ($this->lines as $position => $line) {
            if ($amount->isZero() || $line['code'] !== $code || $line['company'] !== $named || $line['side'] !== -$amount->getSign() || $line['left']->isZero()
                || ! $this->isBetween($this->entries[$line['entry']], $company, $other)) {
                continue;
            }

            $less = $line['left']->isGreaterThan($amount->abs()) ? $amount->abs() : $line['left'];
            $this->lines[$position]['left'] = $line['left']->minus($less);
            $amount = $amount->minus($less->multipliedBy($amount->getSign()));
        }

        return $amount;
    }

    /** Remembers the entries that could have taken this off and do not say that they are about the two. */
    public function passOver(BigDecimal $left, string $code, int $company, int $other): void
    {
        foreach ($this->lines as $line) {
            $entry = $this->entries[$line['entry']];

            if ($line['code'] === $code && $line['side'] === -$left->getSign() && ! $entry['stays_in_its_section'] && ! $entry['is_about_something_else']
                && array_diff($entry['companies'], [$company, $other]) === [] && ! $this->isBetween($entry, $company, $other)) {
                $this->passedOver[min($company, $other).':'.max($company, $other)][$entry['number']] = $entry['number'];
            }
        }
    }

    /** @return list<array{code: string, with: array<string, scalar|null>}> */
    public function notAboutBoth(): array
    {
        $said = [];

        foreach ($this->passedOver as $pair => $numbers) {
            [$company, $other] = array_map(intval(...), explode(':', $pair));
            sort($numbers);
            $said[] = Reason::of('entries_do_not_name_both', ['company' => $company, 'other' => $other, 'numbers' => implode(',', $numbers)]);
        }

        return $said;
    }

    /**
     * What entries that name several companies take off their accounts and nothing was found for. An
     * entry inside one section leaves it at what it was, so it cannot take too much. What was earned or
     * spent is asked about only where an entry takes out both: a line that is alone there holds the
     * difference that currencies made.
     *
     * @return list<array{number: int, companies: list<int>, code: string, section: string, company: int|null, left: BigDecimal}>
     */
    public function setAgainstNothing(): array
    {
        $found = [];

        foreach ($this->lines as $line) {
            $entry = $this->entries[$line['entry']];
            $isAsked = in_array($line['class'], ConsolidationAccount::BALANCES, true) || ($entry['takes_out_a_sale'] && $line['company'] !== null);

            if ($isAsked && count($entry['companies']) > 1 && ! $entry['is_investment'] && ! $entry['is_about_something_else'] && ! $entry['stays_in_its_section']
                && $line['side'] === (self::TAKES_OFF[$line['class']] ?? null) && ! $line['left']->isZero()) {
                $found[] = [
                    'number' => $entry['number'], 'companies' => $entry['companies'], 'code' => $line['code'], 'section' => Sections::of($line['class']),
                    'company' => $line['company'], 'left' => $line['left'],
                ];
            }
        }

        return $found;
    }

    /** @param  array{companies: list<int>, is_investment: bool, goes_to_the_equity: bool, is_about_something_else: bool}  $entry */
    private function isBetween(array $entry, int $company, int $other): bool
    {
        $named = count(array_intersect([$company, $other], $entry['companies']));

        return ! $entry['is_about_something_else'] && ($named === 2 || ($named === 1 && ($entry['is_investment'] || $entry['goes_to_the_equity'])));
    }

    /** @param  list<string>  $classes */
    private static function goesToTheEquity(array $classes): bool
    {
        return in_array(ConsolidationAccount::EQUITY, $classes, true) && array_intersect(ConsolidationAccount::FLOWS, $classes) !== []
            && array_intersect(ConsolidationAccount::BALANCES, $classes) === [];
    }

    /**
     * Whether an entry takes out what one earned and what it cost another.
     *
     * @param  Collection<int, ConsolidationAdjustmentLine>  $lines
     */
    private static function takesOutASale(Collection $lines): bool
    {
        $takesOff = static fn (string ...$classes): bool => $lines->contains(static fn (ConsolidationAdjustmentLine $line): bool => in_array($line->account_class, $classes, true)
            && BigDecimal::of((string) $line->debit)->minus((string) $line->credit)->getSign() === self::TAKES_OFF[$line->account_class]);

        return $takesOff(ConsolidationAccount::INCOME) && $takesOff(ConsolidationAccount::COST_OF_SALES, ConsolidationAccount::EXPENSE);
    }
}
