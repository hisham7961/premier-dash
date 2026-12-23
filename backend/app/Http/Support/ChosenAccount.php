<?php

declare(strict_types=1);

namespace App\Http\Support;

use App\Domain\Access\CompanyContext;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Http\Request;

/**
 * The one Odoo account a page about the accounts is asked for, and those it can be asked for.
 *
 * Every such page speaks of one account: each is read with its own key and on its own schedule, so there
 * is no such thing as how all of them are doing together. The page names the account it shows, and offers
 * the others by name instead of leaving them out.
 */
final readonly class ChosenAccount
{
    public function __construct(private CompanyContext $context) {}

    /**
     * The account the request names, where its reader administers it. Nobody learns from the answer that
     * another one exists.
     *
     * Where none is named: the first one that is being read, of those this reader administers.
     *
     * @param  bool  $byCompany  whether the page shows figures of companies, so that it opens on the
     *                           account in which the company is kept that its reader is looking at
     */
    public function of(Request $request, bool $byCompany = false): OdooConnection
    {
        if (! $request->filled('connection_id')) {
            $administered = $this->context->administeredConnectionIds();
            $lookingAt = $byCompany ? array_intersect($this->context->connectionIds(), $administered) : [];

            return OdooConnection::query()
                ->whereIn('id', $lookingAt === [] ? $administered : $lookingAt)
                ->orderByDesc('is_active')
                ->orderBy('id')
                ->firstOrFail();
        }

        $account = OdooConnection::query()->findOrFail($request->integer('connection_id'));

        abort_unless($this->context->administersConnection($account->id), 404);

        return $account;
    }

    /**
     * The accounts this reader can choose between, each with those of its companies they may see.
     *
     * @return list<array{id: int, name: string, is_active: bool, companies: list<array{id: int, name: string}>}>
     */
    public function choices(): array
    {
        $companies = Company::query()
            ->whereIn('id', $this->context->grantedIds())
            ->orderBy('sequence')
            ->orderBy('id')
            ->get(['id', 'name', 'odoo_connection_id'])
            ->groupBy('odoo_connection_id');

        return OdooConnection::query()
            ->whereIn('id', $this->context->administeredConnectionIds())
            ->orderBy('id')
            ->get(['id', 'name', 'is_active'])
            ->map(static fn (OdooConnection $account): array => [
                ...$account->only(['id', 'name', 'is_active']),
                'companies' => array_values(array_map(
                    static fn (Company $company): array => $company->only(['id', 'name']),
                    $companies->get($account->id)?->all() ?? [],
                )),
            ])
            ->all();
    }
}
