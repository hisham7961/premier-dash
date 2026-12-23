<?php

declare(strict_types=1);

namespace App\Domain\Money;

use App\Domain\Support\PeriodName;
use Brick\Math\BigDecimal;
use DateTimeInterface;

/**
 * Accumulates amounts that may be in different currencies into one reporting currency,
 * remembering exactly what it could not convert.
 *
 * This is how a combined multi-company, multi-currency figure stays honest: either every
 * contribution converted, or the KPI is reported unavailable with the reason — the total is
 * never quietly short by the rows that failed.
 */
final class MoneySum
{
    private Money $total;

    /** @var list<array{amount:string, currency:string, date:string, reason:string}> */
    private array $failures = [];

    /** Amounts whose own record did not say what currency they are in. */
    private int $withoutCurrency = 0;

    /**
     * Nought amounts whose record carried no currency code.
     *
     * Kept apart from {@see $withoutCurrency} because they are not a reason to doubt the
     * figure: nought converts to nought at any rate. Counted rather than ignored so a caller
     * that wants to know the shape of its data can ask.
     */
    private int $zeroesWithoutCurrency = 0;

    private int $contributions = 0;

    /**
     * The age, in days, of the oldest published rate any contribution was converted at.
     *
     * Null until something is actually converted: a figure that needed no rate has no rate age,
     * and reporting zero for it would say "today's rate" about a conversion that never happened.
     * See {@see CurrencyConverter::rateAgeOn()} for why this is worth carrying — a rate is
     * carried forward for up to 31 days, and a figure converted at a four-week-old rate used to
     * be indistinguishable from one converted at the day's own.
     */
    private ?int $oldestRateAgeDays = null;

    public function __construct(
        private readonly string $reportingCurrency,
        private readonly ExchangeRates $converter,
    ) {
        $this->total = Money::zero($reportingCurrency);
    }

    public function add(
        string $amount,
        string $currency,
        DateTimeInterface $onDate,
        ?int $companyId = null,
    ): self {
        // No amount at all. `SUM()` over nothing is NULL, and `(string) null` arrives here as
        // an empty string, which `Money::of()` answers with "The number must not be empty" —
        // a NumberFormatException that is not a MissingExchangeRateException, so it escaped
        // this class and turned a KPI into a 500. The SQL fold's every diagnostic is filtered
        // on `{$amount} is not null`, so over there such a cell contributes zero and is
        // counted nowhere. This is that, in PHP: nothing to add and nothing to report.
        if (trim($amount) === '') {
            return $this;
        }

        // A currency this row does not carry. `Money::of()` answers an unreadable code with an
        // InvalidArgumentException, which is not a MissingExchangeRateException and so escaped
        // this class entirely: one stocked product whose `currency_code` was null — a nullable
        // column — turned the whole inventory view into a 500, taking the on-hand quantity and
        // the low-stock figures down with the valuation. It is the same kind of ignorance as a
        // missing rate and belongs in the same place: counted, named, and the figure reported
        // unavailable rather than quietly short.
        //
        // Unless it is nought. Nought is nought in every currency and needs no rate, so a
        // zero-amount row with no code is not ignorance about a figure — there is no figure to
        // be ignorant about. Both other folds already knew this: the SQL counts it as
        // `zeroes_` rather than `dirty_` and lets the group through, and
        // `QueryEngine::foldMoney` has the same exemption. This class did not, so one zero
        // subtotal carrying no code reported a whole metric unavailable on the one path that
        // reached it — and the SQL path's own comment asserted this branch existed here.
        if (preg_match('/^[A-Z]{3}$/', strtoupper(trim($currency))) !== 1) {
            if (BigDecimal::of($amount)->isZero()) {
                $this->zeroesWithoutCurrency++;

                return $this;
            }

            $this->withoutCurrency++;
            $this->failures[] = [
                'amount' => $amount,
                'currency' => '',
                'date' => $onDate->format('Y-m-d'),
                'reason' => 'The record carries no currency code, so the amount cannot be converted.',
            ];

            return $this;
        }

        try {
            $converted = $this->converter->convertRaw(
                $amount,
                $currency,
                $this->reportingCurrency,
                $onDate,
                $companyId,
            );

            $this->total = $this->total->plus($converted);
            $this->contributions++;
            $this->noteRateAge($currency, $onDate, $companyId);
        } catch (MissingExchangeRateException $e) {
            $this->failures[] = [
                'amount' => $amount,
                'currency' => strtoupper($currency),
                'date' => $e->onDate,
                'reason' => $e->detail(),
            ];
        }

        return $this;
    }

    public function addMoney(Money $money, DateTimeInterface $onDate, ?int $companyId = null): self
    {
        return $this->add($money->toDecimalString(), $money->currency, $onDate, $companyId);
    }

    /** Everything another sum in this currency was given, and everything it could not convert. */
    public function addSum(self $other): self
    {
        $this->total = $this->total->plus($other->total);
        $this->failures = [...$this->failures, ...$other->failures];
        $this->withoutCurrency += $other->withoutCurrency;
        $this->zeroesWithoutCurrency += $other->zeroesWithoutCurrency;
        $this->contributions += $other->contributions;
        $this->oldestRateAgeDays = $other->oldestRateAgeDays === null
            ? $this->oldestRateAgeDays
            : max($this->oldestRateAgeDays ?? 0, $other->oldestRateAgeDays);

        return $this;
    }

    public function isComplete(): bool
    {
        return $this->failures === [];
    }

    public function total(): Money
    {
        return $this->total;
    }

    public function contributions(): int
    {
        return $this->contributions;
    }

    /**
     * How old the oldest rate behind this figure is, in days, or null if nothing was converted.
     *
     * Asked of the converter rather than recorded by it, so this class does not depend on the
     * converter holding state between two calls. Every lookup it needs is already memoised by
     * the conversion that just happened, so the question costs no query.
     */
    public function oldestRateAgeDays(): ?int
    {
        return $this->oldestRateAgeDays;
    }

    private function noteRateAge(string $currency, DateTimeInterface $onDate, ?int $companyId): void
    {
        if (strtoupper(trim($currency)) === strtoupper($this->reportingCurrency)) {
            // Nothing was converted, so there is no rate to be stale. Zero here would say
            // "at today's rate" about a figure that never asked for one.
            return;
        }

        $age = $this->converter->conversionAgeDays(
            strtoupper(trim($currency)),
            $this->reportingCurrency,
            $onDate,
            $companyId,
        );

        if ($age === null) {
            return;
        }

        $this->oldestRateAgeDays = $this->oldestRateAgeDays === null
            ? $age
            : max($this->oldestRateAgeDays, $age);
    }

    /**
     * @return list<array{amount:string, currency:string, date:string, reason:string}>
     */
    public function failures(): array
    {
        return $this->failures;
    }

    /**
     * Which rates are missing and for which dates, which is what whoever adds them has to know.
     *
     * Never how many transactions: most callers add a day's or a month's total in one go, so the
     * number of amounts that failed is not the number of anything a reader could count.
     */
    public function failureSummary(): ?string
    {
        [$currencies, $first, $last, $dates] = $this->unpriced();

        // Two different absences, and they do not read the same. A missing rate names the
        // currency it could not price; an amount with no currency at all has nothing to name,
        // and calling it a missing rate would send a reader looking for a rate to add.
        return self::sentences(
            $dates === 0 ? null : sprintf(
                'Missing %s exchange rate%s %s.',
                implode(', ', $currencies),
                count($currencies) === 1 ? '' : 's',
                $dates === 1
                    ? 'on '.PeriodName::day((string) $first, 'en')
                    : "on {$dates} dates between ".PeriodName::day((string) $first, 'en').' and '.PeriodName::day((string) $last, 'en'),
            ),
            $dates === 0 ? null : $this->converter->whereTheyAreFrom()['en'] ?? null,
            $this->withoutCurrency === 0 ? null : sprintf(
                '%d amount%s carr%s no currency code.',
                $this->withoutCurrency,
                $this->withoutCurrency === 1 ? '' : 's',
                $this->withoutCurrency === 1 ? 'ies' : 'y',
            ),
        );
    }

    /** The same in Arabic, each count after its noun, where no plural form depends on it. */
    public function failureSummaryAr(): ?string
    {
        [$currencies, $first, $last, $dates] = $this->unpriced();

        return self::sentences(
            $dates === 0 ? null : sprintf(
                'أسعار الصرف الناقصة: %s. %s.',
                implode('، ', $currencies),
                $dates === 1
                    ? 'في تاريخ '.PeriodName::day((string) $first, 'ar')
                    : "عدد التواريخ: {$dates}، بين ".PeriodName::day((string) $first, 'ar').' و'.PeriodName::day((string) $last, 'ar'),
            ),
            $dates === 0 ? null : $this->converter->whereTheyAreFrom()['ar'] ?? null,
            $this->withoutCurrency === 0 ? null : sprintf('مبالغ بلا رمز عملة: %d.', $this->withoutCurrency),
        );
    }

    /**
     * The currencies no rate was found for, in one order whatever order the rows came in, and the
     * dates one was wanted on.
     *
     * @return array{0: list<string>, 1: ?string, 2: ?string, 3: int}
     */
    private function unpriced(): array
    {
        $unpriced = array_filter($this->failures, static fn (array $failure): bool => $failure['currency'] !== '');
        $currencies = array_values(array_unique(array_column($unpriced, 'currency')));
        $dates = array_values(array_unique(array_column($unpriced, 'date')));
        sort($currencies);
        sort($dates);

        return [$currencies, $dates[0] ?? null, $dates[count($dates) - 1] ?? null, count($dates)];
    }

    private static function sentences(?string ...$sentences): ?string
    {
        $said = array_filter($sentences, static fn (?string $sentence): bool => $sentence !== null);

        return $said === [] ? null : implode(' ', $said);
    }

    /** How many contributions had no readable currency of their own. */
    public function withoutCurrency(): int
    {
        return $this->withoutCurrency;
    }

    /**
     * Nought amounts whose record named no currency, which did not count against the figure.
     *
     * The SQL fold reports the same thing as `zeroes_{$suffix}`.
     */
    public function zeroesWithoutCurrency(): int
    {
        return $this->zeroesWithoutCurrency;
    }

    public function rawTotal(): BigDecimal
    {
        return $this->total->amount;
    }
}
