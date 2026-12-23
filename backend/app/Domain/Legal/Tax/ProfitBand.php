<?php

declare(strict_types=1);

namespace App\Domain\Legal\Tax;

use App\Domain\Support\Figures;
use Brick\Math\BigDecimal;

/**
 * The part of a year's profit a rate is charged on.
 *
 * A rule writes it in its `basis`, with the currency its ends are in: `taxable_profit:0-375000:AED`,
 * and `taxable_profit:375000-:AED` for everything above. `taxable_profit` by itself, or no basis at
 * all, is the whole of the profit.
 */
final readonly class ProfitBand
{
    private function __construct(public BigDecimal $from, public ?BigDecimal $to, public ?string $currency) {}

    /** The part a rule names, or null where what it names cannot be read as a part of the profit. */
    public static function read(mixed $basis): ?self
    {
        if ($basis === null || $basis === RateTerms::TAXABLE_PROFIT) {
            return new self(BigDecimal::zero(), null, null);
        }

        if (! is_string($basis) || preg_match('/^'.RateTerms::TAXABLE_PROFIT.':(\d+(?:\.\d+)?)-(\d+(?:\.\d+)?)?:([A-Za-z]{3})$/', $basis, $parts) !== 1) {
            return null;
        }

        $band = self::kept(['from' => $parts[1], 'to' => $parts[2] === '' ? null : $parts[2], 'currency' => mb_strtoupper($parts[3])]);

        return $band->to !== null && $band->to->isLessThanOrEqualTo($band->from) ? null : $band;
    }

    /**
     * One as a working or an answer carries it.
     *
     * @param  array{from: string, to: string|null, currency: string|null, ...}  $kept
     */
    public static function kept(array $kept): self
    {
        return new self(BigDecimal::of($kept['from']), $kept['to'] === null ? null : BigDecimal::of($kept['to']), $kept['currency']);
    }

    /** Whether a rule sets out to name a part of the profit, well or badly. */
    public static function isNamedIn(mixed $basis): bool
    {
        return is_string($basis) && str_starts_with($basis, RateTerms::TAXABLE_PROFIT.':');
    }

    /** Whether it is the whole of a profit, over whatever time that was made. */
    public function isTheWhole(): bool
    {
        return $this->currency === null;
    }

    /** How much of a profit falls inside it. */
    public function of(BigDecimal $profit): BigDecimal
    {
        $top = $this->to === null || $profit->isLessThan($this->to) ? $profit : $this->to;

        return $top->isGreaterThan($this->from) ? $top->minus($this->from) : BigDecimal::zero();
    }

    /**
     * Its ends in words, to stand after a rate or before what is charged on it.
     *
     * @return array{0: string, 1: string}
     */
    public function inWords(): array
    {
        $said = fn (BigDecimal $end): string => Figures::group((string) $end->strippedOfTrailingZeros()).' '.$this->currency;

        return match (true) {
            $this->to === null && $this->from->isZero() => ['the whole profit', 'كامل الربح'],
            $this->to === null => ['the profit above '.$said($this->from), 'ما زاد من الربح على '.$said($this->from)],
            $this->from->isZero() => ['the first '.$said($this->to).' of the profit', 'أول '.$said($this->to).' من الربح'],
            default => ['the profit from '.$said($this->from).' to '.$said($this->to), 'الربح من '.$said($this->from).' إلى '.$said($this->to)],
        };
    }

    /** @return array{from: string, to: string|null, currency: string|null} */
    public function toArray(): array
    {
        return ['from' => (string) $this->from, 'to' => $this->to === null ? null : (string) $this->to, 'currency' => $this->currency];
    }
}
