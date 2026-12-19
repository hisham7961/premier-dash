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

        // Remember an explicit choice, so the next silent request lands on the same company
        // instead of resetting to the first one. Only an explicit, authorised, non-empty
        // choice: a refusal never becomes the stored default, and neither does `all`, which
        // is a report shape rather than a place to be.
        //
        /*
         * NOTE, and deliberately not changed here: a read naming a company is treated as a
         * choice, so a second tab, a deep link or a background poll naming a *different*
         * company relocates the reader's other surfaces mid-session, and a record list they
         * were reading becomes a 404 with no act of theirs. The clients make that reachable
         * rather than theoretical — `resources/js/stores/filters.js` attaches `companies` to
         * every scoped read once the reader has any selection.
         *
         * Whether a company selection should follow a reader across every surface, or be set
         * only by the act of choosing one, is the owner's decision about the product; the
         * pre-V4 review records it as awaiting that decision. The change, once it is made, is
         * to narrow the condition below to the request that sets the scope.
         *
         * What was ALSO claimed and is not true, measured rather than assumed
         * (`ScopeStickinessTest::re_asserting_the_same_choice_does_not_write_again`): that a
         * read re-asserting the stored scope costs an upsert. `updateOrCreate` reads the row
         * and then saves a model with no dirty attributes, which issues no UPDATE — five
         * repeated reads produce five SELECTs and no writes. Guarding the call with a
         * comparison would replace one SELECT with another and buy nothing, so it is not
         * guarded.
         */
        if ($user !== null && $requested !== null && $requested !== [] && ! $this->context->isEmpty()) {
            $this->selection->remember($user, $this->context->ids());
        }

        return $next($request);
    }
}
