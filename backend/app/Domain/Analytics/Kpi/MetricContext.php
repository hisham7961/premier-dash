<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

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
        );
    }

    public function withRange(DateRange $range): self
    {
        return new self($this->companyIds, $range, $this->reportingCurrency, $this->user, $this->includeTax);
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

    public function can(string $permission): bool
    {
        return $this->user?->hasPermission($permission) ?? false;
    }

    /**
     * Cache key fragment. Includes the scope, the range, the currency and the tax basis, so
     * two different questions can never share an answer.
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
            ...$extra,
        ])), 0, 24);
    }
}
