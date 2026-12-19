<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\ScopeSelection;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resolves the business scope once per request.
 *
 * Two questions, two classes. `ScopeSelection` decides WHICH companies a silent request is
 * about — one, the one the user last chose — and refuses a request that asks to combine
 * several without the permission for it. `CompanyContext` then intersects whatever came out
 * of that with the user's grants, so the request can narrow the scope but never widen it.
 *
 * `?companies=1,3` names companies. `?companies=all` asks for every authorised company, and
 * both that and naming more than one need `reports.view_combined`. A silent request lands on
 * a single company. A user with no company access ends up with an empty scope, and
 * `CompanyScope` then fails closed — no rows rather than all rows.
 *
 * **This middleware answers a request; it never stores a choice.** A read naming `companies`
 * is answered for exactly those companies and changes nothing the reader will meet on their
 * next request. Choosing a company is `PUT /api/v1/companies/selection`, which is the only
 * thing that writes `scope.companies`. See the note on `remember()` below.
 */
class ResolveCompanyContext
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ScopeSelection $selection,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $user = $user instanceof User ? $user : null;

        $requested = null;
        $wantsAll = false;

        if ($request->has('companies')) {
            $raw = $request->input('companies');

            if (is_string($raw) && strtolower(trim($raw)) === ScopeSelection::ALL) {
                $wantsAll = true;
            } else {
                $values = is_array($raw) ? $raw : explode(',', (string) $raw);

                $requested = array_values(array_unique(array_filter(
                    array_map(static fn ($v) => (int) trim((string) $v), $values),
                    static fn (int $v) => $v > 0,
                )));
            }
        }

        // Throws CombinedScopeNotPermitted (403) when the request asks to combine companies
        // and the caller may not. Deliberately before resolve(), so the refusal is about what
        // was asked for rather than about what survived the intersection.
        $selected = $this->selection->resolve($user, $requested, $wantsAll);

        $this->context->resolve($user, $selected);

        /*
         * Nothing is stored here, and that is the owner's decision of 2026-12-19.
         *
         * Until that decision this middleware called `ScopeSelection::remember()` whenever a
         * request was authenticated, named `companies`, and resolved to a non-empty scope —
         * with no distinction between a read and a choice. Both clients attach `companies` to
         * every scoped read once the reader has any selection, so a second tab, a deep link or
         * a background poll naming a *different* company relocated the reader's other surfaces
         * mid-session, and a record list they were reading became a 404 with no act of theirs
         * (`a-read-request-rewrites-the-readers-default-company-scope`, P2, CONFIRMED).
         *
         * The owner's answer: choosing a company is an act of theirs, not a side effect of a
         * read. So a scoped read naming `companies` is answered for exactly those companies
         * and leaves the stored selection alone, and the one request that means to store a
         * selection — `PUT /api/v1/companies/selection`, `CompanySelectionController` — is the
         * only writer. §7's rule is unchanged and is why the row still exists: a silent
         * request lands on the company the reader last chose, through `remembered()` above.
         *
         * What was ALSO claimed in that finding and is not true, measured rather than assumed
         * (`ScopeStickinessTest`, whose docblock carries the measurement): that a read
         * re-asserting the stored scope costs an upsert. `updateOrCreate` reads the row and
         * then saves a model with no dirty attributes, which issues no UPDATE — five repeated
         * reads produced five SELECTs and no writes. Guarding the call with a comparison would
         * have replaced one SELECT with another and bought nothing. The write was never the
         * problem; the behaviour was. Nobody should re-add the guard, and nobody should read
         * the removal below as having been about a cost.
         */

        return $next($request);
    }
}
