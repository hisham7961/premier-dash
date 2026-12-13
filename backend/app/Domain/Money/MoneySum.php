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

        $currencies = array_values(array_unique(array_column($this->failures, 'currency')));
        $count = count($this->failures);

        return sprintf(
            'Missing %s exchange rate%s for %d transaction%s.',
            implode(', ', $currencies),
            count($currencies) === 1 ? '' : 's',
            $count,
            $count === 1 ? '' : 's',
        );
    }

    public function rawTotal(): BigDecimal
    {
        return $this->total->amount;
    }
}
