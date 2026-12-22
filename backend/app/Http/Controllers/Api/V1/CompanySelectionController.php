<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1;

use App\Domain\Access\CompanyContext;
use App\Domain\Access\ScopeSelection;
use App\Http\Controllers\Controller;
use App\Http\Requests\CompanySelectionRequest;
use App\Models\User;
use Illuminate\Http\JsonResponse;

/**
 * Choosing which company the reader is looking at.
 *
 * This is the only request that stores a company selection, which is the owner's decision of
 * 2026-12-19. Before it, `ResolveCompanyContext` treated the presence of a `companies`
 * parameter as an explicit choice and wrote it down, and both clients attach `companies` to
 * every scoped read once the reader has any selection — so a second tab, a deep link or a
 * background poll relocated the reader's other surfaces mid-session, and a record list they
 * were reading became a 404 with no act of theirs. A choice is now an act, with a verb and a
 * route of its own; a read is only ever answered.
 *
 * Nothing here decides what the reader may see. `ResolveCompanyContext` has already run on
 * this request — it reads `companies` from a JSON body exactly as it reads it from a query
 * string — so the list has been resolved through `ScopeSelection` (which refuses a
 * combination this reader may not ask for, 403) and intersected with their grants by
 * `CompanyContext`. What is stored is that resolved scope, which is what the middleware
 * stored before this controller existed; the resolution can only narrow, never widen.
 *
 * Three answers:
 *
 * - a list naming companies the reader holds — stored, and the next silent request lands on
 *   it (§7);
 * - an empty list, which is both clients' "every company I may see" — the stored selection is
 *   cleared, so a silent request falls back to the first authorised company rather than
 *   keeping the reader pinned to a company they have just stopped choosing;
 * - a list naming nothing the reader holds — 422, because a selection that resolves to no
 *   company at all is not a place to put them, and storing it would answer every later silent
 *   request with no rows.
 */
class CompanySelectionController extends Controller
{
    public function __construct(
        private readonly CompanyContext $context,
        private readonly ScopeSelection $selection,
    ) {}

    public function __invoke(CompanySelectionRequest $request): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            abort(401);
        }

        $asked = $request->companyIds();

        if ($asked === []) {
            $this->selection->forget($user);
        } elseif ($this->context->isEmpty()) {
            return response()->json([
                'error' => 'unknown_company',
                'message' => 'None of those companies is one you may see.',
                'message_ar' => 'ليس بين هذه الشركات شركة يمكنك الاطلاع عليها.',
                'errors' => ['companies' => [app()->getLocale() === 'ar' ? 'ليس بين هذه الشركات شركة يمكنك الاطلاع عليها.' : 'None of those companies is one you may see.']],
            ], 422);
        } else {
            $this->selection->remember($user, $this->context->ids());
        }

        // Where a silent request will land from now on, read back rather than echoed: the
        // client asked for a selection and what it needs to know is the selection it got,
        // which is the stored list re-checked against the grant it will be re-checked against
        // on every later request.
        return response()->json([
            'data' => ['companies' => $this->selection->resolve($user, null) ?? []],
        ]);
    }
}
