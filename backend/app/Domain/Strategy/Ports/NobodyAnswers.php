<?php

declare(strict_types=1);

namespace App\Domain\Strategy\Ports;

use App\Domain\Analytics\Support\DateRange;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Analytics\Support\Unavailable;
use App\Domain\Strategy\Said;
use App\Models\LegalEntity;

/**
 * What the ports of law and books say while nothing stands behind it: that nothing is known, and never that nothing is
 * there. What answers for real is bound over it in `app/Providers/Strategy`.
 */
final readonly class NobodyAnswers implements BooksOfACompany, OwnBooksFigures, ReadsTheLaw, StateOfTheBooks
{
    public function standing(LegalEntity $company, string $country, ?string $activity = null): LegalStanding
    {
        return new LegalStanding(LegalStanding::NOT_RESEARCHED);
    }

    public function between(LegalEntity $one, LegalEntity $other): LegalStanding
    {
        return new LegalStanding(LegalStanding::NOT_RESEARCHED);
    }

    public function of(LegalEntity $company): CompanyBooks
    {
        return new CompanyBooks([], false, null, whyNotRead: Said::of('strategy_core.books.not_connected'));
    }

    public function metric(LegalEntity $company, string $id, DateRange $days): Metric
    {
        return Metric::missing(Unavailable::DATA_NOT_AVAILABLE,
            (string) __('strategy_core.books.not_connected', [], 'en'), (string) __('strategy_core.books.not_connected', [], 'ar'));
    }

    public function needs(string $id, ?LegalEntity $company = null): array
    {
        return [];
    }

    /** Another one each time, so that nothing is kept of books nobody can tell apart. */
    public function stateOf(array $companyIds): string
    {
        return bin2hex(random_bytes(16));
    }
}
