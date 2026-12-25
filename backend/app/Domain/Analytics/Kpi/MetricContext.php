<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\AuthorityCeiling;
use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\DateRange;
use App\Models\User;

/**
 * Everything a KPI needs to know about who is asking and for what.
 *
 * Built once per request from the resolved company scope, so a metric cannot be computed
 * for companies the caller may not see, and so every figure in one response agrees on the
 * same scope, range and reporting currency.
 */
final class MetricContext
{
    private function __construct(
        /** @var list<int> */
        public readonly array $companyIds,
        public readonly DateRange $range,
        public readonly string $reportingCurrency,
        public readonly ?User $user,
        public readonly bool $includeTax = false,
        /** A record of the books rather than an answer to somebody. See `CompanyContext::runOver()`. */
        private readonly bool $onNobodysBehalf = false,
    ) {}

    public static function from(
        CompanyContext $companies,
        DateRange $range,
        ?string $reportingCurrency = null,
        bool $includeTax = false,
    ): self {
        $user = $companies->user();

        return new self(
            $companies->ids(),
            $range,
            strtoupper($reportingCurrency
                ?? $user?->effectiveReportingCurrency()
                ?? (string) config('premier.default_reporting_currency', 'KWD')),
            $user,
            $includeTax,
            $companies->answersOnNobodysBehalf(),
        );
    }

    public function withRange(DateRange $range): self
    {
        return new self($this->companyIds, $range, $this->reportingCurrency, $this->user, $this->includeTax, $this->onNobodysBehalf);
    }

    /**
     * Narrow the scope to a subset of the companies already resolved.
     *
     * Intersection only. A company id that is not already in scope is dropped, so a stored
     * report definition or a scheduled run can reduce what it reads but can never reach a
     * company the reader was not granted.
     *
     * @param  list<int>  $companyIds
     */
    public function withCompanies(array $companyIds): self
    {
        $wanted = array_values(array_unique(array_map('intval', $companyIds)));
        $narrowed = $wanted === []
            ? $this->companyIds
            : array_values(array_intersect($this->companyIds, $wanted));

        return new self($narrowed, $this->range, $this->reportingCurrency, $this->user, $this->includeTax, $this->onNobodysBehalf);
    }

    /** Report in a different currency, same scope and period. */
    public function withCurrency(string $currency): self
    {
        return new self($this->companyIds, $this->range, strtoupper($currency), $this->user, $this->includeTax, $this->onNobodysBehalf);
    }

    /** The comparable earlier period, same scope and currency. */
    public function previousPeriod(): self
    {
        return $this->withRange($this->range->previous());
    }

    public function hasCompanies(): bool
    {
        return $this->companyIds !== [];
    }

    /** Whether this is being worked out for a set of books, with no reader to check. */
    public function answersOnNobodysBehalf(): bool
    {
        return $this->onNobodysBehalf;
    }

    public function can(string $permission): bool
    {
        return $this->onNobodysBehalf ? app(AuthorityCeiling::class)->allows($permission) : ($this->user?->hasPermission($permission) ?? false);
    }

    /**
     * Cache key fragment. Includes the scope, the range, the currency and the tax basis, so
     * two different questions can never share an answer. A figure computed on nobody's behalf
     * is kept apart as well, so it is never handed to a reader who may not see it.
     */
    public function fingerprint(string ...$extra): string
    {
        $ids = $this->companyIds;
        sort($ids);

        return substr(hash('sha256', implode(',', [
            implode('.', $ids),
            $this->range->key(),
            $this->reportingCurrency,
            $this->includeTax ? 'incl' : 'excl',
            ...($this->onNobodysBehalf ? ['for the books'] : []),
            ...array_filter([app(AuthorityCeiling::class)->mark()]),
            ...$extra,
        ])), 0, 24);
    }
}
