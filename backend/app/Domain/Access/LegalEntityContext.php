<?php

declare(strict_types=1);

namespace App\Domain\Access;

use App\Domain\Support\ReadOnce;
use App\Models\LegalEntity;
use App\Models\Scopes\LegalEntityScope;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The resolved legal-entity scope for the current request or job.
 *
 * The V4 counterpart of {@see CompanyContext}, and deliberately its shape: resolved once per
 * request as a scoped singleton, always the intersection of what the caller asked for and what the
 * user is allowed to see, able to narrow and never to widen. {@see LegalEntityScope}
 * reads `ids()` and fails closed on empty.
 *
 * ## Where the grant comes from: a union of two, not a second access system
 *
 * §2 forbids "a duplicate user directory" and "an independent permissions implementation", so this
 * does not introduce a second place where access is decided. A user reaches a legal entity when
 * **either** of these holds:
 *
 *  1. they hold company access to a company that is **verified-linked** to the entity, or
 *  2. they hold a direct `user_legal_entity_access` grant for it that still stands.
 *
 * The first is derived, every time, from the grants `user_company_access` already carries. That is
 * the whole point: a staff member given access to a company reaches that company's legal entity
 * with no second grant to issue, and an administrator revoking the company grant revokes the legal
 * access in the same act. There is one grant to audit.
 *
 * The second exists for the two cases the first cannot reach at all — a standalone legal entity and
 * a planned one, neither of which has a company to be reached through. §5 requires both to work and
 * §29 requires them to be fail-closed rather than unscoped, and an entity with no row in either
 * place is therefore invisible to everyone but the owner. Invisible by having no grant, not by a
 * check somebody has to remember to write.
 *
 * A **proposed** link grants nothing. Only `verified` does. §5 asks for "explicit verified
 * linking/unlinking", and a proposal — which §7 allows the AI to make — granting access would mean
 * a model could widen a human's scope by writing a row. The partial index in the migration keeps a
 * proposal from being made where a live link already exists; this keeps it from being worth
 * anything until a person confirms it.
 *
 * ## The owner's deselection does not apply here, on purpose
 *
 * `CompanyContext::grantedIds()` filters out companies the owner has deselected, because
 * deselection is their statement about what Premier should *show*. It is deliberately not applied
 * to legal entities, for the reason `administeredConnectionIds()` does not apply it either: a legal
 * entity is not an Odoo company. It may be linked to two companies, one selected and one not, and
 * its obligations exist in law whether or not the owner wants that company's dashboard on screen.
 * Making a filing deadline disappear because of a presentation toggle would be the worst possible
 * reading of that toggle.
 *
 * ## The default scope, and why unattached entities are always in it
 *
 * §3 asks for "a company-specific default" and "group view only by explicit selection and
 * permission", so a silent request must not quietly become a group view. The default is therefore
 * derived from the resolved company scope: narrow the dashboard to one company and the Legal Center
 * narrows with it.
 *
 * Plus every entity the user may reach that no company they can choose is linked to: a standalone
 * one, one they were let into directly, and one whose companies were all taken off the dashboard.
 * Those are not an exception to the company-specific default — they are outside its reach entirely.
 * No company selection can include them, so a strictly company-derived default would make them
 * permanently unreachable, which is §5's standalone case not working. And including them is not a
 * group view across companies, because they belong to no books that can be chosen.
 *
 * Naming several entities, or all of them, overrides this default and is a group view: `isCombined()`
 * says that it was asked for, {@see GroupView} says who may, and `ResolveLegalEntityContext` asks.
 *
 * ## It reads a CompanyContext that must already be resolved
 *
 * Both the default scope and `connectionIds()` read {@see CompanyContext}, so this class has to be
 * resolved after it. `ResolveLegalEntityContext` is registered after `ResolveCompanyContext` in
 * both middleware lists and `bootstrap/app.php` records why the priority list matters.
 *
 * Resolved against an unresolved company context — a queued job or a console command that asked for
 * this one alone — the scope comes out **empty**, and the queries then return nothing. That is the
 * right failure: an empty scope is what a caller with no established grants should see, and the
 * alternative, treating "not yet resolved" as "no restriction", is the one mistake this whole
 * boundary exists to prevent. It is silent, though, so a job that means to read legal records
 * resolves both — `LegalEntityIsolationTest::resolveFor()` is the two-line shape, and every
 * scheduled caller follows it.
 */
final class LegalEntityContext
{
    private ?User $user = null;

    /** @var list<int> */
    private array $entityIds = [];

    private bool $combined = false;

    private bool $unscoped = false;

    /** Whether the papers themselves are being kept, and nobody is reading. {@see runUpkeepOf()} */
    private bool $upkeep = false;

    /** @var list<int>|null */
    private ?array $grantedIds = null;

    /** @var list<int>|null */
    private ?array $connectionIds = null;

    /** @var array<int, list<int>>|null each entity reached as a whole, with its own companies */
    private ?array $whole = null;

    public function __construct(private readonly CompanyContext $companies) {}

    /**
     * Resolve the scope for a caller.
     *
     * `$requestedIds` null or empty means "the default", which is the company-derived set
     * described above. A non-empty request is intersected with what the user may reach, so an
     * entity they do not hold simply disappears rather than producing a refusal that confirms it
     * exists.
     *
     * @param  list<int>|null  $requestedIds
     */
    public function resolve(?User $user, ?array $requestedIds = null): self
    {
        $this->user = $user;
        $this->unscoped = false;
        $this->upkeep = false;
        $this->grantedIds = null;
        $this->connectionIds = null;
        $this->whole = null;

        $allowed = $this->grantedIds();

        if ($requestedIds === null || $requestedIds === []) {
            $this->entityIds = $this->defaultScopeWithin($allowed);
            $this->combined = false;

            return $this;
        }

        $requested = array_values(array_unique(array_map('intval', $requestedIds)));

        $this->entityIds = array_values(array_intersect($allowed, $requested));
        $this->combined = count($requested) > 1;

        return $this;
    }

    /**
     * Resolve to everything this user may reach — §3's group view, asked for explicitly.
     *
     * A separate method rather than a magic value in `$requestedIds`, because "everything I may
     * reach" and "these seven ids" are different asks and the difference is what `isCombined()`
     * has to report. It also avoids resolving twice: the caller would otherwise have to resolve
     * once to learn the grant and again to apply it, running the default-scope query and throwing
     * the answer away.
     */
    public function resolveAll(?User $user): self
    {
        $this->user = $user;
        $this->unscoped = false;
        $this->upkeep = false;
        $this->grantedIds = null;
        $this->connectionIds = null;
        $this->whole = null;

        $this->entityIds = $this->grantedIds();
        $this->combined = count($this->entityIds) > 1;

        return $this;
    }

    /**
     * The entities in scope for this request.
     *
     * @return list<int>
     */
    public function ids(): array
    {
        return $this->entityIds;
    }

    public function isEmpty(): bool
    {
        return $this->entityIds === [];
    }

    public function isSingle(): bool
    {
        return count($this->entityIds) === 1;
    }

    public function first(): ?int
    {
        return $this->entityIds[0] ?? null;
    }

    public function allows(int $entityId): bool
    {
        return in_array($entityId, $this->entityIds, true);
    }

    /** Whether more than one entity was explicitly asked for — §3's group view. */
    public function isCombined(): bool
    {
        return $this->combined;
    }

    public function user(): ?User
    {
        return $this->user;
    }

    /**
     * Everything the user may reach, before any narrowing — the union described above.
     *
     * @return list<int>
     */
    public function grantedIds(): array
    {
        if ($this->grantedIds !== null) {
            return $this->grantedIds;
        }

        if ($this->user === null) {
            return $this->grantedIds = [];
        }

        $user = $this->user;

        // Whoever was asked for by name and whoever this context stands for are given the same, by the same question.
        return $this->grantedIds = ReadOnce::of('entities given to '.$user->id, fn (): array => $this->givenTo($user));
    }

    /** @return list<int> */
    private function givenTo(User $user): array
    {
        if ($user->is_owner) {
            return LegalEntity::query()
                ->withoutLegalEntityScope()
                ->orderBy('id')
                ->pluck('id')
                ->map(intval(...))
                ->all();
        }

        // Somebody from outside is let in by an engagement and by nothing else.
        if ($user->isFromOutside()) {
            return $this->letIntoByName($user);
        }

        $throughCompanies = self::throughCompanies([(int) $user->id])[(int) $user->id] ?? [];

        $ids = collect($throughCompanies)->concat($this->letIntoByName($user))
            ->map(intval(...))
            ->unique()
            ->sort()
            ->values()
            ->all();

        return $ids;
    }

    public function isGranted(int $entityId): bool
    {
        return in_array($entityId, $this->grantedIds(), true);
    }

    /**
     * The entities this person was given as a whole, each with its own companies.
     *
     * Whoever comes to an entity through a company loses with that company what was filed under
     * it. Somebody let in by name holds none of them and was given the file of the legal person
     * itself, and an owner has every one: for them a paper or a letter is not kept back because it
     * was filed under a company of this same entity. Filed under anybody else's, it still is.
     *
     * It opens no books. Those belong to the company and are read through {@see CompanyContext}.
     *
     * @return array<int, list<int>> by entity, and empty for one with no company
     */
    public function givenWhole(): array
    {
        if ($this->whole !== null) {
            return $this->whole;
        }

        if ($this->user === null) {
            return $this->whole = [];
        }

        $entities = $this->user->is_owner ? $this->grantedIds() : $this->letIntoByName($this->user);

        if ($entities === []) {
            return $this->whole = [];
        }

        $links = DB::table('legal_entity_companies')
            ->whereIn('legal_entity_id', $entities)
            ->where('link_state', 'verified')
            ->get(['legal_entity_id', 'company_id'])
            ->groupBy('legal_entity_id');
        $whole = [];

        foreach ($entities as $id) {
            $whole[$id] = ($links->get($id) ?? collect())->pluck('company_id')->map(intval(...))->unique()->values()->all();
        }

        return $this->whole = $whole;
    }

    /** @return list<int> */
    private function letIntoByName(User $user): array
    {
        if ($user->isFromOutside()) {
            return app(EngagementInForce::class)->entityIds($user);
        }

        return self::byName([(int) $user->id])[(int) $user->id] ?? [];
    }

    /**
     * Asks of all of these people at once which entities each of them was given. {@see CompanyAuthority::ahead()}
     *
     * @param  list<int>  $people  nobody from outside, and no owner
     */
    public static function ahead(array $people): void
    {
        if (ReadOnce::isGoingOn()) {
            self::throughCompanies($people);
            self::byName($people);
        }
    }

    /**
     * @param  list<int>  $people
     * @return array<int, list<int>|null>
     */
    private static function throughCompanies(array $people): array
    {
        return ReadOnce::among('entities through the companies of ', $people, static fn (array $of): array => DB::table('legal_entity_companies as l')
            ->join('user_company_access as a', 'a.company_id', '=', 'l.company_id')
            ->whereIn('a.user_id', $of)
            ->where('l.link_state', 'verified')
            ->distinct()
            ->get(['a.user_id', 'l.legal_entity_id'])
            ->groupBy('user_id')->map(static fn (Collection $its): array => $its->pluck('legal_entity_id')->map(intval(...))->all())->all());
    }

    /**
     * @param  list<int>  $people
     * @return array<int, list<int>|null>
     */
    private static function byName(array $people): array
    {
        return ReadOnce::among('entities given by name to ', $people, static fn (array $of): array => StandingGrant::only(DB::table(StandingGrant::TABLE))
            ->whereIn('user_id', $of)
            ->distinct()
            ->get(['user_id', 'legal_entity_id'])
            ->groupBy('user_id')->map(static fn (Collection $its): array => $its->pluck('legal_entity_id')->map(intval(...))->values()->all())->all());
    }

    /**
     * Every entity one named person may reach, without touching this request's own scope.
     *
     * For the questions asked about somebody who is not the caller: who may be told of a deadline,
     * who may be given a task. A context of its own answers them, so there is one definition of a
     * grant and the request keeps the scope it was resolved with.
     *
     * @return list<int>
     */
    public static function grantedTo(User $user): array
    {
        // A page that names everybody who may do something asks this of each of them again and again.
        $context = new self(new CompanyContext);
        $context->user = $user;

        return $context->grantedIds();
    }

    /**
     * Which of these companies keep something of an entity from one named person: those they may not open,
     * less the entity's own where they were given it as a whole ({@see self::givenWhole()}).
     *
     * Asked, as {@see self::grantedTo()} is, about somebody who is not the caller: who may be given the work
     * on a letter, and who is told of a request about one. Nothing is kept from them where none is left.
     *
     * @param  list<int>  $filedUnder  the companies it came under, all of which it takes
     * @return list<int>
     */
    public static function keptFrom(User $user, int $legalEntityId, array $filedUnder): array
    {
        if ($filedUnder === []) {
            return [];
        }

        $whole = ReadOnce::of('entities given whole to '.$user->id, static function () use ($user): array {
            $context = new self(new CompanyContext);
            $context->user = $user;

            return $context->givenWhole();
        });

        return array_values(array_diff($filedUnder, CompanyContext::openTo($user), $whole[$legalEntityId] ?? []));
    }

    /**
     * Whether this person would have to ask for these together, looking at those companies.
     *
     * What comes into view unasked is no group, however many legal persons it is. A file about several
     * is judged by this and not by their number.
     *
     * @param  list<int>  $entityIds
     * @param  list<int>  $companyIds  what they were looking at, and none is none of them
     */
    public static function isAGroupFor(User $user, array $entityIds, array $companyIds): bool
    {
        if (count($entityIds) < 2) {
            return false;
        }

        $companies = (new CompanyContext)->resolve($user, $companyIds === [] ? [-1] : $companyIds);

        return array_diff($entityIds, (new self($companies))->resolve($user)->ids()) !== [];
    }

    /**
     * The Odoo accounts this caller may cite evidence from for the entities in scope.
     *
     * An **intersection**, and the intersection is the whole of the point. The first version of
     * this method answered the entity's question instead of the reader's — every connection the
     * entities in scope were linked to — and
     * `one_legal_entity_may_hold_companies_in_two_odoo_accounts` caught it straight away, which is
     * what §33's "isolation tests first" is worth.
     *
     * The hole it found: §5 requires one legal entity to be able to hold companies in two Odoo
     * accounts, and a reader may legitimately hold only one of those companies. Derived from the
     * entity alone, this returned **both** accounts for that reader. Used as a query predicate the
     * way `CompanyScope` uses `CompanyContext::connectionIds()` for Odoo's shared rows, that is a
     * reader granted one account reaching the other account's shared contacts and products through
     * a legal entity — exactly the cross-account exposure V3 spent a release closing, re-opened by
     * a new table.
     *
     * So two questions are kept apart:
     *
     *  - **What a record's provenance is** — a fact about the record, carried in its own
     *    `odoo_connection_id` column, true whoever reads it.
     *  - **What a reader may cite** — this method, which is an authorization answer and so is
     *    bounded by `CompanyContext`, the one place that knows which accounts this caller's company
     *    grants reach.
     *
     * Empty for a scope made entirely of standalone and planned entities, which is correct rather
     * than a failure: they have no ERP, so there is no account to cite.
     *
     * @return list<int>
     */
    public function connectionIds(): array
    {
        if ($this->connectionIds !== null) {
            return $this->connectionIds;
        }

        if ($this->entityIds === []) {
            return $this->connectionIds = [];
        }

        $throughEntities = DB::table('legal_entity_companies')
            ->whereIn('legal_entity_id', $this->entityIds)
            ->where('link_state', 'verified')
            ->distinct()
            ->pluck('odoo_connection_id')
            ->map(intval(...))
            ->all();

        $readable = $this->companies->connectionIds();

        $ids = array_values(array_intersect($throughEntities, $readable));
        sort($ids);

        return $this->connectionIds = $ids;
    }

    /**
     * The entities those companies are verified-linked to.
     *
     * The translation a deep link needs: a reader opening the Legal Center from a company screen
     * arrives asking about a company, and everything inside the centre is keyed by legal entity.
     * Not authorisation — the result is still intersected with `grantedIds()` by the caller — but
     * the map between the two vocabularies, in one place rather than in each controller.
     *
     * @param  list<int>  $companyIds
     * @return list<int>
     */
    public function entityIdsForCompanies(array $companyIds): array
    {
        if ($companyIds === []) {
            return [];
        }

        return DB::table('legal_entity_companies')
            ->whereIn('company_id', $companyIds)
            ->where('link_state', 'verified')
            ->distinct()
            ->pluck('legal_entity_id')
            ->map(intval(...))
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Which of these companies bring each of these entities into view when one of them is selected.
     * An entity none of them does is in view whatever is selected, or belongs to a company the
     * caller did not name.
     *
     * @param  list<int>  $entityIds
     * @param  list<int>  $companyIds
     * @return array<int, list<int>> by entity
     */
    public static function companiesFor(array $entityIds, array $companyIds): array
    {
        return DB::table('legal_entity_companies')
            ->whereIn('legal_entity_id', $entityIds)
            ->whereIn('company_id', $companyIds)
            ->where('link_state', 'verified')
            ->orderBy('company_id')
            ->get(['legal_entity_id', 'company_id'])
            ->groupBy('legal_entity_id')
            ->map(static fn ($links): array => $links->pluck('company_id')->map(intval(...))->unique()->values()->all())
            ->all();
    }

    /**
     * A fingerprint of this scope, for cache keys.
     *
     * §29 requires scope enforcement on "cache", and a cached legal answer keyed without the scope
     * is the oldest cross-tenant leak there is. Mirrors `CompanyContext::cacheFingerprint()`.
     */
    public function cacheFingerprint(): string
    {
        return 'le:'.($this->user?->id ?? 0).':'.implode(',', $this->entityIds).app(AuthorityCeiling::class)->mark();
    }

    /**
     * {@see ReadOnce} for a question whose answer depends on what is in view.
     *
     * A page looks at less or at more than it was asked for while it works out some of its parts, so what
     * was read for one view is never told in another. {@see ReadOnce::apart()} does the same for a ceiling.
     *
     * @template T
     *
     * @param  \Closure(): T  $read
     * @return T
     */
    public function once(string $what, \Closure $read): mixed
    {
        return ReadOnce::of(implode('|', [
            $what,
            $this->user?->id, (int) $this->unscoped, (int) $this->upkeep, implode(',', $this->entityIds),
            $this->companies->user()?->id, (int) $this->companies->isUnscoped(), implode(',', $this->companies->ids()),
        ]), $read);
    }

    /**
     * Run a callback with the scope lifted.
     *
     * For scheduled evaluation and migration only, and every caller is listed in
     * `LegalEntityScopeOptOutTest`, which fails on one that is not. Named in backticks rather than
     * with `{@see}` on purpose: pint's `fully_qualified_strict_types` turns a resolvable reference
     * into a `use` statement, and production code importing a test class is worse than a reference a
     * reader has to search for.
     *
     * Restores the previous state even if the callback throws, so a failure inside cannot leave the
     * rest of the request unscoped — which is the mistake this shape exists to prevent.
     */
    public function runUnscoped(callable $callback): mixed
    {
        $was = $this->unscoped;
        $this->unscoped = true;

        try {
            return $callback();
        } finally {
            $this->unscoped = $was;
        }
    }

    /**
     * Run a callback held to one legal entity, on nobody's behalf.
     *
     * For work that a schedule started and that is about one entity from its first line. The scope
     * is narrowed and not lifted, so a query that forgets to name the entity still reads no other.
     * What was resolved before comes back afterwards, whatever the callback did.
     */
    public function runOnly(int $legalEntityId, callable $callback): mixed
    {
        $before = [$this->user, $this->entityIds, $this->combined, $this->unscoped, $this->upkeep, $this->grantedIds, $this->connectionIds, $this->whole];
        [$this->user, $this->entityIds, $this->combined, $this->unscoped, $this->upkeep, $this->grantedIds, $this->connectionIds, $this->whole]
            = [null, [$legalEntityId], false, false, false, [$legalEntityId], null, null];

        try {
            return $callback();
        } finally {
            [$this->user, $this->entityIds, $this->combined, $this->unscoped, $this->upkeep, $this->grantedIds, $this->connectionIds, $this->whole] = $before;
        }
    }

    /**
     * Run a callback with some of the entities in scope left out, for the same reader.
     *
     * It only takes away: whoever is asking stays who they are, and nothing from outside the scope
     * comes in.
     *
     * @param  list<int>  $entityIds
     */
    public function runWithout(array $entityIds, callable $callback): mixed
    {
        $before = [$this->entityIds, $this->connectionIds];
        [$this->entityIds, $this->connectionIds] = [array_values(array_diff($this->entityIds, $entityIds)), null];

        try {
            return $callback();
        } finally {
            [$this->entityIds, $this->connectionIds] = $before;
        }
    }

    /**
     * The same, for keeping the papers themselves: reading a file, or removing one at the end of its retention.
     *
     * A paper marked privileged is absent for whoever may not read it, and here nobody is reading. It is in
     * view all the same, or its file would outlive its retention without a word and a file that is to be read
     * again never would be. Nothing run this way may show, tell or send anybody what it found, and
     * `LegalEntityScopeOptOutTest` lists every caller.
     */
    public function runUpkeepOf(int $legalEntityId, callable $callback): mixed
    {
        return $this->runOnly($legalEntityId, function () use ($callback): mixed {
            $this->upkeep = true;

            return $callback();
        });
    }

    /** Never while somebody is there: resolving a reader in the middle of it ends it. */
    public function isUpkeep(): bool
    {
        return $this->upkeep && $this->user === null;
    }

    /**
     * Run a callback over all that one reader may open, whichever companies they are looking at.
     *
     * For what is about the reader and not about a company, such as how much waits for them. It ends
     * at their grants, as every page does, and both scopes are put back whatever the callback did.
     * Several companies meet in it, so what comes out may count the reader's own work and never add
     * up what is in anybody's books.
     */
    public function runOverGranted(User $reader, callable $callback): mixed
    {
        return $this->runAs(function () use ($reader): void {
            $this->companies->resolve($reader);
            $this->resolveAll($reader);
        }, $callback);
    }

    /**
     * Run a callback over legal entities a reader asked for by name together, and nothing beside them.
     *
     * For a page that stands on one of them and tells what is between it and another. One the reader was
     * not given is simply not in it, so whoever calls this asks first whether they hold them all.
     *
     * @param  non-empty-list<int>  $entityIds
     */
    public function runOverThese(User $reader, array $entityIds, callable $callback): mixed
    {
        $books = array_values(array_unique(array_merge(...array_map(CompanyAuthority::companiesBehind(...), $entityIds))));

        return $this->runAs(function () use ($reader, $entityIds, $books): void {
            // No company at all is not the same question as none asked for, which would mean the usual one.
            $this->companies->resolve($reader, $books === [] ? [-1] : $books);
            $this->resolve($reader, $entityIds);
        }, $callback);
    }

    /** Set both scopes, run it, and put both back whatever it did. */
    private function runAs(callable $enter, callable $callback): mixed
    {
        $before = [$this->user, $this->entityIds, $this->combined, $this->unscoped, $this->upkeep, $this->grantedIds, $this->connectionIds, $this->whole];

        try {
            return $this->companies->preserving(function () use ($enter, $callback): mixed {
                $enter();

                return $callback();
            });
        } finally {
            [$this->user, $this->entityIds, $this->combined, $this->unscoped, $this->upkeep, $this->grantedIds, $this->connectionIds, $this->whole] = $before;
        }
    }

    public function isUnscoped(): bool
    {
        return $this->unscoped;
    }

    /**
     * The company-derived default, plus the entities no company selection can speak to.
     *
     * @param  list<int>  $allowed
     * @return list<int>
     */
    private function defaultScopeWithin(array $allowed): array
    {
        if ($allowed === []) {
            return [];
        }

        if ($this->user?->is_owner === true && $this->companies->ids() === []) {
            // An owner whose company scope resolved to nothing — a fresh installation with no
            // sync yet, or a selection that matched no company — still has legal entities they
            // created by hand. Narrowing those to a company scope that is empty for reasons
            // having nothing to do with law would hide the entity from the only person who can
            // see it.
            return $allowed;
        }

        $fromCompanies = $this->entityIdsForCompanies($this->companies->ids());

        // Entities **no company selection can speak to**, which is defined by VERIFIED links and
        // not by live ones.
        //
        // This read `['proposed', 'verified']` first, and
        // `LegalEntityApiTest::a_proposal_grants_nothing_until_a_person_verifies_it` caught what
        // that costs. The company selector maps into this scope through verified links, because a
        // verified link is what grants anything — so an entity whose only link is *proposed* is
        // reached by no company and is also not in `$fromCompanies`. Counting it as attached put it
        // in neither set, and it fell out of the scope entirely: an owner who created a standalone
        // entity and then proposed its first link watched it disappear from the screen they were
        // standing on, mid-way through the two-step flow §5 asks for. The entity was still theirs,
        // still granted, and invisible.
        //
        // And by the companies **this reader can choose**. Somebody let into one legal person
        // directly, and into none of its companies, has no selection that would show it, and nor
        // has anybody whose only company of it was taken off the dashboard: it was granted, it was
        // theirs, and every page answered that it did not exist.
        $choosable = $this->companies->grantedIds();

        $unattached = DB::table('legal_entities as e')
            ->leftJoin('legal_entity_companies as l', static fn ($join) => $join
                ->on('l.legal_entity_id', '=', 'e.id')
                ->where('l.link_state', '=', 'verified')
                ->whereIn('l.company_id', $choosable))
            ->whereIn('e.id', $allowed)
            ->whereNull('l.id')
            ->distinct()
            ->pluck('e.id')
            ->map(intval(...))
            ->all();

        $scope = array_values(array_intersect(
            $allowed,
            array_values(array_unique(array_merge($fromCompanies, $unattached))),
        ));

        sort($scope);

        return $scope;
    }
}
