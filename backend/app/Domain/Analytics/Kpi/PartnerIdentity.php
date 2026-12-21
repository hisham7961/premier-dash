<?php

declare(strict_types=1);

namespace App\Domain\Analytics\Kpi;

use App\Domain\Access\CompanyContext;
use App\Domain\Analytics\Support\Metric;
use App\Models\Company;
use App\Models\Partner;
use App\Models\Scopes\CompanyScope;
use App\Models\Scopes\PresentInOdooScope;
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
 *
 * ## The identity is a pair, not an Odoo id
 *
 * An Odoo id identifies a partner only inside one database, and Odoo numbers every database's
 * partners from 1. So the identity carries the account as well: `(odoo_connection_id,
 * COALESCE(commercial_partner_odoo_id, odoo_id))`, rendered as the token
 * {@see CounterpartyKey} parses back out of a URL. See that class for what the bare id did.
 *
 * The *row filter* below was already right and is unchanged — `connectionsOf()` and the
 * `whereIn('odoo_connection_id', …)` on every query. What was wrong was the **grouping key**
 * beside it, which is this class's constants and the `DISTINCT ON`/`ORDER BY`/`groupBy` built
 * from them.
 */
final class PartnerIdentity
{
    /**
     * The identity as it reads against the partner mirror itself: the pair, as a token.
     *
     * Text, not a number. `integer || text` is text in PostgreSQL, so this groups and joins on
     * the pair while producing exactly the string {@see CounterpartyKey} renders — no
     * translation between what SQL grouped on and what a URL carries.
     *
     * Null is preserved: `text || null` is null, so a partner row with no identifiable id stays
     * null and is dropped by the callers' `whereNotNull('identity')` rather than becoming 0.
     */
    public const PARTNER = "odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || COALESCE(commercial_partner_odoo_id, odoo_id)";

    /**
     * The Odoo-id half on its own.
     *
     * For `ORDER BY` and `DISTINCT ON`, where grouping on the two columns rather than on their
     * concatenation lets PostgreSQL use the `(odoo_connection_id, COALESCE(…))` index instead of
     * sorting on an expression it cannot index. Also what `contactsUnder()` compares, which is
     * already narrowed to one connection by the time it runs.
     */
    public const PARTNER_ODOO_ID = 'COALESCE(commercial_partner_odoo_id, odoo_id)';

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
     * The identity on a document table: the pair, as the same token {@see Partner} produces.
     *
     * Qualified by table, because every use of it sits beside a join to the partner mirror and
     * both sides have columns of these names.
     *
     * There used to be an `onDocument()` beside this returning the commercial Odoo id alone, and
     * every caller of it was grouping, ranking or filtering a document table by counterparty —
     * which is the merge this class's pair-keying exists to stop. It is deleted rather than kept
     * for the one honest use it had (a join key against `partners.odoo_id`, beside an
     * `odoo_connection_id` predicate), because the three sites that needed that spell it out, and
     * a public helper returning the wrong half of an identity is the next author's trap.
     *
     * Null when the document names no partner — `text || null` is null in PostgreSQL — so such a
     * row is dropped by the callers' `whereNotNull('identity')` instead of joining every other
     * unknown partner in bucket 0.
     */
    public static function identityOnDocument(string $table): string
    {
        return "{$table}.odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || "
            ."COALESCE({$table}.commercial_partner_odoo_id, {$table}.partner_odoo_id)";
    }

    /**
     * {@see Partner}, qualified by a `partners` alias.
     *
     * Needed wherever the partner mirror sits beside another table that also has an
     * `odoo_connection_id` — the self-join in {@see contacts()} is the case that matters, and an
     * unqualified expression there is an ambiguous-column error rather than a wrong answer,
     * which is the better of the two ways to get it wrong.
     */
    public static function identityOnPartners(string $alias): string
    {
        return "{$alias}.odoo_connection_id || '".CounterpartyKey::SEPARATOR."' || "
            ."COALESCE({$alias}.commercial_partner_odoo_id, {$alias}.odoo_id)";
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
                'DISTINCT ON (odoo_connection_id, '.self::PARTNER_ODOO_ID.') '.self::PARTNER
                ." as identity, COALESCE(NULLIF(display_name, ''), name) as display_name, odoo_id, odoo_connection_id"
            )
            // A shared contact carries company_id NULL and belongs to every company — of its own
            // Odoo account. See connectionsOf() for why the second predicate is not optional.
            ->where(function ($q) use ($companyIds): void {
                $q->whereIn('company_id', $companyIds)->orWhereNull('company_id');
            })
            ->whereIn('odoo_connection_id', $this->connectionsOf($companyIds))
            /*
             * On the same removal basis as {@see self::profilesFor()}.
             *
             * This is a query-builder read, so no global scope reaches it and nothing wrote the
             * predicate out: a partner reconciliation had marked `removed_at` on was still a head
             * here, so the list counted its identity in `meta.total` and then served no row for
             * it — `profilesFor()` is an Eloquent read and refuses the same identity. A page of
             * nineteen rows said twenty, and the twentieth was unfindable at any page size.
             *
             * It also decided the `sort=name` key, over a population the served name was not
             * picked from, so two identities could order by a name neither row showed.
             */
            ->whereNull('removed_at')
            /*
             * One head per (account, identity), not per identity. `DISTINCT ON` over the bare id
             * returned ONE row for a partner id two accounts both hold, and `is_company desc, id`
             * then decided which account's name every reader saw — so Alpha's counterparty was
             * named "Beta Shared Hospital" and carried Beta's email and VAT.
             *
             * The two columns rather than the concatenation of them, so the index that leads with
             * `odoo_connection_id` can serve the sort.
             */
            ->orderByRaw('odoo_connection_id')
            ->orderByRaw(self::PARTNER_ODOO_ID)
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
     * `DISTINCT ON (odoo_connection_id, odoo_id)` is load-bearing, and both halves of it are.
     * Two Odoo connections can both hold a partner with the same `odoo_id`: without the id the
     * join would multiply every matching document row — a double-counted total, which is worse
     * than a short one — and without the connection the deduplication itself would drop one of
     * the two accounts' contacts and file its documents under the other's counterparty. The
     * class docblock's original note had the multiplication half and not the merge half.
     *
     * @param  list<int>  $companyIds
     */
    public function contacts(array $companyIds): QueryBuilder
    {
        return DB::table('partners as contact')
            ->joinSub(
                $this->heads($companyIds),
                'head',
                // On the pair. Joining `head.identity` to the contact's bare id matched a head in
                // the other account, so a document in Alpha resolved to Beta's counterparty.
                fn ($join) => $join->on('head.identity', '=', DB::raw(self::identityOnPartners('contact'))),
            )
            ->where(function ($q) use ($companyIds): void {
                $q->whereIn('contact.company_id', $companyIds)->orWhereNull('contact.company_id');
            })
            ->whereIn('contact.odoo_connection_id', $this->connectionsOf($companyIds))
            // The same removal basis as `heads()` above, and for the same reason: this is the
            // join that decides which identity a document belongs to, and an identity it can
            // produce that `profilesFor()` refuses is a row nobody can open.
            ->whereNull('contact.removed_at')
            ->selectRaw(
                'DISTINCT ON (contact.odoo_connection_id, contact.odoo_id) contact.odoo_id as odoo_id, '
                .'contact.odoo_connection_id as odoo_connection_id, head.identity as identity, head.display_name as display_name'
            )
            ->orderBy('contact.odoo_connection_id')
            ->orderBy('contact.odoo_id')
            ->orderBy('contact.id');
    }

    /**
     * Identities whose contact rows match a search term.
     *
     * Done once, in SQL, rather than by building every counterparty and discarding most.
     *
     * Returns identity tokens, so a search that matches a partner id both accounts hold yields
     * two identities rather than one the caller cannot tell apart.
     *
     * @param  list<int>  $companyIds
     * @return list<string>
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
            ->filter(static fn ($value): bool => $value !== null)
            ->map(static fn ($value): string => (string) $value)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * The display record for each identity, assembled from however many contact rows it has.
     *
     * Keyed by identity token, so two accounts' partner 42 are two profiles with each account's
     * own name, email and VAT rather than one profile holding the pair of them.
     *
     * @param  list<string>  $identities  identity tokens
     * @param  list<int>  $companyIds
     * @return array<string, array<string, mixed>>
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

            $out[(string) $identity] = [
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
     * The identity being a pair now settles that twice over: the query is narrowed to the one
     * account the identity names, intersected with the accounts the companies reach — so an
     * identity from an account the reader holds no company in resolves to no contacts at all
     * rather than to the other account's branches.
     *
     * The Odoo ids alone are not a filter. Every caller must pair this with
     * `where('odoo_connection_id', $identity->connectionId)` on the document table, because a
     * `whereIn('partner_odoo_id', …)` with no account predicate matches the other account's
     * documents at the same ids. {@see SupplierDirectory::orderQuery()} is the pattern.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function contactsUnder(CounterpartyKey $identity, array $companyIds): array
    {
        $connections = $this->connectionsOf($companyIds);
        $key = (string) $identity.'@'.implode(',', $connections);

        if (array_key_exists($key, $this->contacts)) {
            return $this->contacts[$key];
        }

        $ids = in_array($identity->connectionId, $connections, true)
            ? Partner::query()
                ->withoutGlobalScope(CompanyScope::class)
                /*
                 * Removed contacts included, deliberately — the opposite of `heads()` above,
                 * because this answers a different question.
                 *
                 * `heads()` answers "who is this customer", and an identity Odoo no longer holds
                 * is not one. This answers "which documents are this customer's", and a payment
                 * received from a branch that has since been merged away in Odoo is still this
                 * customer's payment: the payment row itself is present. With the scope on, that
                 * payment was dropped from `window.collected` and from `recent_payments` while
                 * `open_balance` — which comes from the invoice's own residual, already netted by
                 * Odoo — still counted it, so the three tiles on one screen did not reconcile.
                 */
                ->withoutGlobalScope(PresentInOdooScope::class)
                ->where('odoo_connection_id', $identity->connectionId)
                ->whereRaw(self::PARTNER_ODOO_ID.' = ?', [$identity->odooId])
                ->pluck('odoo_id')
                ->map(static fn ($value): int => (int) $value)
                ->all()
            : [];

        return $this->contacts[$key] = array_values(array_unique([$identity->odooId, ...$ids]));
    }

    /**
     * Narrow a document query to one counterparty, where the table has no commercial column.
     *
     * `account.payment`, `stock.move` and `purchase.order` carry no `commercial_partner_odoo_id`
     * — Odoo writes none on any of them — so the identity goes in as the set of contacts beneath
     * it. Both halves of the identity are applied: the contact ids AND the account they belong
     * to. The ids alone are not a filter, because an Odoo id names a contact only inside one Odoo
     * database and the other account's documents sit at the same ids.
     *
     * One method rather than the same two lines in five controllers, which is how one of the five
     * ends up without the second line.
     *
     * @param  Builder<covariant \Illuminate\Database\Eloquent\Model>  $query
     * @param  list<int>  $companyIds
     */
    public function narrowToIdentityByContacts(Builder $query, CounterpartyKey $identity, array $companyIds): void
    {
        $query->where('odoo_connection_id', $identity->connectionId)
            ->whereIn('partner_odoo_id', $this->contactsUnder($identity, $companyIds));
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
