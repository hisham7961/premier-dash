<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\ReadOnce;
use App\Models\Company;
use App\Models\OdooConnection;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The resolved business scope for the current request or job.
 *
 * This is the ONLY place a scope is decided. It is always the intersection of what the
 * caller asked for and what the authenticated user is allowed to see — the request can
 * narrow the scope but can never widen it. Frontend filtering is a convenience; this is
 * the security boundary.
 *
 * Registered as a scoped singleton, so one request has exactly one scope and every query,
 * cache key, export and notification in that request agrees on it.
 *
 * ## Two dimensions, not one
 *
 * A company is the unit the owner's staff think in. It is not the unit a stored row is
 * identified by. Two Odoo databases both number their first company 1, their first customer
 * 1 and their first invoice 1, so a scope that names only companies cannot say anything
 * about a row whose company is unset — and Odoo leaves company unset on every contact and
 * product it shares between the companies of one database.
 *
 * So the scope carries the set of **connections** those companies belong to as well.
 * `CompanyScope` reads both: a transactional row is matched by company, and a shared row by
 * connection. Sharing inside one account keeps working; sharing across accounts, which was
 * never sharing but a collision, stops.
 *
 * The connection set is derived from the authorised companies rather than granted
 * separately, so there is one grant to audit and no way for the two to disagree.
 */
final class CompanyContext
{
    /** @var list<int>|null */
    private ?array $companyIds = null;

    /** @var list<int>|null Derived from the authorised companies, never granted directly. */
    private ?array $connectionIds = null;

    private ?User $user = null;

    private bool $unscoped = false;

    /** True when the caller explicitly asked for more than one company. */
    private bool $combined = false;

    /** True inside {@see self::runOver()}: the answer is about the books and not for a reader. */
    private bool $onNobodysBehalf = false;

    /** @var list<int>|null What was in scope before {@see self::runWithout()} left some of it out. */
    private ?array $inView = null;

    /**
     * Resolve the scope for a user and an optional requested subset.
     *
     * @param  list<int>|null  $requestedIds  null means "all companies I may see"
     */
    public function resolve(?User $user, ?array $requestedIds = null): self
    {
        $this->user = $user;
        $this->unscoped = false;
        $this->onNobodysBehalf = false;
        $this->connectionIds = null;
        $this->inView = null;

        $allowed = $this->allowedIdsFor($user);

        if ($requestedIds === null || $requestedIds === []) {
            $this->companyIds = $allowed;
            $this->combined = false;

            return $this;
        }

        $requested = array_values(array_unique(array_map('intval', $requestedIds)));

        // Intersection, server-side. A company the user may not see simply disappears.
        $this->companyIds = array_values(array_intersect($allowed, $requested));
        $this->combined = count($requested) > 1;

        return $this;
    }

    /**
     * The connections the authorised companies belong to.
     *
     * Read by `CompanyScope` for rows Odoo shares between the companies of one database,
     * which carry no company of their own. Derived, cached for the request, and empty
     * whenever the company scope is empty — so a shared row fails closed for exactly the
     * callers a transactional row fails closed for.
     *
     * @return list<int>
     */
    public function connectionIds(): array
    {
        if ($this->connectionIds !== null) {
            return $this->connectionIds;
        }

        $ids = $this->ids();

        if ($ids === []) {
            return $this->connectionIds = [];
        }

        return $this->connectionIds = Company::query()
            ->whereIn('id', $ids)
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->sort()
            ->values()
            ->all();
    }

    public function allowsConnection(int $connectionId): bool
    {
        return in_array($connectionId, $this->connectionIds(), true);
    }

    /**
     * The Odoo accounts this reader ADMINISTERS, which is not the same question as what they
     * may read figures from.
     *
     * `connectionIds()` above is derived from the current selection, and that is right for a
     * scoped read: a figure must never be assembled from an account the reader is not looking
     * at. It is wrong for an administrative screen that offers the account as a choice, in
     * three ways that each lock somebody out of work they are entitled to do:
     *
     *  - narrowing the dashboard to one company would stop the reader administering the other
     *    account they hold;
     *  - `grantedIds()` applies the owner's DESELECTION, which is a statement about what
     *    Premier should show, not about who may administer an integration;
     *  - and an account whose companies have not been mirrored yet — a brand-new one, between
     *    being added and its first sync — reaches no company at all, so nobody could ever open
     *    the sync-health screen that says why its first sync has not happened.
     *
     * So the test is the ACCESS grant: the owner administers every connected account, which
     * is what `is_owner` already means everywhere else, whoever manages the accounts does too, and
     * any other member of staff administers the accounts their `user_company_access` rows reach,
     * before any presentation filter.
     *
     * @return list<int>
     */
    public function administeredConnectionIds(): array
    {
        return $this->user === null ? [] : self::accountsKnownTo($this->user);
    }

    /**
     * The same for one named person, without touching this request's own scope: the accounts whose
     * synchronisation they may read, and those an alert may name to them.
     *
     * Whoever manages the accounts has every one of them on one page already. Somebody who holds no
     * company at all reads the account that is read first: the page about the synchronisation has always
     * answered them, and naming the same account may not be answered otherwise.
     *
     * @return list<int>
     */
    public static function accountsKnownTo(User $user): array
    {
        // An adviser reads what an engagement opens and administers nothing.
        if ($user->isFromOutside()) {
            return [];
        }

        if ($user->is_owner || $user->hasPermission(Permissions::ADMIN_MANAGE_ODOO)) {
            return OdooConnection::query()->orderBy('id')->pluck('id')->map(intval(...))->all();
        }

        $granted = $user->companyAccess()->pluck('company_id');

        return $granted->isEmpty()
            ? array_values(array_filter([OdooConnection::active()?->id]))
            : Company::query()
                ->whereIn('id', $granted)
                ->distinct()
                ->pluck('odoo_connection_id')
                ->map(intval(...))
                ->sort()
                ->values()
                ->all();
    }

    /**
     * The companies this reader may be shown the NAME of on an administrative screen.
     *
     * Not `grantedIds()`, which applies the owner's deselection — a company deselected from
     * Premier is still a company whose mirror is being verified, and a completeness row that
     * loses its name because of a presentation choice is just confusing. Not the selection
     * either, for the reason `administeredConnectionIds()` gives.
     *
     * The owner may be shown every name. Anyone else may be shown the names of the companies
     * their access actually reaches, and no others: the sync-completeness table used to drop
     * every scope for this lookup and so printed the names of companies in Odoo accounts the
     * reader holds nothing in — no figures and no documents, but a list of who the owner
     * trades as, which is not an operations screen's to give away.
     *
     * @return list<int>
     */
    public function nameableCompanyIds(): array
    {
        if ($this->isUnscoped() || $this->user?->is_owner) {
            return Company::query()->pluck('id')->map(intval(...))->values()->all();
        }

        if ($this->user === null) {
            return [];
        }

        return self::givenTo($this->user);
    }

    /**
     * The companies one person was given: the rows that say so, or for somebody from outside the
     * ones whose accounts their engagement opens.
     *
     * @return list<int>
     */
    public static function givenTo(User $user): array
    {
        return ReadOnce::of('companies given to '.$user->id, static fn (): array => $user->isFromOutside()
            ? app(EngagementInForce::class)->companyIds($user)
            : self::namedFor([(int) $user->id])[(int) $user->id] ?? []);
    }

    /**
     * The companies people were given by name, asked of all of them at once. {@see CompanyAuthority::ahead()}
     *
     * @param  list<int>  $people
     * @return array<int, list<int>|null>
     */
    public static function namedFor(array $people): array
    {
        return ReadOnce::among('companies named for ', $people, static fn (array $of): array => DB::table('user_company_access')->whereIn('user_id', $of)->get(['user_id', 'company_id'])
            ->groupBy('user_id')->map(static fn (Collection $its): array => $its->pluck('company_id')->map(intval(...))->all())->all());
    }

    /**
     * Those of these companies that `$reader` holds themselves, for a page about somebody else's access.
     *
     * An owner holds every one of them, a company that was taken out of the platform as well: what
     * somebody was given stays given while it is out.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public static function heldBy(User $reader, array $companyIds): array
    {
        return $reader->is_owner ? $companyIds : array_values(array_intersect($companyIds, self::givenTo($reader)));
    }

    /**
     * The companies one named person can open, without touching this request's own scope.
     *
     * @return list<int>
     */
    public static function openTo(User $user): array
    {
        return array_map(intval(...), (new self)->allowedIdsFor($user));
    }

    /**
     * Those of these companies whose names this reader may be shown, by id.
     *
     * @param  list<int>  $companyIds
     * @return Collection<int, Company>
     */
    public function nameable(array $companyIds): Collection
    {
        return Company::query()
            ->whereKey(array_values(array_intersect($companyIds, $this->nameableCompanyIds())))
            ->orderBy('id')->get()->keyBy('id');
    }

    public function administersConnection(int $connectionId): bool
    {
        return $this->isUnscoped() || in_array($connectionId, $this->administeredConnectionIds(), true);
    }

    /**
     * The scope a BACKGROUND reader gets when nobody chose — V3 §7's single-company default.
     *
     * `resolve($user)` with no ids means "every company this user may see". That is the right
     * answer to the question `CompanyContext` asks, which is only ever "which of these may
     * they see"; it is the wrong answer to "which is this job about", and nothing in the
     * signature says so. Four notification detectors called it that way and therefore always
     * ran against a combined scope — for a reader holding two companies, including two in
     * different Odoo accounts, with the reader never having asked to combine anything and
     * `reports.view_combined` never consulted. The same reader asking the same question on
     * screen gets a 403.
     *
     * So the composition has a name. `ScopeSelection::resolve($user, null)` is where §7 and §8
     * live — the remembered choice if it is still authorised and still permitted, and one
     * company otherwise — and this hands its answer straight to the intersection. A job that
     * means "whatever this person is looking at" calls this; a job that means "these
     * companies" passes them to `resolve()` and says so.
     *
     * It cannot throw: `ScopeSelection::resolve($user, null)` asks for nothing, so there is no
     * combined request to refuse, and a reader who may not combine is narrowed rather than
     * skipped. A caller that genuinely needs the whole grant asks `ScopeSelection` itself with
     * `wantsAll` and handles {@see CombinedScopeNotPermitted}, as the request path does.
     */
    public function resolveDefaultFor(?User $user, ?ScopeSelection $selection = null): self
    {
        if ($user === null) {
            return $this->resolve(null, []);
        }

        $selection ??= app(ScopeSelection::class);

        return $this->resolve($user, $selection->resolve($user, null));
    }

    /**
     * Whether this scope spans more than one company.
     *
     * Combined figures are a reporting feature with a permission of its own (V3 §8), not the
     * shape a request falls into when nobody chose. Callers that publish a single total use
     * this to decide whether that total needs `reports.view_combined`.
     */
    public function isCombined(): bool
    {
        return count($this->ids()) > 1;
    }

    /** Whether the caller asked for several companies, as opposed to being granted several. */
    public function combinedWasRequested(): bool
    {
        return $this->combined;
    }

    /**
     * @return list<int>
     */
    private function allowedIdsFor(?User $user): array
    {
        // A page over several companies asks this again with each of them.
        return $user === null ? [] : ReadOnce::of('companies open to '.$user->id, fn (): array => $this->companiesOpenTo($user));
    }

    /**
     * @return list<int>
     */
    private function companiesOpenTo(User $user): array
    {
        // The owner sees every company discovered from Odoo, including ones added later,
        // with no configuration change — except any they have deselected.
        if ($user->is_owner) {
            return Company::query()
                ->where('is_active', true)
                ->where('is_selected', true)
                ->orderBy('sequence')
                ->pluck('id')
                ->all();
        }

        /*
         * Deselection is applied here, to the granted list, rather than left to each caller.
         *
         * Everything downstream — every scoped query, every export, every AI tool, every
         * cache key — reads the resolved context and nothing else, so this is the one place
         * that makes "the owner does not want this company in Premier" true everywhere at
         * once. Filtering in the UI instead would be the frontend filter V3 §58 forbids as a
         * security boundary, and would leave the AI and the exports answering about a company
         * the owner had removed.
         *
         * NOTE, and deliberately not changed here: this branch does not filter on `is_active`
         * the way the owner's branch above does. A member of staff granted a company that
         * Odoo has since archived still sees it. That asymmetry predates V3; whether an
         * archived company's history should vanish from a staff view is a different question
         * from the one §9 asks, and guessing at it inside a selection change would hide data
         * somebody may be relying on.
         */
        $granted = self::givenTo($user);

        if ($granted === []) {
            return [];
        }

        // Many people were given the same companies, and a page that names all of them asks this of each.
        return ReadOnce::of('of these companies the ones in view '.implode(',', $granted), static fn (): array => Company::query()
            ->whereIn('id', $granted)
            ->where('is_selected', true)
            ->orderBy('sequence')
            ->pluck('id')
            ->map(intval(...))
            ->values()
            ->all());
    }

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        return $this->companyIds ?? [];
    }

    /**
     * What this reader is looking at, also while a piece of work leaves some of it out.
     *
     * For the little that is about no company's books, such as whose exchange rates turn a foreign fee
     * into the reader's currency. Whatever reads a record asks {@see ids()}.
     *
     * @return list<int>
     */
    public function inView(): array
    {
        return $this->inView ?? $this->ids();
    }

    public function isEmpty(): bool
    {
        return $this->ids() === [];
    }

    public function isSingle(): bool
    {
        return count($this->ids()) === 1;
    }

    public function first(): ?int
    {
        return $this->ids()[0] ?? null;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    public function allows(int $companyId): bool
    {
        return in_array($companyId, $this->ids(), true);
    }

    /**
     * Every company an answer may be about, whichever one is being looked at.
     *
     * The whole grant, for a reader. For work done on nobody's behalf there is no grant, and it is the
     * companies the work was given.
     *
     * @return list<int>
     */
    public function heldIds(): array
    {
        return $this->onNobodysBehalf ? $this->ids() : array_values(array_map(intval(...), $this->grantedIds()));
    }

    /**
     * Every company this user may reach, whatever they are currently looking at.
     *
     * The distinction matters for configuration. Since V3 §7 the analytical scope narrows to
     * one company by default, and that is right for a figure: a total labelled "June" should
     * not quietly cover a company the reader is not looking at. It is wrong for an
     * administrative screen, where the subject IS a company — a tax registration, a target, a
     * stock threshold. Being on company A's dashboard is not a reason to be unable to record
     * company B's VAT number.
     *
     * So configuration asks `isGranted()` and analysis asks `allows()`. Both are server-side
     * and both derive from the same grant; they differ only in whether the current selection
     * narrows them.
     *
     * @return list<int>
     */
    public function grantedIds(): array
    {
        return $this->allowedIdsFor($this->user);
    }

    public function isGranted(int $companyId): bool
    {
        return in_array($companyId, $this->grantedIds(), true);
    }

    /**
     * The companies an administrative screen configures: all of them, in the owner's order.
     *
     * @return Collection<int, Company>
     */
    public function grantedCompanies(): Collection
    {
        $ids = $this->grantedIds();

        if ($ids === []) {
            return collect();
        }

        return Company::query()->whereIn('id', $ids)->orderBy('sequence')->orderBy('id')->get();
    }

    /**
     * @return Collection<int, Company>
     */
    public function companies(): Collection
    {
        if ($this->isEmpty()) {
            return collect();
        }

        // Eager on the account, because `CompanySummaryResource` names it for every company
        // it renders, and this collection is what `/api/v1/companies` and `/api/v1/me` return.
        return Company::query()->with('connection:id,name')->whereIn('id', $this->ids())->orderBy('sequence')->get();
    }

    /**
     * Part of the cache key, so a cached figure can never cross a scope boundary.
     */
    public function cacheFingerprint(): string
    {
        $ids = $this->ids();
        sort($ids);

        return substr(hash('sha256', implode(
            '|',
            [
                implode(',', $ids),
                // A cached figure computed under one account's rates must not be served to
                // another's, even where the company ids happen to match.
                implode(',', $this->connectionIds()),
                (string) ($this->user?->id ?? 'guest'),
                ...array_filter([app(AuthorityCeiling::class)->mark()]),
            ],
        )), 0, 16);
    }

    /**
     * Used ONLY by the sync engine, which legitimately writes across all companies.
     * Every call site is reviewed; nothing in the HTTP layer may call this.
     */
    public function runUnscoped(callable $callback): mixed
    {
        $previous = $this->unscoped;
        $this->unscoped = true;

        try {
            return $callback();
        } finally {
            $this->unscoped = $previous;
        }
    }

    public function isUnscoped(): bool
    {
        return $this->unscoped;
    }

    /**
     * Run something that may resolve a scope of its own, and put the caller's back afterwards.
     *
     * This object is shared by the whole request, so an engine that narrows it for its own
     * arithmetic narrows it for everything that runs after it too.
     */
    public function preserving(callable $callback): mixed
    {
        $before = [$this->companyIds, $this->connectionIds, $this->user, $this->unscoped, $this->combined, $this->onNobodysBehalf, $this->inView];

        try {
            return $callback();
        } finally {
            [$this->companyIds, $this->connectionIds, $this->user, $this->unscoped, $this->combined, $this->onNobodysBehalf, $this->inView] = $before;
        }
    }

    /**
     * Run a callback with some of the companies in scope left out, for the same reader.
     *
     * It only takes away, and gives back what it took whatever the callback did.
     *
     * @param  list<int>  $companyIds
     */
    public function runWithout(array $companyIds, callable $callback): mixed
    {
        return $this->preserving(function () use ($companyIds, $callback): mixed {
            $this->inView = $this->inView();
            $this->companyIds = array_values(array_diff($this->ids(), $companyIds));
            $this->connectionIds = null;

            return $callback();
        });
    }

    /**
     * Run something over exactly these companies on nobody's behalf.
     *
     * For an answer that must not depend on who asked: the digest a closing approval is bound to
     * has to come out the same for every reader. The caller has already authorised the companies,
     * and decides afterwards how much of the answer this reader may be shown. Nothing in the HTTP
     * layer may call it.
     *
     * @param  list<int>  $companyIds
     */
    public function runOver(array $companyIds, callable $callback): mixed
    {
        return $this->preserving(function () use ($companyIds, $callback): mixed {
            $this->companyIds = array_values(array_unique(array_map(intval(...), $companyIds)));
            $this->connectionIds = null;
            $this->inView = null;
            $this->user = null;
            $this->unscoped = false;
            $this->combined = count($this->companyIds) > 1;
            $this->onNobodysBehalf = true;

            return $callback();
        });
    }

    /**
     * Whether what is being computed is a record of the books and not an answer to a person.
     *
     * No permission is missing then, because nobody is being shown anything yet.
     */
    public function answersOnNobodysBehalf(): bool
    {
        return $this->onNobodysBehalf;
    }
}
