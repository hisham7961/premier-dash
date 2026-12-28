<?php

declare(strict_types=1);

namespace App\Domain\Enterprise\Treasury;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\MissingPermission;
use App\Domain\Access\Permissions as P;
use App\Domain\Analytics\Kpi\FinanceMetrics;
use App\Domain\Analytics\Kpi\MetricContext;
use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Center\InsideOneCompany;
use App\Models\LegalEntity;
use App\Models\User;

/** What the books of one company say is owed to it, owed by it and held, on one day, for a reader who may see each. */
final readonly class OfTheBooks
{
    private const NEEDS = ['receivables' => P::FINANCE_VIEW_RECEIVABLES, 'payables' => P::FINANCE_VIEW_PAYABLES, 'cash' => P::FINANCE_VIEW_BANK_BALANCES];

    public function __construct(private FinanceMetrics $finance, private InsideOneCompany $inside) {}

    /**
     * @param  non-empty-list<'receivables'|'payables'|'cash'>  $what
     * @return array<string, Metric>
     */
    public function on(User $reader, LegalEntity $company, array $what, string $day, string $currency): array
    {
        $books = EntityBooks::verifiedCompanies($company);
        $none = $books === [] ? EntityBooks::whyNotOnOdoo($company) : EntityBooks::whyKeptApart($books);
        $told = [];

        foreach ($what as $one) {
            $told[$one] = match (true) {
                ! $reader->hasPermission(self::NEEDS[$one]) => Metric::missing(Unavailable::NOT_PERMITTED, ...MissingPermission::said(self::NEEDS[$one], $reader)),
                $none !== null => $none,
                default => $this->inside->run($company, function () use ($one, $day, $currency): Metric {
                    $over = MetricContext::from(app(CompanyContext::class), DateRange::of($day, $day), $currency);

                    return match ($one) {
                        'receivables' => $this->finance->receivablesAsOf($over),
                        'payables' => $this->finance->payablesAsOf($over),
                        'cash' => $this->finance->cashPosition($over),
                    };
                }),
            };
        }

        return $told;
    }
}
