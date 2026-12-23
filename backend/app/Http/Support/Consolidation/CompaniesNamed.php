<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Models\Company;

/**
 * Companies by name, each with the Odoo account it is kept in.
 *
 * For companies the reader holds. A group is kept in several accounts, and two of its companies may
 * have one name, so a company is never named here without its account.
 */
final class CompaniesNamed
{
    /**
     * @param  iterable<int|string|null>  $ids
     * @return array<int, array{id: int, name: string, currency: string|null, connection: array{id: int, name: string}|null}>
     */
    public static function of(iterable $ids): array
    {
        $ids = collect($ids)->filter()->map(intval(...))->unique()->values()->all();

        return $ids === [] ? [] : Company::query()->whereIn('id', $ids)->with('connection:id,name')->orderBy('id')->get()
            ->mapWithKeys(static fn (Company $company): array => [(int) $company->id => [
                'id' => (int) $company->id,
                'name' => $company->displayName(),
                'currency' => $company->currency_code,
                'connection' => $company->connection === null ? null : ['id' => (int) $company->connection->id, 'name' => (string) $company->connection->name],
            ]])
            ->all();
    }
}
