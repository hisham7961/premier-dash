<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Domain\Strategy\Ports\BooksOfACompany;
use App\Domain\Strategy\Ports\CompanyBooks;
use App\Domain\Strategy\Said;
use App\Models\Company;
use App\Models\LegalEntity;
use Illuminate\Support\Facades\DB;

/**
 * Which books speak for a company of {@see StrategyWorld}, read off its confirmed links, for a tree in which
 * nothing answers that port yet. Where something does, the world asks that.
 */
final class BooksOfTheWorld implements BooksOfACompany
{
    public function of(LegalEntity $company): CompanyBooks
    {
        $behind = Company::query()->withoutGlobalScopes()->orderBy('id')->whereIn('id', DB::table('legal_entity_companies')
            ->where('legal_entity_id', $company->id)->where('link_state', 'verified')->select('company_id'))->get();
        $currencies = $behind->pluck('currency_code')->unique();

        return new CompanyBooks(
            $behind->map(static fn (Company $one): array => [
                'company_id' => (int) $one->id, 'name' => $one->name, 'connection_id' => (int) $one->odoo_connection_id, 'currency' => $one->currency_code,
            ])->values()->all(),
            false,
            $currencies->count() === 1 ? $currencies->first() : null,
            whyNotRead: $behind->isEmpty() ? Said::of('strategy_core.books.not_connected') : null,
            whyNotAdded: $behind->pluck('odoo_connection_id')->unique()->count() > 1 ? Said::of('strategy_core.books.not_added') : null,
        );
    }
}
