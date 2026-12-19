<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Domain\Access\CompanyContext;
use App\Models\Company;
use App\Models\OdooConnection;
use Illuminate\Database\Eloquent\Collection;

/**
 * Where a record came from: which of the owner's companies holds it, and which connected
 * Odoo account it was mirrored out of.
 *
 * V3 §21–§25 ask every 360° view to say this in words — "source company", "source
 * connection", a product's "selling companies". A record view that does not is a screen the
 * owner has to recognise the document from: two of their Odoo accounts both number an order
 * `SO0042`, and a page headed `SO0042` with a customer and a total under it is the same page
 * for both.
 *
 * ## Why this is a scoping question and not only a labelling one
 *
 * An Odoo account's NAME is itself information about the owner's business. A reader granted
 * one company in one account must not be told that a second account exists, what it is
 * called, or that this record belongs to it — so the name is served only when the record's
 * own `odoo_connection_id` is inside the reader's grant, computed the same way
 * `DashboardBuilderController::grantedConnectionIds()` computes it: from the companies the
 * grant actually gives, never from the id written on the row. Where it is not, the field is
 * null and says why, rather than being quietly absent: "the account could not be named" and
 * "this record has no account" are different statements.
 *
 * The companies are filtered the same way, against `grantedIds()` rather than the request's
 * current selection. **That choice is defence in depth and nothing more, and it is worth being
 * exact about which.** A record outside the current selection never reaches this resource: every
 * `show()` opens with `abort_unless($this->companies->allows($record->company_id), 404)`, and
 * `allows()` reads the selection — so the stronger reading, that a reader narrowed to company A
 * still gets a company B record named, describes a request that answers 404 before any resource
 * runs. The grant is used here because a resource that filters by the narrower of the two cannot
 * be wrong when a caller arrives by some other route; it is not what makes today's answers right.
 * `RecordSourceTest` pins both halves: what this does hold, and the 404 that makes the rest moot.
 */
final class RecordSourceResource
{
    /** The reader holds no company in the account this record was stamped with. */
    public const NOT_PERMITTED = 'not_permitted';

    /**
     * No account could be read for this record: the row carried none, or a commercial
     * identity's rows could not be narrowed to one. Distinct from NOT_PERMITTED, which means
     * an account was read and deliberately not named.
     */
    public const NOT_RESOLVED = 'not_resolved';

    /**
     * One document: an order, an invoice, a payment, a product.
     *
     * `$companyId` is null for the rows Odoo shares between the companies of one database —
     * every product it does not pin to a company. Those have no source company to name, and
     * the connection then carries the whole of the answer.
     *
     * @return array<string, mixed>
     */
    public static function forRecord(CompanyContext $context, ?int $companyId, ?int $connectionId): array
    {
        return self::build($context, $companyId === null ? [] : [$companyId], $connectionId);
    }

    /**
     * One commercial identity: a customer or a supplier.
     *
     * An identity is not a row, so it has no single company. A hospital that buys from two
     * of the owner's companies is one customer with two companies behind it, and §21 and §25
     * both ask for them by name. The connection comes from the identity itself: a counterparty
     * identity IS `(odoo_connection_id, commercial partner Odoo id)`, so the account is one half
     * of what the caller was asked for and nothing has to be inferred from the company rows.
     *
     * @param  list<int>  $companyIds
     * @param  ?int  $connectionId  the account the identity names, where the caller holds one
     * @return array<string, mixed>
     */
    public static function forIdentity(CompanyContext $context, array $companyIds, ?int $connectionId = null): array
    {
        $ids = array_map(intval(...), $companyIds);

        /*
         * `$connectionId` is the whole answer where it is given, and it now always is for a
         * customer or a supplier: the identity in the URL carries it.
         *
         * The fallback below is what this did before the identity became a pair, and it is kept
         * for a caller that has only a company list. A contact Odoo shares between the companies
         * of one database carries no company, so such an identity resolved to no company row at
         * all and there was nothing to read the account off. Where the reader's scope reached
         * exactly one account, naming it was not a guess: `CompanyScope` matches a shared contact
         * by connection, so the only account a row this reader could see could have come from was
         * that one. Where the scope reached two, it WAS a guess and none was named — and that
         * withheld account name was the only thing anywhere in the platform that noticed a scope
         * spanning two accounts. It is no longer load-bearing: the figures beside it are now
         * keyed on the pair and are right whatever the scope spans.
         */
        if ($connectionId === null) {
            $inScope = $context->connectionIds();
            $connectionId = $ids === [] && count($inScope) === 1 ? $inScope[0] : null;
        }

        return self::build($context, $ids, $connectionId);
    }

    /**
     * V3 §25's "selling companies": which of the owner's companies have actually sold this
     * product, which is a different question from which company Odoo pinned it to.
     *
     * Odoo shares a product between the companies of one database, so most products carry no
     * company at all and `source.companies` is empty for them. The useful answer is derived from
     * the order lines: a company that has an order line for this product sells it. Named
     * companies only — the same `CompanySummaryResource` the source block uses, so the owner's
     * own rename of a company reads the same here as everywhere else.
     *
     * Over all mirrored history rather than the screen's period, deliberately: "which of my
     * companies sell this" is an identity fact, and a company that sold it last year still
     * sells it. The screens say which it is.
     *
     * @param  list<int>  $companyIds  the company ids the order lines named
     * @return list<array<string, mixed>>
     */
    public static function sellingCompanies(CompanyContext $context, array $companyIds): array
    {
        return self::companies($context, array_map(intval(...), $companyIds))
            ->map(static fn (Company $company): array => CompanySummaryResource::make($company)->resolve())
            ->values()
            ->all();
    }

    /**
     * @param  list<int>  $companyIds
     * @return array<string, mixed>
     */
    private static function build(CompanyContext $context, array $companyIds, ?int $connectionId): array
    {
        $companies = self::companies($context, $companyIds);

        // No column to read: take the account from the companies themselves. Where they
        // disagree — which inside one grant means the row set spans two Odoo accounts —
        // nothing here may pick one, so none is named.
        if ($connectionId === null) {
            $ofCompanies = $companies->pluck('odoo_connection_id')->map(intval(...))->unique()->values();
            $connectionId = $ofCompanies->count() === 1 ? (int) $ofCompanies->first() : null;
        }

        $connection = self::connection($context, $connectionId);

        return [
            'companies' => $companies
                ->map(static fn (Company $company): array => CompanySummaryResource::make($company)->resolve())
                ->values()
                ->all(),
            'connection' => $connection,
            'connection_unavailable_reason' => $connection !== null
                ? null
                : ($connectionId === null ? self::NOT_RESOLVED : self::NOT_PERMITTED),
            /*
             * True where naming the account would only print the company's name a second
             * time — one Odoo account called "Premier Group" holding one company called
             * "Premier Group". The screens read it and draw one line instead of two: a record
             * view is a business document, and a document does not state its own filing twice.
             *
             * Said here rather than left to each client because the comparison is between two
             * strings only the server holds both of, and three clients comparing them
             * separately is three chances to compare them differently.
             */
            'connection_matches_company' => $connection !== null
                && $companies->count() === 1
                && self::sameName((string) $connection['name'], (string) $companies->first()->displayName()),
        ];
    }

    /**
     * The source companies, narrowed to the ones this reader is granted.
     *
     * `Company` carries no global scope of its own, so narrowing is this method's own job. The
     * intersection is, however, redundant against every caller that exists: `forRecord()` runs
     * past the controller's `allows()` 404, `forIdentity()` is fed `company_ids` that
     * `PartnerIdentity::profilesFor()` has already filtered by company *and* connection, and
     * `sellingCompanies()` is fed ids off `SalesOrderItem`, whose own `CompanyScoped` global
     * scope has already narrowed them. Removing it leaves every test in `RecordSourceTest`
     * green, which was checked against all three callers. It stays because an unscoped list of
     * company names is the kind of thing a future caller hands in by accident, and the cost of
     * the intersection is one `array_intersect` on a list of single digits.
     *
     * @param  list<int>  $companyIds
     * @return Collection<int, Company>
     */
    private static function companies(CompanyContext $context, array $companyIds): Collection
    {
        $granted = array_values(array_intersect($context->grantedIds(), array_unique($companyIds)));

        if ($granted === []) {
            return Company::query()->whereRaw('1 = 0')->get();
        }

        return Company::query()
            // Eager, because `CompanySummaryResource` reads the account's name off each company.
            // It reads it without lazy loading either way — `connectionName()` queries the
            // relation explicitly when it is not loaded — so this is one query instead of one
            // per company rather than a correctness fix. A customer who trades with six
            // companies is the ordinary case this costs.
            ->with('connection:id,name')
            ->whereIn('id', $granted)
            ->orderBy('sequence')
            ->orderBy('id')
            ->get();
    }

    /**
     * The account's name, or nothing at all.
     *
     * @return array{id: int, name: string}|null
     */
    private static function connection(CompanyContext $context, ?int $connectionId): ?array
    {
        if ($connectionId === null || ! in_array($connectionId, self::grantedConnectionIds($context), true)) {
            return null;
        }

        $connection = OdooConnection::query()->find($connectionId, ['id', 'name']);

        if ($connection === null) {
            return null;
        }

        return ['id' => (int) $connection->id, 'name' => (string) $connection->name];
    }

    /**
     * The Odoo accounts this reader holds a company in.
     *
     * Derived from the grant and not from the request's selection, the same choice
     * `DashboardBuilderController::grantedConnectionIds()` makes — and, as the class docblock
     * says, defence in depth rather than the reason any answer here is right: the controller's
     * `allows()` check has already refused a record outside the selection with a 404.
     *
     * @return list<int>
     */
    private static function grantedConnectionIds(CompanyContext $context): array
    {
        $granted = $context->grantedIds();

        if ($granted === []) {
            return [];
        }

        return Company::query()
            ->whereIn('id', $granted)
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->sort()
            ->values()
            ->all();
    }

    /** Two names that would read as one line. Case and surrounding space are not a difference. */
    private static function sameName(string $a, string $b): bool
    {
        return mb_strtolower(trim($a)) === mb_strtolower(trim($b));
    }
}
