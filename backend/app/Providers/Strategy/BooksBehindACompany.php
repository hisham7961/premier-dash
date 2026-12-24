<?php

declare(strict_types=1);

namespace App\Providers\Strategy;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Metric;
use App\Domain\Legal\Derived\OwnBooks;
use App\Domain\Legal\EntityBooks;
use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\CompanyBooks;
use App\Domain\Strategy\Said;
use App\Models\Company;
use App\Models\LegalEntity;

/** Which books speak for a company, from the links the compliance center has verified. */
final readonly class BooksBehindACompany implements BooksOfACompany
{
    public function __construct(private CompanyContext $companies) {}

    public function of(LegalEntity $company): CompanyBooks
    {
        $verified = EntityBooks::verifiedCompanies($company);

        if ($verified === []) {
            return OwnBooks::areKept($company)
                ? new CompanyBooks([], true, OwnBooks::currencyOf($company), whyNotAdded: OwnBooks::currencyOf($company) === null ? self::noCurrency($company, []) : null)
                : new CompanyBooks([], false, EntityBooks::currencyFor($company, []), whyNotRead: Said::of(
                    EntityBooks::proposedCompanyCount($company) > 0 ? 'strategy_bridges.books.not_confirmed' : 'strategy_bridges.books.none',
                ));
        }

        $withheld = EntityBooks::whyNotReadable($verified);

        if ($withheld !== null) {
            // Which companies they are is told to nobody who was not given them.
            return new CompanyBooks([], false, null, whyNotRead: Said::of('strategy_bridges.books.not_all_yours'));
        }

        $currency = EntityBooks::currencyFor($company, $verified);
        $apart = EntityBooks::whyKeptApart($verified);

        return new CompanyBooks(
            Company::query()->withoutGlobalScopes()->whereIn('id', $verified)->orderBy('id')->get()
                ->map(static fn (Company $one): array => [
                    'company_id' => (int) $one->id, 'name' => $one->displayName(),
                    'connection_id' => (int) $one->odoo_connection_id, 'currency' => strtoupper((string) $one->currency_code),
                ])->values()->all(),
            false,
            $currency,
            whyNotAdded: match (true) {
                $apart !== null => self::asSaid($apart),
                $currency === null => self::noCurrency($company, $verified),
                default => null,
            },
        );
    }

    /** @param  list<int>  $companies */
    private static function noCurrency(LegalEntity $company, array $companies): Said
    {
        return Said::of('strategy_bridges.as_said', ['text' => EntityBooks::whyNoCurrency($company, $companies)]);
    }

    /** The reason of a figure that is not there, in the words it was given in. */
    private static function asSaid(Metric $missing): Said
    {
        $said = $missing->explained();

        return Said::of('strategy_bridges.as_said', ['text' => ['en' => (string) $said['en'], 'ar' => (string) $said['ar']]]);
    }
}
