<?php

declare(strict_types=1);

namespace App\Domain\Intelligence\Feasibility;

use Brick\Math\BigDecimal;

/**
 * Amounts by month in one currency, with the months in which part of them is not known and why.
 *
 * What is unknown is carried through every sum. A month that holds an unknown has no total, and the
 * known part of it is never told as if it were the whole.
 */
final class MonthlyAmounts
{
    /** A line has no amount for the month. */
    public const NO_AMOUNT = 'no_amount';

    /** There is no exchange rate for the line. */
    public const NO_RATE = 'no_rate';

    /** The line is in another currency, and nobody said the rates of which day to use. */
    public const NO_RATE_DAY = 'no_rate_day';

    /** Several accounts keep rates, and the books of the company are not in one of them. */
    public const NOBODYS_RATES = 'nobodys_rates';

    /** Nobody said over how many months the outlay wears out. */
    public const NO_LIFE = 'no_life';

    /** Something is sold, and of several outlays nobody said which. */
    public const NOT_SAID_WHICH = 'not_said_which';

    /**
     * @param  array<int, BigDecimal>  $known
     * @param  array<int, array<string, string>>  $unknown  Month to line to one of the reasons above.
     */
    public function __construct(private array $known = [], private array $unknown = []) {}

    public function add(int $month, BigDecimal $amount): void
    {
        $this->known[$month] = isset($this->known[$month]) ? $this->known[$month]->plus($amount) : $amount;
    }

    public function miss(int $month, string $line, string $why): void
    {
        $this->unknown[$month][$line] = $why;
    }

    public function known(int $month): BigDecimal
    {
        return $this->known[$month] ?? BigDecimal::zero();
    }

    public function isKnown(int $month): bool
    {
        return ! isset($this->unknown[$month]);
    }

    /** @return array<int, array<string, string>> */
    public function unknown(): array
    {
        return $this->unknown;
    }

    public function isComplete(): bool
    {
        return $this->unknown === [];
    }

    public function total(): BigDecimal
    {
        return array_reduce($this->known, static fn (BigDecimal $sum, BigDecimal $one) => $sum->plus($one), BigDecimal::zero());
    }

    public function times(BigDecimal $factor): self
    {
        // Nothing of a line that is taken out altogether is unknown any more.
        return $factor->isZero()
            ? new self
            : new self(array_map(static fn (BigDecimal $one) => $one->multipliedBy($factor), $this->known), $this->unknown);
    }

    /** The same amounts so many months later; what then falls after the last month is out of the plan. */
    public function later(int $months, int $last): self
    {
        if ($months === 0) {
            return $this;
        }

        $moved = static function (array $byMonth) use ($months, $last): array {
            $out = [];

            foreach ($byMonth as $month => $value) {
                if ($month + $months <= $last) {
                    $out[$month + $months] = $value;
                }
            }

            return $out;
        };

        return new self($moved($this->known), $moved($this->unknown));
    }

    /** Only what lies within the plan. */
    public function within(int $last): self
    {
        $inside = static fn (int $month): bool => $month <= $last;

        return new self(
            array_filter($this->known, $inside, ARRAY_FILTER_USE_KEY),
            array_filter($this->unknown, $inside, ARRAY_FILTER_USE_KEY),
        );
    }

    public function plus(self $other): self
    {
        return $this->joined($other, false);
    }

    public function minus(self $other): self
    {
        return $this->joined($other, true);
    }

    /** What has come together up to each month; nothing is known after the first month that is not. */
    public function running(int $last): self
    {
        $out = new self;
        $sum = BigDecimal::zero();
        $missing = [];

        for ($month = 0; $month <= $last; $month++) {
            $sum = $sum->plus($this->known($month));
            $missing += $this->unknown[$month] ?? [];
            $out->add($month, $sum);

            foreach ($missing as $line => $why) {
                $out->miss($month, $line, $why);
            }
        }

        return $out;
    }

    private function joined(self $other, bool $taken): self
    {
        $out = new self($this->known, $this->unknown);

        foreach ($other->known as $month => $amount) {
            $out->add($month, $taken ? $amount->negated() : $amount);
        }

        foreach ($other->unknown as $month => $lines) {
            $out->unknown[$month] = ($out->unknown[$month] ?? []) + $lines;
        }

        return $out;
    }
}
