<?php

declare(strict_types=1);

namespace App\Http\Support\Consolidation;

use App\Domain\Access\CompanyContext;
use App\Models\Company;

/**
 * Companies by name, each with the Odoo account it is kept in.
 *
 * Only companies the reader holds. A combined view of some of a group rests on a policy of all of it,
 * which may take its rates from a company that is not in the report and not the reader's to know of. A
 * group is kept in several accounts, and two of its companies may have one name, so a company is never
 * named here without its account.
 */
final class CompaniesNamed
{
    /**
     * @param  iterable<int|string|null>  $ids
     * @return array<int, array{id: int, name: string, currency: string|null, connection: array{id: int, name: string}|null}> without any the reader does not hold
     */
    public static function of(iterable $ids): array
    {
        // Not `intval(...)`: a collection hands over the key as well, and a number that came as text is read in that base.
        $ids = collect($ids)->filter()->map(static fn (int|string $id): int => (int) $id)->unique()->intersect(app(CompanyContext::class)->heldIds())->values()->all();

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
