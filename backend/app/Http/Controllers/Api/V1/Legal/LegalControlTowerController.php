<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\V1\Legal;

use App\Domain\Access\Permissions;
use App\Domain\Legal\ControlTower;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * §4's Control Tower, as figures rather than as a screen.
 *
 * Reading costs `legal.view`, on the group. The three money figures §4 names — estimated tax
 * liability, potential penalty exposure and the legal cost forecast — cost
 * `legal.view_financial_exposure` as well, and a reader without it gets `not_permitted` on those
 * three by name — never a silently shorter list, because a figure that vanishes reads as a figure
 * that is zero. The other unmeasured figures are not money and the permission does not reach them.
 *
 * ## Group and company are the same request
 *
 * §4 asks for "group and company views over the same legal data services". They are the same route:
 * the company selector already decides which companies are in scope, `LegalEntityScope` turns that
 * into which entities, and the figures are computed over whatever that leaves. `?companies=all` is
 * the group view and a single company is the company view, which is how every other read in this
 * platform already works. A second endpoint would be a second set of definitions to keep in step.
 *
 * ## Nothing here is cached
 *
 * A cached compliance figure is a stored one with a shorter life, and §4's rule is about what the
 * number *means*, not how fresh it is. The queries are counts and grouped counts over one tenant's
 * obligations; if that ever becomes slow the fix is an index, not a snapshot that can disagree with
 * the list it sits above.
 */
class LegalControlTowerController extends Controller
{
    public function __construct(private readonly ControlTower $tower) {}

    /**
     * Every §4 indicator, each with its state, its reason where it has none, and its denominator.
     */
    public function show(Request $request): JsonResponse
    {
        // `hasPermission`, which is how this platform asks — `can()` goes through Laravel's gate and
        // this codebase registers no ability by that name, so it would answer false for everybody and
        // the figures would be withheld from the readers entitled to them.
        $figures = $this->tower->figures(
            null,
            $request->user()?->hasPermission(Permissions::LEGAL_VIEW_FINANCIAL_EXPOSURE) === true,
        );

        return response()->json([
            'data' => [
                'as_of' => $figures['as_of'],
                'scope' => $figures['scope'],
                'figures' => $figures['figures'],
            ],
            'meta' => [
                // The sentence §4 asks be published, on the screen rather than only in the tracker.
                'coverage_note' => __('legal.tower_no_coverage_is_not_compliance'),
                'score_note' => __('legal.tower_score_publishes_its_denominator'),
                'due_soon_days' => ControlTower::DUE_SOON_DAYS,
            ],
        ]);
    }
}
