<?php

declare(strict_types=1);

namespace App\Domain\Money;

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

    private int $contributions = 0;

    public function __construct(
        private readonly string $reportingCurrency,
        private readonly CurrencyConverter $converter,
    ) {
        $this->total = Money::zero($reportingCurrency);
    }

    public function add(
        string $amount,
        string $currency,
        DateTimeInterface $onDate,
        ?int $companyId = null,
    ): self {
        // A currency this row does not carry. `Money::of()` answers an unreadable code with an
        // InvalidArgumentException, which is not a MissingExchangeRateException and so escaped
        // this class entirely: one stocked product whose `currency_code` was null — a nullable
        // column — turned the whole inventory view into a 500, taking the on-hand quantity and
        // the low-stock figures down with the valuation. It is the same kind of ignorance as a
        // missing rate and belongs in the same place: counted, named, and the figure reported
        // unavailable rather than quietly short.
        if (preg_match('/^[A-Z]{3}$/', strtoupper(trim($currency))) !== 1) {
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
     * @return list<array{amount:string, currency:string, date:string, reason:string}>
     */
    public function failures(): array
    {
        return $this->failures;
    }

    /**
     * A short, human-readable explanation of why the figure is unavailable.
     */
    public function failureSummary(): ?string
    {
        if ($this->isComplete()) {
            return null;
        }

        // Two different absences, and they do not read the same. A missing rate names the
        // currency it could not price; an amount with no currency at all has nothing to name,
        // and calling it a missing rate would send a reader looking for a rate to add.
        $clauses = [];
        $rateFailures = array_values(array_filter(
            $this->failures,
            static fn (array $failure): bool => $failure['currency'] !== '',
        ));

        if ($rateFailures !== []) {
            $currencies = array_values(array_unique(array_column($rateFailures, 'currency')));
            $count = count($rateFailures);

            $clauses[] = sprintf(
                'Missing %s exchange rate%s for %d transaction%s.',
                implode(', ', $currencies),
                count($currencies) === 1 ? '' : 's',
                $count,
                $count === 1 ? '' : 's',
            );
        }

        if ($this->withoutCurrency > 0) {
            $clauses[] = sprintf(
                '%d amount%s carr%s no currency code.',
                $this->withoutCurrency,
                $this->withoutCurrency === 1 ? '' : 's',
                $this->withoutCurrency === 1 ? 'ies' : 'y',
            );
        }

        return implode(' ', $clauses);
    }

    /** How many contributions had no readable currency of their own. */
    public function withoutCurrency(): int
    {
        return $this->withoutCurrency;
    }

    public function rawTotal(): BigDecimal
    {
        return $this->total->amount;
    }
}
