<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\Partner;
use App\Models\Scopes\CompanyScope;
use Brick\Math\BigDecimal;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;

/**
 * Who one counterparty is, across contact rows and across companies.
 *
 * Odoo keeps a hospital's purchasing office, its three delivery addresses and its accounts
 * department as four `res.partner` records under one commercial parent. An owner asking "who
 * are my biggest customers" or "which supplier did we commit most to" means the hospital, not
 * one of its four rows. Everything here groups on `COALESCE(commercial_partner_odoo_id,
 * odoo_id)`, which also makes a contact that exists in both companies read as one counterparty
 * with two companies' trade behind it rather than as two.
 *
 * Shared by the customer and supplier directories because the question is identical on both
 * sides: the same hospital can be a customer of one company and a supplier to another, and it
 * must carry the same identity and the same name on both screens. What differs — which
 * documents count, which permissions gate the money, whether a figure is revenue or a
 * commitment — stays in the directories.
 */
final class PartnerIdentity
{
    /** The identity expression as it reads against the partner mirror itself. */
    public const PARTNER = 'COALESCE(commercial_partner_odoo_id, odoo_id)';

    /** How many contact rows one search term may match before it stops being a search. */
    private const SEARCH_LIMIT = 5000;

    /** @var array<string, list<int>> contacts under one identity, memoised per request */
    private array $contacts = [];

    /** @var array<string, list<int>> the connections a company set belongs to, memoised per request */
    private array $connections = [];

    /**
     * The Odoo accounts the given companies belong to.
     *
     * Every query in this class has to carry this as well as the company list, and the reason is
     * the shared contact. `partners.company_id` is NULL for a `res.partner` Odoo shares across
     * the companies of one database, which is why each predicate below reads
     * `company_id IN (…) OR company_id IS NULL`. That `OR` is correct within one account and
     * wrong across two: without a connection predicate it matches every shared contact in the
     * installation, so a document in one Odoo account could resolve its counterparty's name from
     * a partner in another — and a reader with no company in scope at all matched *only* the
     * `IS NULL` branch, which is to say every shared contact of every account.
     *
     * The set is derived from the companies rather than passed in, so no caller can widen it:
     * {@see CompanyContext::connectionIds()} derives it the same way and for
     * the same reason. An empty company list yields an empty connection list, and
     * `whereIn('odoo_connection_id', [])` matches nothing — which is the direction this should
     * fail in.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    private function connectionsOf(array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }

        sort($companyIds);
        $key = implode(',', $companyIds);

        return $this->connections[$key] ??= Company::query()
            ->whereIn('id', $companyIds)
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * The identity expression on a document table that carries its own commercial column.
     *
     * Qualified by table, because every use of it sits beside a join to the partner mirror
     * and both sides have a column of that name.
     */
    public static function onDocument(string $table): string
    {
        return "COALESCE({$table}.commercial_partner_odoo_id, {$table}.partner_odoo_id)";
    }

    /**
     * One display row per identity: the company record where there is one, otherwise the
     * earliest contact.
     *
     * Used as a join target so a document table resolves to one named counterparty. Taking
     * any matching row instead would rename the counterparty whenever a new delivery address
     * happened to sync first.
     *
     * @param  list<int>  $companyIds
     */
    public function heads(array $companyIds): QueryBuilder
    {
        return DB::table('partners')
            ->selectRaw(
                'DISTINCT ON ('.self::PARTNER.') '.self::PARTNER." as identity, COALESCE(NULLIF(display_name, ''), name) as display_name, odoo_id"
            )
            // A shared contact carries company_id NULL and belongs to every company — of its own
            // Odoo account. See connectionsOf() for why the second predicate is not optional.
            ->where(function ($q) use ($companyIds): void {
                $q->whereIn('company_id', $companyIds)->orWhereNull('company_id');
            })
            ->whereIn('odoo_connection_id', $this->connectionsOf($companyIds))
            ->orderByRaw(self::PARTNER)
            ->orderByRaw('is_company desc')
            ->orderBy('id');
    }

    /**
     * One row per contact, carrying the identity it belongs to and that identity's name.
     *
     * For documents that carry no commercial partner column of their own — `purchase.order`
     * is the one that matters here — the join has to go the other way round from the customer
     * side: match the document's `partner_odoo_id` against every contact, and read the
     * identity off the contact. Joining against {@see heads()} instead silently drops every
     * document placed with a branch: that subquery holds one row per identity, so an order
     * addressed to a supplier's warehouse matches nothing and the supplier's committed total
     * comes back short by exactly those orders.
     *
     * `DISTINCT ON (odoo_id)` is load-bearing. Two Odoo connections can both hold a partner
     * with the same `odoo_id`, and without it the join would multiply every matching document
     * row — a double-counted total, which is worse than a short one.
     *
     * @param  list<int>  $companyIds
     */
    public function contacts(array $companyIds): QueryBuilder
    {
        return DB::table('partners as contact')
            ->joinSub(
                $this->heads($companyIds),
                'head',
                fn ($join) => $join->on('head.identity', '=', DB::raw('COALESCE(contact.commercial_partner_odoo_id, contact.odoo_id)')),
            )
            ->where(function ($q) use ($companyIds): void {
                $q->whereIn('contact.company_id', $companyIds)->orWhereNull('contact.company_id');
            })
            ->whereIn('contact.odoo_connection_id', $this->connectionsOf($companyIds))
            ->selectRaw('DISTINCT ON (contact.odoo_id) contact.odoo_id as odoo_id, head.identity as identity, head.display_name as display_name')
            ->orderBy('contact.odoo_id')
            ->orderBy('contact.id');
    }

    /**
     * Identities whose contact rows match a search term.
     *
     * Done once, in SQL, rather than by building every counterparty and discarding most.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function matching(array $companyIds, string $search): array
    {
        return Partner::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where(function (Builder $q) use ($companyIds): void {
                $q->whereIn('company_id', $companyIds)->orWhereNull('company_id');
            })
            ->whereIn('odoo_connection_id', $this->connectionsOf($companyIds))
            ->search($search)
            ->distinct()
            ->limit(self::SEARCH_LIMIT)
            ->pluck(DB::raw(self::PARTNER.' as identity'))
            ->map(static fn ($value): int => (int) $value)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The display record for each identity, assembled from however many contact rows it has.
     *
     * @param  list<int>  $identities
     * @param  list<int>  $companyIds
     * @return array<int, array<string, mixed>>
     */
    public function profilesFor(array $identities, array $companyIds, ?string $search = null): array
    {
        if ($identities === []) {
            return [];
        }

        $rows = Partner::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->where(fn (Builder $q) => $q->whereIn('company_id', $companyIds)->orWhereNull('company_id'))
            ->whereIn('odoo_connection_id', $this->connectionsOf($companyIds))
            ->whereRaw(self::PARTNER.' IN ('.implode(',', array_fill(0, count($identities), '?')).')', $identities)
            ->search($search)
            ->selectRaw(self::PARTNER.' as identity, partners.*')
            ->orderByDesc('is_company')
            ->orderBy('id')
            ->get()
            ->groupBy('identity');

        $out = [];

        foreach ($rows as $identity => $group) {
            $head = $group->first();

            $out[(int) $identity] = [
                'name' => (string) ($head->display_name ?: $head->name),
                'is_company' => (bool) $head->is_company,
                'email' => $group->firstWhere('email', '!=', null)?->email,
                'phone' => $group->firstWhere('phone', '!=', null)?->phone
                    ?? $group->firstWhere('mobile', '!=', null)?->mobile,
                'city' => $head->city,
                'country_name' => $head->country_name,
                'vat' => $head->vat,
                'contacts' => $group->count(),
                'company_ids' => $group->pluck('company_id')->filter()->unique()->values()->all(),
                // Odoo's own roles, from any contact under the identity.
                'is_customer' => $group->contains(fn ($row): bool => (int) $row->customer_rank > 0),
                'is_supplier' => $group->contains(fn ($row): bool => (int) $row->supplier_rank > 0),
            ];
        }

        return $out;
    }

    /**
     * Every contact Odoo keeps under one identity, by Odoo id.
     *
     * For the tables that carry no commercial column of their own — `account.payment` has
     * none, and neither does `purchase.order` — the identity has to be applied as a set of
     * contact ids instead. The identity itself is always included: a document can name a
     * partner whose row has not been mirrored yet, and leaving it out would silently
     * understate the total.
     *
     * The company list is here for the connection it implies, not to filter contacts by company:
     * a document placed with one company's branch of a counterparty still belongs to the
     * identity, and narrowing by company would drop it. What it must not do is reach into
     * another Odoo account, where the same `odoo_id` means a different counterparty.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function contactsUnder(int $identity, array $companyIds): array
    {
        $connections = $this->connectionsOf($companyIds);
        $key = $identity.'@'.implode(',', $connections);

        if (array_key_exists($key, $this->contacts)) {
            return $this->contacts[$key];
        }

        $ids = Partner::query()
            ->withoutGlobalScope(CompanyScope::class)
            ->whereIn('odoo_connection_id', $connections)
            ->whereRaw(self::PARTNER.' = ?', [$identity])
            ->pluck('odoo_id')
            ->map(static fn ($value): int => (int) $value)
            ->all();

        return $this->contacts[$key] = array_values(array_unique([$identity, ...$ids]));
    }

    /**
     * Rank two money figures, with an unavailable one sorting below every known amount.
     *
     * An unavailable figure is not zero and not "small": it is a figure that could not be
     * converted honestly. Sorting it as zero would plant it in the middle of the list as if
     * it were a fact.
     */
    public static function compareMetric(Metric $a, Metric $b): int
    {
        return self::compareRanks(self::rankOf($a), self::rankOf($b));
    }

    /**
     * What a figure sorts by, worked out once.
     *
     * Comparing two metrics means reading a decimal string out of each and building a
     * `BigDecimal` from it, and a sort pays that n log n times: ranking 6,000 customers is about
     * 75,000 comparisons and 150,000 constructions, measured at roughly 600 ms of the customer
     * list's time on premier_bench. Computing the value once per row and comparing the values
     * gives the same order for 6,000 constructions.
     *
     * Null is the unavailable figure, kept apart from zero on purpose — see `compareMetric`.
     */
    public static function rankOf(Metric $metric): ?BigDecimal
    {
        $value = $metric->state === Metric::UNAVAILABLE ? null : $metric->decimal();

        return $value === null ? null : BigDecimal::of($value);
    }

    /**
     * Rank two values from `rankOf`, with an unavailable one below every known amount.
     */
    public static function compareRanks(?BigDecimal $a, ?BigDecimal $b): int
    {
        if ($a === null && $b === null) {
            return 0;
        }

        if ($a === null) {
            return -1;
        }

        if ($b === null) {
            return 1;
        }

        return $a->compareTo($b);
    }

    /**
     * Narrow a resolved company scope to one company, or to nothing.
     *
     * Narrowing only. A company outside the resolved scope yields an empty set, never an
     * error that would confirm the company exists.
     *
     * @return list<int>
     */
    public static function narrow(MetricContext $context, ?int $requested): array
    {
        if ($requested === null) {
            return $context->companyIds;
        }

        return in_array($requested, $context->companyIds, true) ? [$requested] : [];
    }
}
