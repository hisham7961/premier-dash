<?php

declare(strict_types=1);

namespace App\Providers\Legal;

use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\Tax\TaxOnRecord;
use App\Domain\Legal\Tower\TowerScope;
use App\Domain\Money\CurrencyPrecision;
use App\Domain\Money\Money;
use App\Domain\Quality\TaxAgreement;
use App\Domain\Support\Figures;
use App\Models\Jurisdiction;
use Brick\Math\BigDecimal;

/**
 * What was set beside what for one tax in one set of books, while it is gathered.
 *
 * Two amounts less than one unit of their currency apart agree: a return is often stated in whole units,
 * and a tax rounded on every line ends a fraction away from the same tax rounded once.
 */
final class AmountsCompared
{
    /** @var array<string, true> the periods in which two amounts stood beside each other */
    private array $compared = [];

    /** @var list<array<string, mixed>> the pairs that differ, as {@see TaxAgreement::compared()} tells them */
    private array $apart = [];

    /** @var array<string, array{from: string, to: string, because: array{en: string, ar: string}}> */
    private array $open = [];

    /**
     * Two amounts for the same days. Where one of them is not known, the reason is kept in place of the two.
     *
     * @param  ?Jurisdiction  $of  the place they are about, where the country charges this tax in several
     * @param  (callable(): int)|null  $roundings  how often one of them was rounded on its way, asked for only
     *                                             where that could be all there is between them
     */
    public function pair(string $what, string $beside, Metric $first, Metric $second, TaxOnRecord $row, ?Jurisdiction $of = null, ?callable $roundings = null): void
    {
        [$one, $other] = [$first->money()?->rounded(), $second->money()?->rounded()];

        if ($one === null || $other === null) {
            $this->leaveOpen($row, $one === null ? $first : $second);

            return;
        }

        if ($one->currency !== $other->currency) {
            $this->leaveOpen($row, self::because('in_two_currencies', ['first' => $one->currency, 'second' => $other->currency]));

            return;
        }

        $this->compared[self::days($row)] = true;
        $between = $one->minus($other)->abs();

        if (! self::isRounding($between, $roundings)) {
            $said = static fn (Money $amount): string => (string) Figures::money($amount->amount, $amount->currency);
            $this->apart[] = [
                'what' => $what, 'beside' => $beside, 'first' => $said($one), 'second' => $said($other), 'apart' => $said($between),
                'from' => $row->from, 'to' => $row->to, 'place' => $of === null ? null : self::named($of),
            ];
        }
    }

    /** What stands for these days could not be set beside anything, and why. Said once for each period. */
    public function leaveOpen(TaxOnRecord $row, Metric $why): void
    {
        // What is said of that on a tax page goes on about the figures beside it, and here there are none.
        $because = ($why->reason === Unavailable::NO_RATE_RULE_IN_FORCE ? self::because('no_rate') : $why)->explained();
        $because = ['en' => (string) $because['en'], 'ar' => (string) ($because['ar'] ?? $because['en'])];
        $this->open[self::days($row).$because['en']] ??= ['from' => $row->from, 'to' => $row->to, 'because' => $because];
    }

    /** Whether not a word was said of these days yet. */
    public function isSilentOn(TaxOnRecord $row): bool
    {
        return ! isset($this->compared[self::days($row)])
            && array_filter($this->open, static fn (array $one): bool => $one['from'] === $row->from && $one['to'] === $row->to) === [];
    }

    /**
     * Why two amounts were not compared, in words of this check.
     *
     * @param  array<string, string>  $with
     */
    public static function because(string $key, array $with = [], ?int $count = null): Metric
    {
        $in = static fn (string $locale): string => $count === null
            ? (string) __('quality_legal.tax_agreement.because.'.$key, $with, $locale)
            : trans_choice('quality_legal.tax_agreement.because.'.$key, $count, [...$with, 'count' => $count], $locale);

        return Metric::missing(Unavailable::NOTHING_TO_COMPARE, $in('en'), $in('ar'));
    }

    /** @return array{name: string, name_ar: string} */
    public static function named(Jurisdiction $place): array
    {
        return array_intersect_key((array) TowerScope::placed($place), ['name' => true, 'name_ar' => true]);
    }

    /** @return array{compared: int, apart: list<array<string, mixed>>, open: list<array<string, mixed>>} */
    public function told(): array
    {
        return ['compared' => count($this->compared), 'apart' => $this->apart, 'open' => array_values($this->open)];
    }

    /** @param  (callable(): int)|null  $roundings */
    private static function isRounding(Money $between, ?callable $roundings): bool
    {
        if ($between->compareTo(Money::of(1, $between->currency)) < 0) {
            return true;
        }

        // Half of the smallest amount of the currency each time.
        return $roundings !== null && $between->compareTo(Money::of(
            BigDecimal::ofUnscaledValue(5, CurrencyPrecision::for($between->currency) + 1)->multipliedBy($roundings()), $between->currency,
        )) <= 0;
    }

    private static function days(TaxOnRecord $row): string
    {
        return $row->from.' '.$row->to.' ';
    }
}
