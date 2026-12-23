<?php

declare(strict_types=1);

namespace App\Domain\Consolidation\Working;

use App\Domain\Consolidation\Reason;
use App\Models\ConsolidationAccount;
use App\Models\ConsolidationAdjustment;
use App\Models\ConsolidationAdjustmentLine;
use Brick\Math\BigDecimal;
use Brick\Math\RoundingMode;
use Illuminate\Support\Collection;

/**
 * What approved entries of the group take out of what two of its companies hold with each other. What
 * an entry says of one account and one company counts once, as far as there is something to set it
 * against.
 *
 * An entry is about two companies where it names both. One that names a single company may be about a
 * customer who does not pay, or only move an amount to another line, so it counts where it can hardly
 * be anything else: what was paid for a company, and a result that goes to the equity, as a dividend
 * that was received does. An entry that only moves an amount, a loan to the line of what is owed for
 * long, takes nothing out: it is still in the sum.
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

    /** @var array<int, array{number: int, companies: list<int>, is_investment: bool, goes_to_the_equity: bool, is_about_something_else: bool}> */
    private array $entries = [];

    /** @var array<string, array{entry: int, code: string, class: string, company: int|null, leaves_the_sum: bool, says: BigDecimal, left: BigDecimal}> `says` is debit less credit, and `left` what of it has been set against nothing yet */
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
            ];
            $even = self::evenSides($entry->lines);

            foreach ($entry->lines as $line) {
                $place = $placing->ofLine($line);
                $isFlow = in_array($line->account_class, ConsolidationAccount::FLOWS, true);
                $isBetweenTwo = $even[self::sideOf($line)] ?? null;

                // What an entry says of the result of an earlier period is in the net worth by now. One on
                // no account of this report takes nothing off any, and neither does what is only moved.
                if ($place->isPlaced && $isBetweenTwo !== false && (! $isFlow || $entry->effective_on->toDateString() >= $from)) {
                    $key = implode('|', [$entry->id, $place->code, $line->company_id]);
                    $says = ($this->lines[$key]['says'] ?? BigDecimal::zero())->plus((string) $line->debit)->minus((string) $line->credit);
                    $this->lines[$key] = [
                        'entry' => (int) $entry->id, 'code' => (string) $place->code, 'class' => (string) $line->account_class,
                        'company' => $line->company_id === null ? null : (int) $line->company_id,
                        'leaves_the_sum' => $isBetweenTwo === true, 'says' => $says, 'left' => $says,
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
        foreach ($this->lines as $key => $line) {
            if ($amount->isZero() || $line['code'] !== $code || $line['company'] !== $named || $line['left']->getSign() !== -$amount->getSign()
                || ! self::isBetween($this->entries[$line['entry']], $line['class'], $company, $other)) {
                continue;
            }

            $less = $line['left']->abs()->isGreaterThan($amount->abs()) ? $amount : $line['left']->negated();
            $this->lines[$key]['left'] = $line['left']->plus($less);
            $amount = $amount->minus($less);
        }

        return $amount;
    }

    /** Remembers the entries that could have taken this off and do not say that they are about the two. */
    public function passOver(BigDecimal $left, string $code, int $company, int $other): void
    {
        foreach ($this->lines as $line) {
            $entry = $this->entries[$line['entry']];

            if ($line['code'] === $code && $line['left']->getSign() === -$left->getSign() && ! $entry['is_investment'] && ! $entry['is_about_something_else']
                && array_diff($entry['companies'], [$company, $other]) === [] && ! self::isBetween($entry, $line['class'], $company, $other)) {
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
     * What entries that name several companies take off their accounts and nothing was found for. Of what
     * was earned and spent it is asked where a line names a company, and not where all of it is what the
     * two amounts owed differ by, which is what currencies made of them.
     *
     * @param  int  $places  the last place of the currency; less than half of it is nothing
     * @return list<array{number: int, companies: list<int>, code: string, section: string, company: int|null, left: BigDecimal}>
     */
    public function setAgainstNothing(int $places): array
    {
        $over = $found = [];

        foreach ($this->lines as $line) {
            $entry = $this->entries[$line['entry']];

            if (count($entry['companies']) > 1 && ! $entry['is_investment'] && ! $entry['is_about_something_else'] && ! $line['leaves_the_sum']
                && $line['left']->getSign() === (self::TAKES_OFF[$line['class']] ?? null) && ! self::rounded($line['left'], $places)->isZero()) {
                $over[$line['entry']][] = $line;
            }
        }

        foreach ($over as $entry => $lines) {
            $isADealing = self::isEarnedAndSpent($lines) || ! $this->isWhatCurrenciesMade($entry, $places);

            foreach ($lines as $line) {
                if (in_array($line['class'], ConsolidationAccount::BALANCES, true) || ($isADealing && $line['company'] !== null)) {
                    $found[] = [
                        'number' => $this->entries[$entry]['number'], 'companies' => $this->entries[$entry]['companies'], 'code' => $line['code'],
                        'section' => Sections::of($line['class']), 'company' => $line['company'], 'left' => $line['left']->abs(),
                    ];
                }
            }
        }

        return $found;
    }

    /**
     * Whether an entry has taken off too much of what one earned and of what another spent.
     *
     * @param  list<array{class: string, company: int|null}>  $lines
     */
    private static function isEarnedAndSpent(array $lines): bool
    {
        $of = array_column(array_filter($lines, static fn (array $line): bool => $line['company'] !== null), 'class');

        return in_array(ConsolidationAccount::INCOME, $of, true) && array_intersect([ConsolidationAccount::COST_OF_SALES, ConsolidationAccount::EXPENSE], $of) !== [];
    }

    /** Whether what an entry has over on income and costs makes up for what its lines on assets and debts differ by. */
    private function isWhatCurrenciesMade(int $entry, int $places): bool
    {
        $sum = BigDecimal::zero();

        foreach ($this->lines as $line) {
            if ($line['entry'] === $entry) {
                $sum = $sum->plus(match (true) {
                    in_array($line['class'], ConsolidationAccount::BALANCES, true) => $line['says'],
                    $line['class'] !== ConsolidationAccount::EQUITY && $line['company'] !== null => self::rounded($line['left'], $places),
                    default => 0,
                });
            }
        }

        return $sum->isZero();
    }

    /**
     * Whether an entry is about what one company has on an account of this class in its books with another.
     *
     * @param  array{companies: list<int>, is_investment: bool, goes_to_the_equity: bool, is_about_something_else: bool}  $entry
     */
    private static function isBetween(array $entry, string $class, int $company, int $other): bool
    {
        return ! $entry['is_about_something_else'] && match (true) {
            count($entry['companies']) !== 1 => array_diff([$company, $other], $entry['companies']) === [],
            // The company that was bought. Its equity is in its own books, and the shares are in those of whoever holds them.
            $entry['is_investment'] => $entry['companies'] === [$class === ConsolidationAccount::ASSET ? $other : $company],
            default => $entry['goes_to_the_equity'] && in_array($entry['companies'][0], [$company, $other], true),
        };
    }

    /**
     * The sides of a report whose sum an entry leaves at what it was. It takes something out of one only
     * where it takes off one company what it puts on another, as with two accounts that both stand among
     * the assets. Otherwise it moves an amount to another line of the same side.
     *
     * @param  Collection<int, ConsolidationAdjustmentLine>  $lines
     * @return array<string, bool> side => whether it is between two companies
     */
    private static function evenSides(Collection $lines): array
    {
        $sides = $even = [];

        foreach ($lines as $line) {
            $company = (int) $line->company_id;
            $sides[self::sideOf($line)][$company] = ($sides[self::sideOf($line)][$company] ?? BigDecimal::zero())->plus((string) $line->debit)->minus((string) $line->credit);
        }

        foreach ($sides as $side => $companies) {
            if (BigDecimal::sum(...array_values($companies))->isZero()) {
                $signs = array_map(static fn (BigDecimal $net): int => $net->getSign(), array_diff_key($companies, [0 => true]));
                $even[$side] = in_array(1, $signs, true) && in_array(-1, $signs, true);
            }
        }

        return $even;
    }

    /** What goods cost and what else was spent are one side: from the one to the other the result stays. */
    private static function sideOf(ConsolidationAdjustmentLine $line): string
    {
        return $line->account_class === ConsolidationAccount::COST_OF_SALES ? ConsolidationAccount::EXPENSE : (string) $line->account_class;
    }

    private static function rounded(BigDecimal $amount, int $places): BigDecimal
    {
        return $amount->toScale($places, RoundingMode::HalfDown);
    }

    /** @param  list<string>  $classes */
    private static function goesToTheEquity(array $classes): bool
    {
        return in_array(ConsolidationAccount::EQUITY, $classes, true) && array_intersect(ConsolidationAccount::FLOWS, $classes) !== []
            && array_intersect(ConsolidationAccount::BALANCES, $classes) === [];
    }
}
